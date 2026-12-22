<?php
declare(strict_types=1);

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

if (!empty($config['ssl_ca'])) {
    if (!defined('PDO::MYSQL_ATTR_SSL_CA')) {
        throw new RuntimeException(
            'Le support SSL de PDO MySQL est indisponible.'
        );
    }

    $options[PDO::MYSQL_ATTR_SSL_CA] = $config['ssl_ca'];

    if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
}

$dsn = "mysql:host={$config['host']};"
     . "port={$config['port']};"
     . "dbname={$config['database']};"
     . "charset={$config['charset']}";

$pdo = new PDO(
    $dsn,
    $config['username'],
    $config['password'],
    $options
);