<?php
declare(strict_types=1);

use SecretMe\Core\Database;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$app = require $root . '/bootstrap.php';
date_default_timezone_set((string) $app['timezone']);

$email = strtolower(trim((string) ($argv[1] ?? '')));
$pseudo = strtolower(trim((string) ($argv[2] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-z0-9_]{3,32}$/', $pseudo)) {
    fwrite(STDERR, "Usage : php scripts/creer-admin.php adresse@exemple.com pseudonyme\n");
    exit(2);
}
$password = readline('Mot de passe admin (4 caractères minimum) : ');
$confirm = readline('Confirme le mot de passe : ');
if (strlen($password) < 4 || !hash_equals($password, $confirm)) {
    fwrite(STDERR, "Mot de passe trop court ou confirmation différente.\n");
    exit(2);
}
$birthDate=trim((string)readline('Date de naissance (AAAA-MM-JJ, 16 ans minimum) : '));
try{$birth=new DateTimeImmutable($birthDate);$validBirth=$birth->format('Y-m-d')===$birthDate&&$birth<=new DateTimeImmutable('-16 years');}catch(Throwable){$validBirth=false;}
if(!$validBirth){fwrite(STDERR,"Date invalide ou compte trop jeune.\n");exit(2);}
$db = Database::connection();
$check = $db->prepare('SELECT id FROM utilisateurs WHERE email=? OR pseudonyme=? LIMIT 1');
$check->execute([$email, $pseudo]);
if ($check->fetch()) { fwrite(STDERR, "Cette adresse ou ce pseudonyme existe déjà.\n"); exit(2); }
$db->beginTransaction();
try {
    $stmt = $db->prepare("INSERT INTO utilisateurs (pseudonyme,email,date_naissance,mot_de_passe,role,statut,email_verifie_le) VALUES (?,?, ?, ?, 'administrateur','actif',NOW())");
    $stmt->execute([$pseudo, $email, $birthDate, password_hash($password, PASSWORD_DEFAULT)]);
    $id = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO profils (utilisateur_id,nom_affiche) VALUES (?,?)')->execute([$id, $pseudo]);
    $role = $db->prepare("SELECT id FROM roles WHERE code='administrateur' LIMIT 1"); $role->execute(); $roleId=(int)$role->fetchColumn();
    $db->prepare('INSERT INTO utilisateurs_roles (utilisateur_id,role_id) VALUES (?,?)')->execute([$id,$roleId]);
    $db->commit();
    fwrite(STDOUT, "Compte administrateur créé pour @$pseudo.\n");
} catch (Throwable $error) {
    $db->rollBack();
    fwrite(STDERR, "Création impossible. Vérifie le schéma et la configuration SQL.\n");
    exit(1);
}
