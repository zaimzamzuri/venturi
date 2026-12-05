<?php
// Email: order receipts, digital downloads, sign-in help. Sent by SMTP (Settings > Email) or PHP's
// mail(). Mail always goes through the jobs queue, so a slow mail server never slows a checkout.

declare(strict_types=1);

namespace Venturi;

final class Mailer
{
    /**
     * Emails from the last 7 days that haven't gone out, still being tried or given up: how many,
     * how many were given up, and the latest reason. For the notices on Today and Settings > Email.
     * Null when every email went out.
     */
    public static function trouble(): ?array
    {
        if (Demo::on()) {
            return null;
        }
        $since = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        $where = "type = 'mail' AND done_at IS NULL AND last_error IS NOT NULL AND created_at >= ?";
        $n = (int) Db::value("SELECT COUNT(*) FROM jobs WHERE $where", [$since]);
        if ($n === 0) {
            return null;
        }
        return [
            'n' => $n,
            'given_up' => (int) Db::value("SELECT COUNT(*) FROM jobs WHERE $where AND failed_at IS NOT NULL", [$since]),
            'why' => (string) Db::value("SELECT last_error FROM jobs WHERE $where ORDER BY id DESC LIMIT 1", [$since]),
        ];
    }

    /** Queue an email. $html is the finished body (use Mailer::layout() for the standard frame). */
    public static function queue(string $to, string $subject, string $html, array $from = []): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        Jobs::push('mail', ['to' => $to, 'subject' => $subject, 'html' => $html, 'from' => $from]);
    }

    /** The job: send now, throw to try again later. */
    public static function deliver(array $p): void
    {
        $r = self::send((string) $p['to'], (string) $p['subject'], (string) $p['html'], (array) ($p['from'] ?? []));
        if ($r !== true) {
            throw new \RuntimeException('Email to ' . $p['to'] . ' failed: ' . $r);
        }
    }

    /** Send one HTML email. Returns true, or the reason it failed. $cfg overrides saved settings (for the test button). */
    public static function send(string $to, string $subject, string $html, array $from = [], array $cfg = []): bool|string
    {
        if (Demo::on()) {
            return true; // the public demo sends no emails (its buyers are made up)
        }
        $get = fn(string $k, string $d = '') => (string) ($cfg[$k] ?? Settings::get('mail_' . $k, $d));
        $mailer = $get('mailer', 'mail');
        $fromEmail = trim((string) ($from['email'] ?? '')) ?: $get('from_email');
        $fromName = (string) ($from['name'] ?? '') ?: $get('from_name', 'Venturi');
        $socket = null;
        try {
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Not a valid recipient address.');
            }
            if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Set the "From" address in Settings > Email.');
            }
            $domain = substr((string) strrchr($fromEmail, '@'), 1);
            $body = rtrim(chunk_split(base64_encode($html), 76, "\r\n"));
            $headers = [
                'From' => self::address($fromEmail, $fromName),
                'Reply-To' => '<' . (filter_var($from['reply_to'] ?? '', FILTER_VALIDATE_EMAIL) ? $from['reply_to'] : $fromEmail) . '>',
                'Date' => date('r'),
                'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
                'MIME-Version' => '1.0',
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Transfer-Encoding' => 'base64',
            ];
            $lines = '';
            foreach ($headers as $k => $v) {
                $lines .= "$k: $v\r\n";
            }
            $subj = self::headerText($subject);

            if ($mailer === 'log') {
                // Tests and trial runs: written to storage/logs/mail.log instead of sent.
                @file_put_contents(STORAGE . '/logs/mail.log', json_encode(['to' => $to, 'subject' => $subject, 'from' => $fromEmail, 'html' => $html, 'at' => now()]) . "\n", FILE_APPEND | LOCK_EX);
                return true;
            }
            if ($mailer === 'mail') {
                if (!@mail($to, $subj, $body, rtrim($lines))) {
                    throw new \RuntimeException('This server could not send it with PHP mail(): it may have no mail program set up. Choose SMTP in Settings > Email.');
                }
                return true;
            }

            $host = trim($get('host'));
            $port = (int) $get('port', '587');
            $enc = $get('encryption', 'tls');
            if ($host === '' || $port <= 0) {
                throw new \RuntimeException('Set the SMTP host and port in Settings > Email.');
            }
            $socket = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 10);
            if (!$socket) {
                throw new \RuntimeException("Could not reach the mail server: $errstr ($errno)");
            }
            stream_set_timeout($socket, 20);
            $read = function (array $expect) use ($socket): string {
                $data = '';
                while (($line = fgets($socket, 1024)) !== false) {
                    $data .= $line;
                    if (substr($line, 3, 1) === ' ') {
                        break;
                    }
                }
                if (!in_array((int) substr($data, 0, 3), $expect, true)) {
                    throw new \RuntimeException('The mail server answered: ' . trim($data !== '' ? $data : '(nothing, timed out)'));
                }
                return $data;
            };
            $write = fn(string $l) => fwrite($socket, $l . "\r\n");
            $helo = parse_url(url(), PHP_URL_HOST) ?: (gethostname() ?: 'localhost');
            $read([220]);
            $write("EHLO $helo");
            $read([250]);
            if ($enc === 'tls') {
                $write('STARTTLS');
                $read([220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('Could not start TLS with the mail server.');
                }
                $write("EHLO $helo");
                $read([250]);
            }
            $user = $get('username');
            if ($user !== '') {
                $write('AUTH LOGIN');
                $read([334]);
                $write(base64_encode($user));
                $read([334]);
                $write(base64_encode(Crypto::open($get('password'))));
                $read([235]);
            }
            $write("MAIL FROM:<$fromEmail>");
            $read([250]);
            $write("RCPT TO:<$to>");
            $read([250, 251]);
            $write('DATA');
            $read([354]);
            $write("To: <$to>\r\nSubject: $subj\r\n$lines\r\n$body\r\n.");
            $read([250]);
            $write('QUIT');
            return true;
        } catch (\Throwable $e) {
            return $e->getMessage();
        } finally {
            if ($socket) {
                fclose($socket);
            }
        }
    }

    /** The standard email frame: the store's name and accent, a title, the body, a quiet footer. */
    public static function layout(array $store, string $title, string $bodyHtml, string $footer = ''): string
    {
        $theme = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
        return render('emails/layout', ['store' => $store, 'theme' => $theme, 'title' => $title, 'body' => $bodyHtml, 'footer' => $footer]);
    }

    /** A button for an email body, in the store's accent colour. */
    public static function button(array $store, string $label, string $url): string
    {
        $theme = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
        $font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
        return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 22px;"><tr><td class="vt-btn" style="border-radius:10px;background:' . e($theme['accent']) . ';">'
            . '<a href="' . e($url) . '" style="display:inline-block;padding:14px 24px;font:700 16px/1.2 ' . $font . ';color:' . e(Theme::readableOn($theme['accent'])) . ';text-decoration:none;border-radius:10px;">'
            . e($label) . '</a></td></tr></table>';
    }

    private static function headerText(string $text): string
    {
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text));
        return preg_match('/[^\x20-\x7E]/', $text) ? mb_encode_mimeheader($text, 'UTF-8', 'B', "\r\n") : $text;
    }

    private static function address(string $email, string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $name));
        if ($name === '') {
            return "<$email>";
        }
        if (preg_match('/[^\x20-\x7E]/', $name)) {
            $name = self::headerText($name);
        } elseif (preg_match('/[()<>\[\]:;@\\\\,."]/', $name)) {
            $name = '"' . addcslashes($name, '"\\') . '"';
        }
        return "$name <$email>";
    }
}
