<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Services\RealtimeService;

final class RealtimeController extends Controller
{
    public function token(): never
    {
        $user = $this->currentUser();
        if (!$user) $this->json(['ok' => false, 'message' => 'Connecte-toi à nouveau.'], 401);
        $app = require dirname(__DIR__) . '/config/app.php';
        $this->json([
            'ok' => true,
            'url' => $app['realtime_url'],
            'token' => RealtimeService::token((int) $user['id']),
            'expiresIn' => 300,
        ]);
    }

    private function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
