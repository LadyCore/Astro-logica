<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Sends visitor feedback email via PHP mail() or optional SMTP (Hostinger-friendly).
 */
final class FeedbackMailer
{
    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
    ) {
    }

    /**
     * @param array{
     *   type: string,
     *   message: string,
     *   email: string,
     *   page_url: string,
     *   timestamp: string
     * } $payload
     */
    public function send(array $payload): bool
    {
        $mail = is_array($this->config['feedback_mail'] ?? null)
            ? $this->config['feedback_mail']
            : [];

        $to = trim((string) ($mail['to'] ?? 'astro.logica.uge@gmail.com'));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $to = 'astro.logica.uge@gmail.com';
        }

        $typeLabel = $payload['type'] === 'bug' ? 'Falla / bug' : 'Sugerencia';
        $subject = '[Astro-lógica] ' . $typeLabel;
        $body = $this->buildBody($payload, $typeLabel);
        $fromAddress = trim((string) ($mail['from_address'] ?? 'noreply@astro-logica.local'));
        if ($fromAddress === '' || !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            $fromAddress = 'noreply@localhost';
        }
        $fromName = trim((string) ($mail['from_name'] ?? 'Astro-lógica'));
        if ($fromName === '') {
            $fromName = 'Astro-lógica';
        }

        $replyTo = trim((string) ($payload['email'] ?? ''));
        $driver = strtolower(trim((string) ($mail['driver'] ?? 'mail')));

        if ($driver === 'log') {
            return $this->sendLog($to, $subject, $body, $payload);
        }

        if ($driver === 'smtp') {
            return $this->sendSmtp($to, $subject, $body, $fromAddress, $fromName, $replyTo, $mail);
        }

        return $this->sendMail($to, $subject, $body, $fromAddress, $fromName, $replyTo);
    }

    /**
     * Local / debug sink (writes under storage/cache/feedback/).
     *
     * @param array<string, mixed> $payload
     */
    private function sendLog(string $to, string $subject, string $body, array $payload): bool
    {
        $dir = dirname(__DIR__, 2) . '/storage/cache/feedback';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/outbox-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.json';
        $json = json_encode([
            'to' => $to,
            'subject' => $subject,
            'body' => $body,
            'payload' => $payload,
            'logged_at' => time(),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            return false;
        }

        return @file_put_contents($file, $json, LOCK_EX) !== false;
    }

    /**
     * @param array{
     *   type: string,
     *   message: string,
     *   email: string,
     *   page_url: string,
     *   timestamp: string
     * } $payload
     */
    private function buildBody(array $payload, string $typeLabel): string
    {
        $lines = [
            'Nuevo mensaje desde Astro-lógica',
            '',
            'Tipo: ' . $typeLabel,
            'Mensaje:',
            $payload['message'],
            '',
            'Email de contacto: ' . ($payload['email'] !== '' ? $payload['email'] : '(no indicado)'),
            'Página: ' . $payload['page_url'],
            'Fecha/hora: ' . $payload['timestamp'],
        ];

        return implode("\n", $lines);
    }

    private function sendMail(
        string $to,
        string $subject,
        string $body,
        string $fromAddress,
        string $fromName,
        string $replyTo,
    ): bool {
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'From: ' . $this->formatAddress($fromName, $fromAddress),
            'X-Mailer: Astro-logica-Feedback',
        ];
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: ' . $replyTo;
        }

        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

        return @mail($to, $encodedSubject, $body, implode("\r\n", $headers));
    }

    /**
     * Minimal SMTP client (AUTH LOGIN) — no Composer dependency.
     *
     * @param array<string, mixed> $mail
     */
    private function sendSmtp(
        string $to,
        string $subject,
        string $body,
        string $fromAddress,
        string $fromName,
        string $replyTo,
        array $mail,
    ): bool {
        $host = trim((string) ($mail['host'] ?? ''));
        $port = (int) ($mail['port'] ?? 587);
        $username = (string) ($mail['username'] ?? '');
        $password = (string) ($mail['password'] ?? '');
        $encryption = strtolower(trim((string) ($mail['encryption'] ?? 'tls')));
        $timeout = max(5, (int) ($mail['timeout'] ?? 20));

        if ($host === '' || $port <= 0) {
            return false;
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $fp = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
        if (!is_resource($fp)) {
            return false;
        }
        stream_set_timeout($fp, $timeout);

        try {
            if (!$this->expectSmtp($fp, [220])) {
                return false;
            }
            $ehloHost = 'localhost';
            if (!$this->smtpCommand($fp, 'EHLO ' . $ehloHost, [250])) {
                return false;
            }
            if ($encryption === 'tls') {
                if (!$this->smtpCommand($fp, 'STARTTLS', [220])) {
                    return false;
                }
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    return false;
                }
                if (!$this->smtpCommand($fp, 'EHLO ' . $ehloHost, [250])) {
                    return false;
                }
            }

            if ($username !== '') {
                if (!$this->smtpCommand($fp, 'AUTH LOGIN', [334])) {
                    return false;
                }
                if (!$this->smtpCommand($fp, base64_encode($username), [334])) {
                    return false;
                }
                if (!$this->smtpCommand($fp, base64_encode($password), [235])) {
                    return false;
                }
            }

            if (!$this->smtpCommand($fp, 'MAIL FROM:<' . $fromAddress . '>', [250])) {
                return false;
            }
            if (!$this->smtpCommand($fp, 'RCPT TO:<' . $to . '>', [250, 251])) {
                return false;
            }
            if (!$this->smtpCommand($fp, 'DATA', [354])) {
                return false;
            }

            $headers = [
                'Date: ' . date('r'),
                'From: ' . $this->formatAddress($fromName, $fromAddress),
                'To: <' . $to . '>',
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
                'X-Mailer: Astro-logica-Feedback',
            ];
            if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                $headers[] = 'Reply-To: ' . $replyTo;
            }

            $data = implode("\r\n", $headers) . "\r\n\r\n" . $this->dotStuff($body) . "\r\n.";
            if (!$this->smtpCommand($fp, $data, [250])) {
                return false;
            }
            $this->smtpCommand($fp, 'QUIT', [221]);

            return true;
        } finally {
            fclose($fp);
        }
    }

    private function formatAddress(string $name, string $email): string
    {
        $safeName = str_replace(["\r", "\n", '"'], '', $name);

        return '"' . $safeName . '" <' . $email . '>';
    }

    private function dotStuff(string $body): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $body);
        $lines = explode("\n", $normalized);
        foreach ($lines as &$line) {
            if (str_starts_with($line, '.')) {
                $line = '.' . $line;
            }
        }
        unset($line);

        return implode("\r\n", $lines);
    }

    /** @param resource $fp @param list<int> $ok */
    private function smtpCommand($fp, string $command, array $ok): bool
    {
        fwrite($fp, $command . "\r\n");

        return $this->expectSmtp($fp, $ok);
    }

    /** @param resource $fp @param list<int> $ok */
    private function expectSmtp($fp, array $ok): bool
    {
        $response = '';
        while (($line = fgets($fp, 515)) !== false) {
            $response .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        if ($response === '') {
            return false;
        }
        $code = (int) substr($response, 0, 3);

        return in_array($code, $ok, true);
    }
}
