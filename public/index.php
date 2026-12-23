<?php
declare(strict_types=1);

use SecretMe\Controllers\AdminController;
use SecretMe\Controllers\AuthController;
use SecretMe\Controllers\ActivitiesController;
use SecretMe\Controllers\AlbumsController;
use SecretMe\Controllers\GamesController;
use SecretMe\Controllers\GameQuestionsController;
use SecretMe\Controllers\HomeController;
use SecretMe\Controllers\MessageController;
use SecretMe\Controllers\MomentsController;
use SecretMe\Controllers\ProfileController;
use SecretMe\Controllers\RealtimeController;
use SecretMe\Controllers\RevealController;
use SecretMe\Controllers\SettingsController;
use SecretMe\Controllers\SocialController;
use SecretMe\Controllers\SurpriseController;
use SecretMe\Controllers\StoriesController;
use SecretMe\Controllers\ChatController;
use SecretMe\Controllers\IdentificationController;
use SecretMe\Core\Router;

$root = dirname(__DIR__);
$app = require $root . '/bootstrap.php';
date_default_timezone_set($app['timezone']);
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ini_set('session.cookie_secure', '1');
session_name($app['session_name']);
session_start();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Permissions-Policy: geolocation=(), camera=(self), microphone=(self)');

try {
    $route = (string) ($_GET['r'] ?? 'home');
    $method = $_SERVER['REQUEST_METHOD'];
    $controllers = [
        'home' => new HomeController(),
        'auth' => new AuthController(),
        'profiles' => new ProfileController(),
        'messages' => new MessageController(),
        'reveals' => new RevealController(),
        'settings' => new SettingsController(),
        'social' => new SocialController(),
        'moments' => new MomentsController(),
        'activities' => new ActivitiesController(),
        'albums' => new AlbumsController(),
        'games' => new GamesController(),
        'gameQuestions' => new GameQuestionsController(),
        'surprises' => new SurpriseController(),
        'admin' => new AdminController(),
        'stories' => new StoriesController(),
        'chat' => new ChatController(),
        'realtime' => new RealtimeController(),
        'identifications' => new IdentificationController(),
    ];
    $routes = [
        'home' => ['home','index'],
        'about' => ['home','page',['about']],
        'terms' => ['home','page',['terms']],
        'privacy' => ['home','page',['privacy']],
        'help' => ['home','page',['help']],
        'login' => ['POST' => ['auth','login'], 'GET' => ['auth','form',['login']]],
        'register' => ['POST' => ['auth','register'], 'GET' => ['auth','form',['register']]],
        'forgot-password' => ['POST' => ['auth','forgot'], 'GET' => ['auth','forgotForm']],
        'reset-password' => ['POST' => ['auth','reset'], 'GET' => ['auth','resetForm']],
        'verify-email' => ['auth','verifyEmail'],
        'resend-verification' => ['auth','resendVerification'],
        'logout' => ['auth','logout'],
        'public-profile' => ['profiles','show'],
        'profile-avatar' => ['profiles','avatar'],
        'send-message' => ['profiles','send'],
        'profile' => ['profiles','edit'],
        'identification-search' => ['identifications','suggestions'],
        'identifications' => ['identifications','index'],
        'identification-action' => ['identifications','action'],
        'realtime-token' => ['realtime','token'],
        'security' => ['settings','security'],
        'settings' => ['settings','settingsIndex'],
        'inbox' => ['messages','inbox'],
        'message' => ['messages','detail'],
        'sent-message' => ['messages','sentMessage'],
        'message-action' => ['messages','action'],
        'reveals' => ['reveals','index'],
        'reveal-request' => ['reveals','request'],
        'reveal-decision' => ['reveals','decide'],
        'notifications' => ['settings','notificationsList'],
        'notifications-settings' => ['settings','notifications'],
        'notifications-poll' => ['settings','pollNotifications'],
        'notifications-preview' => ['settings','notificationPreview'],
        'push-subscription' => ['settings','pushSubscription'],
        'push-test' => ['settings','pushTest'],
        'pricing' => ['settings','pricing'],
        'subscription' => ['settings','subscription'],
        'truths' => ['social','truths'],
        'answer-question' => ['social','answerQuestion'],
        'challenges' => ['social','challenges'],
        'join-challenge' => ['social','joinChallenge'],
        'posts' => ['social','posts'],
        'post-action' => ['social','postAction'],
        'stories' => ['stories','index'],
        'story-view' => ['stories','view'],
        'story-media' => ['stories','media'],
        'story-action' => ['stories','action'],
        'chat' => ['chat','index'],
        'chat-action' => ['chat','action'],
        'chat-poll' => ['chat','poll'],
        'chat-receipt' => ['chat','receipt'],
        'chat-unread' => ['chat','unread'],
        'chat-media' => ['chat','media'],
        'chat-open-once' => ['chat','openViewOnce'],
        'chat-group-avatar' => ['chat','groupAvatar'],
        'polls' => ['social','polls'],
        'poll-action' => ['social','pollAction'],
        'surprises' => ['surprises','index'],
        'surprise-open' => ['surprises','open'],
        'surprise' => ['surprises','show'],
        'surprise-react' => ['surprises','react'],
        'moments' => ['moments','index'],
        'calendar-create' => ['moments','create'],
        'calendar-join' => ['moments','join'],
        'calendar' => ['moments','show'],
        'calendar-rename' => ['moments','rename'],
        'activities' => ['activities','index'],
        'activity' => ['activities','show'],
        'activity-action' => ['activities','action'],
        'albums' => ['albums','index'],
        'album' => ['albums','show'],
        'album-photo' => ['albums','photo'],
        'album-action' => ['albums','action'],
        'games' => ['games','index'],
        'game-action' => ['games','action'],
        'game-questions' => ['gameQuestions','index'],
        'game-question-action' => ['gameQuestions','action'],
        'game-question-import' => ['gameQuestions','import'],
        'game-question-renew' => ['gameQuestions','renew'],
        'admin' => ['admin','index'],
        'admin-moderate' => ['admin','moderate'],
        'admin-feature-quotas' => ['admin','configureQuotas'],
        'admin-identification-moderate' => ['admin','moderateIdentification'],
    ];
    Router::dispatch($route, $method, $routes, $controllers);
} catch (PDOException $error) {
    http_response_code(503);
    $databaseErrorCode = (string) $error->getCode();
    $databaseDriverCode = (string) ($error->errorInfo[1] ?? 'inconnu');
    error_log(sprintf(
        '[SecretMe DB] Échec PDO SQLSTATE=%s driver=%s à %s:%d.',
        $databaseErrorCode,
        $databaseDriverCode,
        $error->getFile(),
        $error->getLine()
    ));
    $databaseIssue = match ($databaseErrorCode) {
        '9001' => 'ssl',
        '9002' => 'config',
        '2002','2003' => 'server',
        '1045' => 'credentials',
        '1049' => 'database',
        '42000','42S02','42S22' => 'query',
        default => 'unknown',
    };
    $setup = $root . '/views/shared/database-unavailable.php';
    require $setup;
}
