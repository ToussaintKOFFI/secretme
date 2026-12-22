<?php
declare(strict_types=1);

// Copie ce fichier vers mail.local.php, puis remplace ces exemples par les
// paramètres SMTP de ton fournisseur. Ne partage jamais le mot de passe SMTP.
return [
    'transport' => 'smtp',
    'host' => 'smtp.example.com',
    'port' => 587,
    'encryption' => 'tls', // tls pour STARTTLS, ssl pour TLS implicite
    'username' => 'secretme@example.com',
    'password' => 'MOT_DE_PASSE_SMTP_OU_MOT_DE_PASSE_APPLICATION',
    'from_email' => 'secretme@example.com',
    'from_name' => 'SecretMe',
    'timeout' => 10,
];
