<?php
declare(strict_types=1);

namespace SecretMe\Api;

use PDO;
use SecretMe\Core\Database;
use SecretMe\Services\GameQuestionService;
use SecretMe\Services\RealtimeService;

final class GamesV1
{
    public static function handle(string $method, string $path, array $body, array $user): never
    {
        $db = Database::connection();
        $userId = (int) $user['id'];
        if ($method === 'GET' && $path === 'games') self::list($db, $userId);
        if ($method === 'POST' && $path === 'games') self::create($db, $userId, $body);
        if ($method === 'POST' && $path === 'games/join') self::join($db, $userId, $body);
        if (preg_match('#\Agames/(\d+)\z#', $path, $match) && $method === 'GET') self::show($db, $userId, (int) $match[1]);
        if (preg_match('#\Agames/(\d+)/actions\z#', $path, $match) && $method === 'POST') self::action($db, $userId, (int) $match[1], $body);
        self::fail('not_found', 'Cette route de jeu n’existe pas.', 404);
    }

    private static function list(PDO $db, int $userId): never
    {
        GameQuestionService::ensureDailyRotation($db);
        $stmt = $db->prepare("SELECT g.id,g.titre,g.mode,g.categorie,g.format_partie,g.code_invitation,g.statut,g.cree_le,(SELECT COUNT(*) FROM participants_jeux pj WHERE pj.partie_id=g.id) AS players FROM parties_jeux g JOIN participants_jeux mine ON mine.partie_id=g.id AND mine.utilisateur_id=? WHERE g.statut<>'terminee' ORDER BY g.cree_le DESC LIMIT 20");
        $stmt->execute([$userId]);
        $games = array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'title' => $row['titre'], 'mode' => $row['mode'], 'category' => $row['categorie'], 'format' => $row['format_partie'], 'invitationCode' => $row['code_invitation'], 'status' => $row['statut'], 'players' => (int) $row['players']], $stmt->fetchAll());
        self::respond(['ok' => true, 'data' => ['availability' => GameQuestionService::availability($db), 'games' => $games]]);
    }

    private static function create(PDO $db, int $userId, array $body): never
    {
        GameQuestionService::ensureDailyRotation($db);
        $category = (string) ($body['category'] ?? 'couple');
        $format = (string) ($body['format'] ?? 'duel');
        if (!in_array($category, ['couple', 'amitie', 'mixte'], true)) self::fail('invalid_category', 'Choisis une catégorie valide.', 422);
        if (!in_array($format, ['duel', 'groupe'], true)) self::fail('invalid_format', 'Choisis un format de partie valide.', 422);
        $organization = GameQuestionService::currentOrganization($db, $category);
        if (!$organization || (int) $organization['total'] < 1) self::fail('game_unavailable', 'Cette catégorie n’a pas encore de paire Action et Vérité active.', 409);
        $db->beginTransaction();
        try {
            $code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
            $db->prepare('INSERT INTO parties_jeux (createur_id,titre,mode,categorie,format_partie,organisation_id,code_invitation,participant_actuel_id) VALUES (?,\'Action ou Vérité ?\',\'action_verite\',?,?,?,?,?)')->execute([$userId, $category, $format, (int) $organization['id'], $code, $userId]);
            $id = (int) $db->lastInsertId();
            $db->prepare('INSERT INTO participants_jeux (partie_id,utilisateur_id,ordre) VALUES (?,?,1)')->execute([$id, $userId]);
            $game = self::fetchGame($db, $userId, $id);
            if (!$game) throw new \RuntimeException('La partie créée est introuvable.');
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::respond(['ok' => true, 'data' => ['game' => $game]], 201);
    }

    private static function join(PDO $db, int $userId, array $body): never
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ($body['code'] ?? '')) ?? '');
        if (strlen($code) !== 10) self::fail('invalid_invitation', 'Le code de partie doit contenir 10 caractères.', 422);
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT id,statut,format_partie FROM parties_jeux WHERE code_invitation=? FOR UPDATE');
            $stmt->execute([$code]);
            $game = $stmt->fetch();
            if (!$game || $game['statut'] !== 'ouverte') { $db->rollBack(); self::fail('game_unavailable', 'Ce code est invalide ou la partie a déjà commencé.', 404); }
            $member = $db->prepare('SELECT 1 FROM participants_jeux WHERE partie_id=? AND utilisateur_id=?');
            $member->execute([$game['id'], $userId]);
            $alreadyMember = (bool) $member->fetchColumn();
            $count = $db->prepare('SELECT COUNT(*) FROM participants_jeux WHERE partie_id=?');
            $count->execute([$game['id']]);
            $players = (int) $count->fetchColumn();
            if (!$alreadyMember) {
                $maximum = $game['format_partie'] === 'duel' ? 2 : 8;
                if ($players >= $maximum) { $db->rollBack(); self::fail('game_full', 'Cette salle a atteint sa capacité maximale.', 409); }
                $db->prepare('INSERT INTO participants_jeux (partie_id,utilisateur_id,ordre) VALUES (?,?,?)')->execute([$game['id'], $userId, $players + 1]);
                $players++;
            }
            if ($game['format_partie'] === 'duel' && $players >= 2) $db->prepare("UPDATE parties_jeux SET statut='en_cours',demarree_le=NOW() WHERE id=? AND statut='ouverte'")->execute([$game['id']]);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $id = (int) $game['id'];
        self::publish($db, $id, $userId);
        self::respond(['ok' => true, 'data' => ['game' => self::fetchGame($db, $userId, $id)]]);
    }

    private static function show(PDO $db, int $userId, int $gameId): never
    {
        $game = self::fetchGame($db, $userId, $gameId);
        if (!$game) self::fail('game_unavailable', 'Cette partie ne t’est pas accessible.', 404);
        self::respond(['ok' => true, 'data' => ['game' => $game]]);
    }

    private static function fetchGame(PDO $db, int $userId, int $gameId): array|false
    {
        $stmt = $db->prepare('SELECT g.id,g.createur_id,g.titre,g.mode,g.categorie,g.format_partie,g.organisation_id,g.code_invitation,g.statut,g.participant_actuel_id,creator.pseudonyme AS creator_pseudo,creator_profile.nom_affiche AS creator_name,active_player.pseudonyme AS current_pseudo,active_profile.nom_affiche AS current_name FROM parties_jeux g JOIN participants_jeux mine ON mine.partie_id=g.id AND mine.utilisateur_id=? JOIN utilisateurs creator ON creator.id=g.createur_id LEFT JOIN profils creator_profile ON creator_profile.utilisateur_id=creator.id LEFT JOIN utilisateurs active_player ON active_player.id=g.participant_actuel_id LEFT JOIN profils active_profile ON active_profile.utilisateur_id=active_player.id WHERE g.id=? LIMIT 1');
        $stmt->execute([$userId, $gameId]);
        $row = $stmt->fetch();
        if (!$row) return false;
        $memberStmt = $db->prepare('SELECT pj.utilisateur_id,pj.ordre,pj.score,u.pseudonyme,p.nom_affiche FROM participants_jeux pj JOIN utilisateurs u ON u.id=pj.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE pj.partie_id=? ORDER BY pj.ordre');
        $memberStmt->execute([$gameId]);
        $members = array_map(static fn (array $member): array => ['id' => (int) $member['utilisateur_id'], 'order' => (int) $member['ordre'], 'score' => (int) $member['score'], 'name' => (string) ($member['nom_affiche'] ?: $member['pseudonyme'])], $memberStmt->fetchAll());
        $turnStmt = $db->prepare('SELECT t.id,t.utilisateur_id,t.type_tour,t.question,t.reponse,t.action_accomplie,t.decision,t.statut,t.numero_selectionne,u.pseudonyme,p.nom_affiche FROM tours_jeux t JOIN utilisateurs u ON u.id=t.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE t.partie_id=? ORDER BY t.id DESC LIMIT 40');
        $turnStmt->execute([$gameId]);
        $turns = array_map(static fn (array $turn): array => ['id' => (int) $turn['id'], 'userId' => (int) $turn['utilisateur_id'], 'user' => (string) ($turn['nom_affiche'] ?: $turn['pseudonyme']), 'type' => $turn['type_tour'], 'question' => $turn['question'], 'answer' => $turn['reponse'], 'actionDone' => $turn['action_accomplie'] === null ? null : (bool) $turn['action_accomplie'], 'decision' => $turn['decision'], 'status' => $turn['statut'], 'number' => $turn['numero_selectionne'] === null ? null : (int) $turn['numero_selectionne']], array_reverse($turnStmt->fetchAll()));
        $activeStmt = $db->prepare("SELECT t.id,t.utilisateur_id,t.type_tour,t.question,t.reponse,t.numero_selectionne,u.pseudonyme,p.nom_affiche FROM tours_jeux t JOIN utilisateurs u ON u.id=t.utilisateur_id LEFT JOIN profils p ON p.utilisateur_id=u.id WHERE t.partie_id=? AND t.statut='en_cours' ORDER BY t.id DESC LIMIT 1");
        $activeStmt->execute([$gameId]);
        $active = $activeStmt->fetch();
        $gridTotal = 0;
        $used = [];
        if ($row['mode'] === 'action_verite' && $row['organisation_id']) {
            $total = $db->prepare('SELECT COUNT(*) FROM questions_organisations_action_verite WHERE organisation_id=?');
            $total->execute([$row['organisation_id']]);
            $gridTotal = (int) $total->fetchColumn();
            $usedStmt = $db->prepare('SELECT numero_selectionne FROM tours_jeux WHERE partie_id=? AND numero_selectionne IS NOT NULL');
            $usedStmt->execute([$gameId]);
            $used = array_map('intval', $usedStmt->fetchAll(PDO::FETCH_COLUMN));
        }
        return [
            'id' => (int) $row['id'], 'title' => $row['titre'], 'mode' => $row['mode'], 'category' => $row['categorie'], 'format' => $row['format_partie'], 'invitationCode' => $row['code_invitation'], 'status' => $row['statut'],
            'creatorId' => (int) $row['createur_id'], 'creator' => (string) ($row['creator_name'] ?: $row['creator_pseudo']), 'currentPlayerId' => $row['participant_actuel_id'] === null ? null : (int) $row['participant_actuel_id'], 'currentPlayer' => $row['current_name'] ?: $row['current_pseudo'] ?: null, 'isCreator' => (int) $row['createur_id'] === $userId,
            'members' => $members, 'turns' => $turns, 'currentTurn' => $active ? ['id' => (int) $active['id'], 'userId' => (int) $active['utilisateur_id'], 'user' => (string) ($active['nom_affiche'] ?: $active['pseudonyme']), 'type' => $active['type_tour'], 'question' => $active['question'], 'answer' => $active['reponse'], 'number' => $active['numero_selectionne'] === null ? null : (int) $active['numero_selectionne']] : null,
            'gridTotal' => $gridTotal, 'usedNumbers' => $used,
        ];
    }

    private static function action(PDO $db, int $userId, int $gameId, array $body): never
    {
        $action = (string) ($body['action'] ?? '');
        $feedback = match ($action) {
            'start' => self::start($db, $userId, $gameId),
            'select_number' => self::selectNumber($db, $userId, $gameId, (int) ($body['number'] ?? 0)),
            'choose_type' => self::chooseType($db, $userId, $gameId, (int) ($body['turnId'] ?? 0), (string) ($body['type'] ?? '')),
            'repondre', 'action_faite', 'passer', 'refuser' => self::finishTurn($db, $userId, $gameId, (int) ($body['turnId'] ?? 0), $action, trim((string) ($body['response'] ?? ''))),
            'terminer' => self::close($db, $userId, $gameId),
            default => self::fail('invalid_action', 'Cette action de jeu n’existe pas.', 422),
        };
        self::publish($db, $gameId, $userId);
        self::respond(['ok' => true, 'data' => ['message' => $feedback, 'game' => self::fetchGame($db, $userId, $gameId)]]);
    }

    private static function start(PDO $db, int $userId, int $gameId): string
    {
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT g.statut,g.format_partie,g.createur_id FROM parties_jeux g JOIN participants_jeux p ON p.partie_id=g.id AND p.utilisateur_id=? WHERE g.id=? FOR UPDATE');
            $stmt->execute([$userId, $gameId]);
            $game = $stmt->fetch();
            $count = $db->prepare('SELECT COUNT(*) FROM participants_jeux WHERE partie_id=?'); $count->execute([$gameId]); $players = (int) $count->fetchColumn();
            if (!$game || (int) $game['createur_id'] !== $userId || $game['statut'] !== 'ouverte' || $game['format_partie'] !== 'groupe' || $players < 3) { $db->rollBack(); self::fail('cannot_start', 'Le créateur peut lancer un groupe à partir de trois joueurs inscrits.', 409); }
            $db->prepare("UPDATE parties_jeux SET statut='en_cours',demarree_le=NOW() WHERE id=?")->execute([$gameId]); $db->commit();
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        return 'La partie commence. Le premier joueur peut choisir un numéro.';
    }

    private static function selectNumber(PDO $db, int $userId, int $gameId, int $number): string
    {
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT g.id,g.organisation_id,g.statut,g.participant_actuel_id FROM parties_jeux g JOIN participants_jeux p ON p.partie_id=g.id AND p.utilisateur_id=? WHERE g.id=? FOR UPDATE');
            $stmt->execute([$userId, $gameId]); $game = $stmt->fetch();
            if (!$game || $game['statut'] !== 'en_cours' || (int) $game['participant_actuel_id'] !== $userId || !$game['organisation_id']) { $db->rollBack(); self::fail('not_your_turn', 'Ce n’est pas ton tour de choisir un numéro.', 409); }
            $active = $db->prepare("SELECT id FROM tours_jeux WHERE partie_id=? AND statut='en_cours' LIMIT 1 FOR UPDATE"); $active->execute([$gameId]);
            if ($active->fetchColumn()) { $db->rollBack(); self::fail('turn_active', 'Termine ou passe cette manche avant d’en lancer une autre.', 409); }
            $slot = $db->prepare('SELECT numero FROM questions_organisations_action_verite WHERE organisation_id=? AND numero=?'); $slot->execute([$game['organisation_id'], $number]);
            if (!$slot->fetchColumn()) { $db->rollBack(); self::fail('invalid_number', 'Choisis un numéro affiché dans la grille.', 422); }
            $used = $db->prepare('SELECT id FROM tours_jeux WHERE partie_id=? AND numero_selectionne=? LIMIT 1'); $used->execute([$gameId, $number]);
            if ($used->fetchColumn()) { $db->rollBack(); self::fail('used_number', 'Ce numéro a déjà été utilisé. Choisis-en un autre.', 409); }
            $players = $db->prepare('SELECT utilisateur_id FROM participants_jeux WHERE partie_id=? ORDER BY ordre'); $players->execute([$gameId]); $ids = array_map('intval', $players->fetchAll(PDO::FETCH_COLUMN)); $index = array_search($userId, $ids, true);
            if ($index === false || count($ids) < 2) { $db->rollBack(); self::fail('not_enough_players', 'Il faut au moins deux joueurs pour lancer une manche.', 409); }
            $target = $ids[($index + 1) % count($ids)];
            $db->prepare("INSERT INTO tours_jeux (partie_id,utilisateur_id,numero_selectionne,choisi_par_id,type_tour,question,statut) VALUES (?,?,?,?,'choix_type','En attente du choix Action ou Vérité.','en_cours')")->execute([$gameId, $target, $number, $userId]);
            $db->commit();
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        return 'Numéro choisi. Le joueur suivant peut sélectionner Action ou Vérité.';
    }

    private static function chooseType(PDO $db, int $userId, int $gameId, int $turnId, string $type): string
    {
        if (!in_array($type, ['action', 'verite'], true)) self::fail('invalid_prompt_type', 'Choisis Action ou Vérité.', 422);
        $db->beginTransaction();
        try {
            $gameStmt = $db->prepare('SELECT g.organisation_id,g.statut FROM parties_jeux g JOIN participants_jeux p ON p.partie_id=g.id AND p.utilisateur_id=? WHERE g.id=? FOR UPDATE'); $gameStmt->execute([$userId, $gameId]); $game = $gameStmt->fetch();
            $turnStmt = $db->prepare("SELECT id,numero_selectionne FROM tours_jeux WHERE id=? AND partie_id=? AND utilisateur_id=? AND statut='en_cours' AND type_tour='choix_type' FOR UPDATE"); $turnStmt->execute([$turnId, $gameId, $userId]); $turn = $turnStmt->fetch();
            if (!$game || $game['statut'] !== 'en_cours' || !$turn || !$game['organisation_id']) { $db->rollBack(); self::fail('turn_unavailable', 'Cette sélection n’est plus disponible.', 409); }
            $content = $type === 'action' ? 'action_contenu' : 'verite_contenu'; $questionId = $type === 'action' ? 'action_question_id' : 'verite_question_id';
            $slot = $db->prepare('SELECT ' . $content . ' AS prompt,' . $questionId . ' AS question_id FROM questions_organisations_action_verite WHERE organisation_id=? AND numero=?'); $slot->execute([$game['organisation_id'], $turn['numero_selectionne']]); $prompt = $slot->fetch();
            if (!$prompt) { $db->rollBack(); self::fail('prompt_unavailable', 'La question de cette grille n’est plus disponible.', 409); }
            $db->prepare('UPDATE tours_jeux SET type_tour=?,question=?,question_id=? WHERE id=?')->execute([$type, $prompt['prompt'], $prompt['question_id'], $turnId]); $db->commit();
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        return $type === 'action' ? 'Voici ton action.' : 'Voici ta vérité.';
    }

    private static function finishTurn(PDO $db, int $userId, int $gameId, int $turnId, string $decision, string $response): string
    {
        $db->beginTransaction();
        try {
            $gameStmt = $db->prepare('SELECT g.mode,g.organisation_id,g.statut FROM parties_jeux g JOIN participants_jeux p ON p.partie_id=g.id AND p.utilisateur_id=? WHERE g.id=? FOR UPDATE'); $gameStmt->execute([$userId, $gameId]); $game = $gameStmt->fetch();
            $turnStmt = $db->prepare("SELECT id,type_tour FROM tours_jeux WHERE id=? AND partie_id=? AND utilisateur_id=? AND statut='en_cours' FOR UPDATE"); $turnStmt->execute([$turnId, $gameId, $userId]); $turn = $turnStmt->fetch();
            if (!$game || $game['statut'] !== 'en_cours' || !$turn || ($turn['type_tour'] === 'choix_type')) { $db->rollBack(); self::fail('turn_unavailable', 'Cette manche n’est plus active.', 409); }
            if ($decision === 'repondre' && ($turn['type_tour'] !== 'verite' || $response === '')) { $db->rollBack(); self::fail('answer_required', 'Écris ta réponse avant de la valider.', 422); }
            if ($decision === 'action_faite' && $turn['type_tour'] !== 'action') { $db->rollBack(); self::fail('action_unavailable', 'Cette manche ne contient pas de défi à confirmer.', 422); }
            $answer = $decision === 'repondre' ? mb_substr($response, 0, 800) : ($decision === 'action_faite' ? (mb_substr($response, 0, 800) ?: null) : null);
            $done = $decision === 'action_faite' ? 1 : ($turn['type_tour'] === 'action' ? 0 : null);
            $status = in_array($decision, ['passer', 'refuser'], true) ? 'passe' : 'termine';
            $db->prepare('UPDATE tours_jeux SET reponse=?,action_accomplie=?,decision=?,statut=?,termine_le=NOW() WHERE id=?')->execute([$answer, $done, $decision === 'repondre' ? 'repondu' : $decision, $status, $turnId]);
            $remaining = $db->prepare('SELECT COUNT(*) FROM questions_organisations_action_verite q WHERE q.organisation_id=? AND NOT EXISTS (SELECT 1 FROM tours_jeux t WHERE t.partie_id=? AND t.numero_selectionne=q.numero)'); $remaining->execute([$game['organisation_id'], $gameId]);
            if ((int) $remaining->fetchColumn() === 0) $db->prepare("UPDATE parties_jeux SET statut='terminee',participant_actuel_id=NULL WHERE id=?")->execute([$gameId]);
            else $db->prepare('UPDATE parties_jeux SET participant_actuel_id=? WHERE id=?')->execute([$userId, $gameId]);
            $db->commit();
        } catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
        return match ($decision) { 'action_faite' => 'Défi confirmé.', 'passer' => 'La manche est passée sans pénalité.', 'refuser' => 'Ton refus est enregistré, sans pénalité.', default => 'Ta réponse est enregistrée.' };
    }

    private static function close(PDO $db, int $userId, int $gameId): string
    {
        $stmt = $db->prepare("UPDATE parties_jeux SET statut='terminee',participant_actuel_id=NULL WHERE id=? AND createur_id=? AND statut<>'terminee'"); $stmt->execute([$gameId, $userId]);
        if (!$stmt->rowCount()) self::fail('cannot_close', 'Seul le créateur peut terminer cette partie.', 403);
        return 'La partie est terminée.';
    }

    private static function publish(PDO $db, int $gameId, int $senderId): void
    {
        $stmt = $db->prepare('SELECT utilisateur_id FROM participants_jeux WHERE partie_id=? AND utilisateur_id<>?'); $stmt->execute([$gameId, $senderId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userId) RealtimeService::publishUser((int) $userId, 'game:update', ['gameId' => $gameId, 'senderId' => $senderId]);
    }

    private static function fail(string $code, string $message, int $status): never { self::respond(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status); }
    private static function respond(array $payload, int $status = 200): never { http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
}
