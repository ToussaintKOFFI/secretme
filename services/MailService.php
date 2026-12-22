<?php
declare(strict_types=1);

namespace SecretMe\Services;

use RuntimeException;
use Throwable;

final class MailService
{
    public static function send(string $recipient, string $subject, string $url, string $message): bool
    {
        $config = require dirname(__DIR__) . '/config/mail.php';
        $from = (string) $config['from_email'];
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            error_log('[SecretMe mail] Adresse destinataire ou expéditeur invalide.');
            return false;
        }

        $body = "Bonjour,\n\n$message\n\n$url\n\nSi tu n’as pas fait cette demande, tu peux ignorer ce message.\n\nSecretMe";
        if ($config['transport'] === 'smtp') {
            return self::sendSmtp($recipient, $subject, $body, $config);
        }
        if ($config['transport'] !== 'mail') {
            error_log('[SecretMe mail] Transport inconnu ; utilise smtp ou mail.');
            return false;
        }

        $headers = [
            'From: ' . self::encodedName((string) $config['from_name']) . ' <' . $from . '>',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Mailer: SecretMe',
        ];
        try {
            $sent = mail($recipient, self::encodedWord($subject), $body, implode("\r\n", $headers));
            if (!$sent) error_log('[SecretMe mail] PHP mail() a retourné false ; vérifie le relais configuré dans le php.ini d’Apache.');
            return $sent;
        } catch (Throwable $error) {
            error_log('[SecretMe mail] Le transport PHP mail() a échoué : ' . $error->getMessage());
            return false;
        }
    }

    private static function sendSmtp(string $recipient, string $subject, string $body, array $config): bool
    {
        $host = (string) $config['host'];
        $port = (int) $config['port'];
        $encryption = (string) $config['encryption'];
        if (!preg_match('/\A[a-z0-9.-]+\z/i', $host) || $port < 1 || $port > 65535 || !in_array($encryption, ['tls','ssl','none'], true)) {
            error_log('[SecretMe mail] Paramètres SMTP invalides dans config/mail.local.php.');
            return false;
        }

        $socket = null;
        try {
            $context = stream_context_create(['ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'allow_self_signed' => false,
            ]]);
            $scheme = $encryption === 'ssl' ? 'ssl' : 'tcp';
            $socket = @stream_socket_client($scheme . '://' . $host . ':' . $port, $errno, $errorMessage, (int) $config['timeout'], STREAM_CLIENT_CONNECT, $context);
            if (!is_resource($socket)) throw new RuntimeException('Connexion SMTP impossible (' . $errno . '): ' . $errorMessage);
            stream_set_timeout($socket, (int) $config['timeout']);
            self::expect(self::readResponse($socket), [220]);
            $capabilities = self::command($socket, 'EHLO secretme.local', [250]);

            if ($encryption === 'tls') {
                self::command($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('La négociation TLS SMTP a échoué.');
                }
                $capabilities = self::command($socket, 'EHLO secretme.local', [250]);
            }

            $username = (string) $config['username'];
            $password = (string) $config['password'];
            if ($username !== '' || $password !== '') {
                preg_match_all('/(?:^|\n)250[- ]AUTH(?:=|\s+)([^\r\n]+)/i', $capabilities, $authMatches);
                $mechanisms = preg_split('/\s+/', strtoupper(implode(' ', $authMatches[1] ?? []))) ?: [];
                if (in_array('PLAIN', $mechanisms, true)) {
                    $authResponse = self::command($socket, 'AUTH PLAIN ' . base64_encode("\0" . $username . "\0" . $password), [235,334]);
                    if (str_starts_with($authResponse, '334')) self::command($socket, base64_encode("\0" . $username . "\0" . $password), [235]);
                } elseif (in_array('LOGIN', $mechanisms, true)) {
                    self::command($socket, 'AUTH LOGIN', [334]);
                    self::command($socket, base64_encode($username), [334]);
                    self::command($socket, base64_encode($password), [235]);
                } else {
                    throw new RuntimeException('Le serveur SMTP ne propose pas AUTH PLAIN ou AUTH LOGIN.');
                }
            }

            $from = (string) $config['from_email'];
            self::command($socket, 'MAIL FROM:<' . $from . '>', [250]);
            self::command($socket, 'RCPT TO:<' . $recipient . '>', [250,251]);
            self::command($socket, 'DATA', [354]);
            $headers = [
                'Date: ' . date(DATE_RFC2822),
                'From: ' . self::encodedName((string) $config['from_name']) . ' <' . $from . '>',
                'To: <' . $recipient . '>',
                'Subject: ' . self::encodedWord($subject),
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
                'X-Mailer: SecretMe',
            ];
            $data = implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($body), 76, "\r\n"));
            self::write($socket, $data . "\r\n.\r\n");
            self::expect(self::readResponse($socket), [250]);
            self::write($socket, "QUIT\r\n");
            return true;
        } catch (Throwable $error) {
            error_log('[SecretMe mail] Envoi SMTP impossible : ' . $error->getMessage());
            return false;
        } finally {
            if (is_resource($socket)) fclose($socket);
        }
    }

    private static function command($socket, string $command, array $expected): string
    {
        self::write($socket, $command . "\r\n");
        $response = self::readResponse($socket);
        self::expect($response, $expected);
        return $response;
    }

    private static function write($socket, string $data): void
    {
        $length = strlen($data);
        $offset = 0;
        while ($offset < $length) {
            $written = fwrite($socket, substr($data, $offset));
            if ($written === false || $written === 0) throw new RuntimeException('La connexion SMTP a été interrompue pendant l’envoi.');
            $offset += $written;
        }
    }

    private static function readResponse($socket): string
    {
        $lines = [];
        do {
            $line = fgets($socket, 2048);
            if ($line === false) {
                $meta = stream_get_meta_data($socket);
                throw new RuntimeException(!empty($meta['timed_out']) ? 'Le serveur SMTP ne répond pas (délai dépassé).' : 'Le serveur SMTP a fermé la connexion.');
            }
            $lines[] = rtrim($line, "\r\n");
            if (count($lines) > 50) throw new RuntimeException('Réponse SMTP trop longue.');
        } while (isset($line[3]) && $line[3] === '-');

        $response = implode("\n", $lines);
        if (!preg_match('/\A(\d{3})[ -]/', $lines[0] ?? '', $match)) throw new RuntimeException('Réponse SMTP illisible : ' . $response);
        return $response;
    }

    private static function expect(string $response, array $expectedCodes): void
    {
        preg_match('/\A(\d{3})/', $response, $match);
        $code = isset($match[1]) ? (int) $match[1] : 0;
        if (!in_array($code, $expectedCodes, true)) throw new RuntimeException('Réponse du serveur SMTP : ' . str_replace("\n", ' | ', $response));
    }

    private static function encodedWord(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    private static function encodedName(string $value): string
    {
        return self::encodedWord($value);
    }
}
