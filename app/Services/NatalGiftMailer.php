<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\NatalGiftStore;

/**
 * Hands the FreeAstroAPI natal report PDF and the winner email to Euge.
 * Uses the same feedback_mail driver as the site contact form.
 * Never sends the report to the winner. Markdown-only handoff is refused.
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
     * @return array{ok:bool, error:?string, to:string, subject:string, body:string, attachment:?string}
     */
    public function sendHandoff(array $win, string $pdfBytes, bool $dryRun): array
    {
        if (!$this->isPdf($pdfBytes)) {
            return [
                'ok' => false,
                'error' => 'pdf_missing',
                'to' => self::TO,
                'subject' => '[Astro-lógica] Natal gift report',
                'body' => '',
                'attachment' => null,
            ];
        }

        $message = $this->buildMessage($win, $pdfBytes);
        if ($dryRun) {
            $written = $this->writeOutbox($message);
            return [
                'ok' => $written,
                'error' => $written ? null : 'outbox_write_failed',
                'to' => $message['to'],
                'subject' => $message['subject'],
                'body' => $message['body'],
                'attachment' => $message['attachment_name'],
            ];
        }

        $sent = $this->send($message);
        return [
            'ok' => $sent,
            'error' => $sent ? null : $this->mailUnavailableReason(),
            'to' => $message['to'],
            'subject' => $message['subject'],
            'body' => $message['body'],
            'attachment' => $message['attachment_name'],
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
     * @return array{to:string, subject:string, body:string, reply_to:string, attachment_name:string, attachment_bytes:string, attachment_type:string}
     */
    public function buildMessage(array $win, string $pdfBytes): array
    {
        $email = trim((string) ($win['email'] ?? ''));
        $birth = is_array($win['birth'] ?? null) ? $win['birth'] : [];
        $kinds = is_array($win['kinds'] ?? null) ? implode(', ', $win['kinds']) : '';
        $winId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($win['id'] ?? '')) ?: 'report';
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
            'The FreeAstroAPI natal report PDF is attached, including the natal wheel.',
            '',
        ];

        return [
            'to' => self::TO,
            'subject' => '[Astro-lógica] Natal gift report',
            'body' => implode("\n", $lines),
            'reply_to' => $email,
            'attachment_name' => 'natal-gift-' . $winId . '.pdf',
            'attachment_bytes' => $pdfBytes,
            'attachment_type' => 'application/pdf',
        ];
    }

    /**
     * Multipart body with the PDF attachment. Used by mail() and SMTP.
     *
     * @param array{to:string, subject:string, body:string, reply_to:string, attachment_name:string, attachment_bytes:string, attachment_type:string} $message
     * @return array{headers:list<string>, body:string, boundary:string}
     */
    public function mimeParts(array $message): array
    {
        $boundary = 'astro-gift-' . bin2hex(random_bytes(8));
        $encodedPdf = chunk_split(base64_encode($message['attachment_bytes']), 76, "\r\n");
        $body = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . str_replace(["\r\n", "\r"], "\n", $message['body']) . "\r\n"
            . '--' . $boundary . "\r\n"
            . 'Content-Type: ' . $message['attachment_type'] . '; name="' . $message['attachment_name'] . "\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . 'Content-Disposition: attachment; filename="' . $message['attachment_name'] . "\"\r\n\r\n"
            . $encodedPdf
            . '--' . $boundary . "--\r\n";

        return [
            'boundary' => $boundary,
            'body' => $body,
            'headers' => [
                'MIME-Version: 1.0',
                'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
                'X-Mailer: Astro-logica-Natal-Gift',
            ],
        ];
    }

    public function isPdf(string $bytes): bool
    {
        return str_starts_with($bytes, '%PDF');
    }

    /**
     * @param array{to:string, subject:string, body:string, reply_to:string, attachment_name:string, attachment_bytes:string, attachment_type:string} $message
     */
    private function writeOutbox(array $message): bool
    {
        $stamp = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        $pdfName = 'handoff-' . $stamp . '.pdf';
        $pdfPath = NatalGiftStore::outboxDir() . '/' . $pdfName;
        if (@file_put_contents($pdfPath, $message['attachment_bytes'], LOCK_EX) === false) {
            return false;
        }

        $file = NatalGiftStore::outboxDir() . '/handoff-' . $stamp . '.json';
        $json = json_encode([
            'to' => $message['to'],
            'subject' => $message['subject'],
            'body' => $message['body'],
            'reply_to' => $message['reply_to'],
            'attachment_name' => $message['attachment_name'],
            'attachment_type' => $message['attachment_type'],
            'attachment_path' => $pdfPath,
            'attachment_bytes' => strlen($message['attachment_bytes']),
            'attachment_sha256' => hash('sha256', $message['attachment_bytes']),
            'dry_run' => true,
            'logged_at' => time(),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            return false;
        }
        return @file_put_contents($file, $json, LOCK_EX) !== false;
    }

    /**
     * @param array{to:string, subject:string, body:string, reply_to:string, attachment_name:string, attachment_bytes:string, attachment_type:string} $message
     */
    private function send(array $message): bool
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
            return $this->sendSmtp($message, $fromAddress, $fromName, $mail);
        }

        $mime = $this->mimeParts($message);
        $headers = $mime['headers'];
        $headers[] = 'From: ' . $this->formatAddress($fromName, $fromAddress);
        if ($message['reply_to'] !== '' && filter_var($message['reply_to'], FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: ' . $message['reply_to'];
        }
        $encodedSubject = '=?UTF-8?B?' . base64_encode($message['subject']) . '?=';
        return @mail($message['to'], $encodedSubject, $mime['body'], implode("\r\n", $headers));
    }

    /**
     * @param array{to:string, subject:string, body:string, reply_to:string, attachment_name:string, attachment_bytes:string, attachment_type:string} $message
     * @param array<string, mixed> $mail
     */
    private function sendSmtp(
        array $message,
        string $fromAddress,
        string $fromName,
        array $mail,
    ): bool {
        $host = trim((string) ($mail['host'] ?? ''));
        $port = (int) ($mail['port'] ?? 587);
        $username = (string) ($mail['username'] ?? '');
        $password = (string) ($mail['password'] ?? '');
        $encryption = strtolower(trim((string) ($mail['encryption'] ?? 'tls')));
        $timeout = max(60, (int) ($mail['timeout'] ?? 20));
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
            if (!$this->smtpCommand($fp, 'RCPT TO:<' . $message['to'] . '>', [250, 251])) {
                return false;
            }
            if (!$this->smtpCommand($fp, 'DATA', [354])) {
                return false;
            }
            $mime = $this->mimeParts($message);
            $headers = [
                'Date: ' . date('r'),
                'From: ' . $this->formatAddress($fromName, $fromAddress),
                'To: <' . $message['to'] . '>',
                'Subject: =?UTF-8?B?' . base64_encode($message['subject']) . '?=',
            ];
            $headers = array_merge($headers, $mime['headers']);
            if ($message['reply_to'] !== '' && filter_var($message['reply_to'], FILTER_VALIDATE_EMAIL)) {
                $headers[] = 'Reply-To: ' . $message['reply_to'];
            }
            $data = implode("\r\n", $headers) . "\r\n\r\n" . $this->dotStuff($mime['body']) . "\r\n.";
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
