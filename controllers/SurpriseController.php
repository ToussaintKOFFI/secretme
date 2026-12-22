<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Core\Database;
use SecretMe\Services\SurpriseService;

final class SurpriseController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $cases = SurpriseService::todayForUser((int) $user['id']);
        $available = count(array_filter($cases, static fn (array $item): bool => empty($item['ouverte_le'])));
        $this->render('surprises/surprises', compact('cases', 'available'));
    }

    public function open(): void
    {
        $this->verifyCsrf();
        $user = $this->requireAuth();
        SurpriseService::ensureToday((int) $user['id']);
        $id = (int) ($_POST['surprise_id'] ?? 0);
        $stmt = Database::connection()->prepare('UPDATE surprises_quotidiennes SET ouverte_le=COALESCE(ouverte_le,NOW()) WHERE id=? AND utilisateur_id=? AND date_jour=?');
        $stmt->execute([$id, $user['id'], date('Y-m-d')]);
        $check = Database::connection()->prepare('SELECT numero_case FROM surprises_quotidiennes WHERE id=? AND utilisateur_id=? AND date_jour=?');
        $check->execute([$id, $user['id'], date('Y-m-d')]);
        $case = $check->fetchColumn();
        if ($case === false) { $this->flash('Cette surprise n’est plus disponible.','error'); $this->redirect('surprises'); }
        $this->redirect('surprise',['id'=>$id]);
    }

    public function show(): void
    {
        $user = $this->requireAuth();
        SurpriseService::ensureToday((int) $user['id']);
        $stmt = Database::connection()->prepare('SELECT id,numero_case,categorie,contenu,ouverte_le,reaction FROM surprises_quotidiennes WHERE id=? AND utilisateur_id=? AND date_jour=? AND ouverte_le IS NOT NULL LIMIT 1');
        $stmt->execute([(int) ($_GET['id'] ?? 0), $user['id'], date('Y-m-d')]);
        $surprise = $stmt->fetch();
        if (!$surprise) { $this->flash('Ouvre d’abord cette case pour découvrir son message.','notice'); $this->redirect('surprises'); }
        $this->render('surprises/surprise-reveal', compact('surprise'));
    }

    public function react(): void
    {
        $this->verifyCsrf();
        $user = $this->requireAuth();
        $id = (int) ($_POST['surprise_id'] ?? 0);
        $reaction = (string) ($_POST['reaction'] ?? 'coeur');
        if (!in_array($reaction, ['coeur','etoile'], true)) $reaction = 'coeur';
        $stmt = Database::connection()->prepare('UPDATE surprises_quotidiennes SET reaction=? WHERE id=? AND utilisateur_id=? AND date_jour=? AND ouverte_le IS NOT NULL');
        $stmt->execute([$reaction,$id,$user['id'],date('Y-m-d')]);
        $this->redirect('surprise',['id'=>$id]);
    }
}
