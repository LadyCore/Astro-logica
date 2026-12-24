<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\NatalGiftStore;

/**
 * Hands the English natal report and the winner email to Euge.
 * Uses the same feedback_mail driver as the site contact form.
 * Never sends the report to the winner.
 */
final class NatalGiftMailer
{
    public const TO = 'astro.logica.uge@gmail.com';

    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
    ) {
    }

    /**
     * @param array<string, mixed> $win
     * @return array{ok:bool, error:?string, to:string, subject:string, body:string}
     */
    public function sendHandoff(array $win, string $reportMarkdown, bool $dryRun): array
    {
        $message = $this->buildMessage($win, $reportMarkdown);
        if ($dryRun) {
            $written = $this->writeOutbox($message);
            return [
                'ok' => $written,
                'error' => $written ? null : 'outbox_write_failed',
                'to' => $message['to'],
                'subject' => $message['subject'],
                'body' => $message['body'],
            ];
        }

        $sent = $this->send($message['to'], $message['subject'], $message['body'], $message['reply_to']);
        return [
            'ok' => $sent,
            'error' => $sent ? null : $this->mailUnavailableReason(),
            'to' => $message['to'],
            'subject' => $message['subject'],
            'body' => $message['body'],
        ];
    }

    public function mailUnavailableReason(): string
    {
        $mail = $this->mailConfig();
        $driver = strtolower(trim((string) ($mail['driver'] ?? 'mail')));
        if ($driver === 'smtp') {
            if (trim((string) ($mail['host'] ?? '')) === '') {
                return 'smtp_host_missing';
            }
            if (trim((string) ($mail['username'] ?? '')) === '' || (string) ($mail['password'] ?? '') === '') {
                return 'smtp_credentials_missing';
            }
            return 'smtp_send_failed';
        }
        if ($driver === 'log') {
            return 'mail_driver_log';
        }
        if (!function_exists('mail')) {
            return 'php_mail_unavailable';
        }
        $sendmail = (string) ini_get('sendmail_path');
        $binary = trim(explode(' ', $sendmail)[0] ?? '');
        if ($binary === '' || !is_executable($binary)) {
            return 'sendmail_missing';
        }
        return 'mail_send_failed';
    }

    /**
     * @param array<string, mixed> $win
     * @return array{to:string, subject:string, body:string, reply_to:string}
     */
    public function buildMessage(array $win, string $reportMarkdown): array
    {
        $email = trim((string) ($win['email'] ?? ''));
        $birth = is_array($win['birth'] ?? null) ? $win['birth'] : [];
        $kinds = is_array($win['kinds'] ?? null) ? implode(', ', $win['kinds']) : '';
        $lines = [
            'Natal gift handoff for Astro-lógica.',
            '',
            'Winner email: ' . ($email !== '' ? $email : '(missing)'),
            'Win id: ' . (string) ($win['id'] ?? ''),
            'Kinds: ' . $kinds,
            'Month: ' . (string) ($win['month'] ?? ''),
            'Name: ' . (string) ($birth['name'] ?? ''),
            'Birth: ' . sprintf(
                '%04d-%02d-%02d %02d:%02d',
                (int) ($birth['year'] ?? 0),
                (int) ($birth['month'] ?? 0),
                (int) ($birth['day'] ?? 0),
                (int) ($birth['hour'] ?? 0),
                (int) ($birth['minute'] ?? 0),
            ),
            'Place: ' . (string) ($birth['city'] ?? ''),
            'Timezone: ' . (string) ($birth['tz_str'] ?? ''),
            '',
            'Full English natal report:',
            '',
            trim($reportMarkdown),
            '',
        ];

        return [
            'to' => self::TO,
            'subject' => '[Astro-lógica] Natal gift report',
            'body' => implode("\n", $lines),
            'reply_to' => $email,
        ];
    }

    /**
     * @param array{to:string, subject:string, body:string, reply_to:string} $message
     */
    private function writeOutbox(array $message): bool
    {
        $file = NatalGiftStore::outboxDir() . '/handoff-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.json';
        $json = json_encode([
            'to' => $message['to'],
            'subject' => $message['subject'],
            'body' => $message['body'],
            'reply_to' => $message['reply_to'],
            'dry_run' => true,
            'logged_at' => time(),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            return false;
        }
        return @file_put_contents($file, $json, LOCK_EX) !== false;
    }

    private function send(string $to, string $subject, string $body, string $replyTo): bool
    {
        $mail = $this->mailConfig();
        $driver = strtolower(trim((string) ($mail['driver'] ?? 'mail')));
        $fromAddress = trim((string) ($mail['from_address'] ?? 'noreply@astro-logica.local'));
        if ($fromAddress === '' || !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            $fromAddress = 'noreply@localhost';
        }
        $fromName = trim((string) ($mail['from_name'] ?? 'Astro-lógica'));
        if ($fromName === '') {
            $fromName = 'Astro-lógica';
        }

        if ($driver === 'log') {
            return false;
        }
        if ($driver === 'smtp') {
            return $this->sendSmtp($to, $subject, $body, $fromAddress, $fromName, $replyTo, $mail);
        }

        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'From: ' . $this->formatAddress($fromName, $fromAddress),
            'X-Mailer: Astro-logica-Natal-Gift',
        ];
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: ' . $replyTo;
        }
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        return @mail($to, $encodedSubject, $body, implode("\r\n", $headers));
    }

    /**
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
            if (!$this->expectSmtp($fp, [220]) || !$this->smtpCommand($fp, 'EHLO localhost', [250])) {
                return false;
            }
            if ($encryption === 'tls') {
                if (!$this->smtpCommand($fp, 'STARTTLS', [220])) {
                    return false;
                }
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    return false;
                }
                if (!$this->smtpCommand($fp, 'EHLO localhost', [250])) {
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
                'X-Mailer: Astro-logica-Natal-Gift',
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

    /** @return array<string, mixed> */
    private function mailConfig(): array
    {
        return is_array($this->config['feedback_mail'] ?? null) ? $this->config['feedback_mail'] : [];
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
