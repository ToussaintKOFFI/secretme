<?php
declare(strict_types=1);

use SecretMe\Api\V1;

$root = dirname(__DIR__, 2);
$app = require $root . '/bootstrap.php';
date_default_timezone_set((string) $app['timezone']);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

V1::handle();
