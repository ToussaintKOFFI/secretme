<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);$app=require $root.'/bootstrap.php';date_default_timezone_set($app['timezone']);
$db=SecretMe\Core\Database::connection();SecretMe\Services\GameQuestionService::ensureDailyRotation($db);
$schedule=SecretMe\Services\GameQuestionService::schedule($db);
echo 'Action ou Vérité · dernier renouvellement : '.($schedule['last']?:'aucun').PHP_EOL;
