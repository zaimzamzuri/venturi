<?php
// Outgoing HTTPS requests (payment services, ad platforms, webhooks), with time limits and
// certificate checks. Tests point services at a local stand-in through HTTP_TEST_MAP in config.php.

declare(strict_types=1);

namespace Venturi;

final class Http
{
    /**
     * $body: an array is sent as JSON, or as a form when a header says
     * 'Content-Type: application/x-www-form-urlencoded'; a string is sent as it is.
     * Returns ['status' => 200, 'body' => '...', 'json' => array|null, 'headers' => [lower-case name => value]].
     * Throws RuntimeException when no answer came (network error, time limit).
     */
    public static function request(string $method, string $url, array $headers = [], array|string|null $body = null, int $timeout = 30): array
    {
        if (Demo::on()) {
            throw new \RuntimeException('The public demo calls no outside services: on your own copy, this works.');
        }
        $url = self::mapped($url);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' && !$local) {
            throw new \RuntimeException('Only HTTPS addresses can be called: ' . $url);
        }
        $form = (bool) preg_grep('#^content-type:\s*application/x-www-form-urlencoded#i', $headers);
        if (is_array($body)) {
            if ($form) {
                $body = http_build_query($body);
            } else {
                $body = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (!preg_grep('/^content-type:/i', $headers)) {
                    $headers[] = 'Content-Type: application/json';
                }
            }
        }
        if (!preg_grep('/^accept:/i', $headers)) {
            $headers[] = 'Accept: application/json';
        }
        $answer = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'Venturi/' . VENTURI_VERSION,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$answer) {
                if (str_contains($line, ':')) {
                    [$n, $v] = explode(':', $line, 2);
                    $answer[strtolower(trim($n))] = trim($v);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $body);
        }
        $out = curl_exec($ch);
        if ($out === false) {
            $err = curl_error($ch);
            throw new \RuntimeException(parse_url($url, PHP_URL_HOST) . ' could not be reached: ' . $err);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $json = json_decode((string) $out, true);
        return ['status' => $status, 'body' => (string) $out, 'json' => is_array($json) ? $json : null, 'headers' => $answer];
    }

    /** The same as HTTP_TEST_MAP, for stand-ins that tests/run.php starts itself. */
    public static array $standIns = [];

    /** Test installs send a service's requests to a local stand-in (config: HTTP_TEST_MAP = ['https://api.stripe.com' => 'http://127.0.0.1:8096/stripe']). */
    private static function mapped(string $url): string
    {
        foreach (self::$standIns + (defined('HTTP_TEST_MAP') && is_array(HTTP_TEST_MAP) ? HTTP_TEST_MAP : []) as $from => $to) {
            if (str_starts_with($url, $from)) {
                return $to . substr($url, strlen($from));
            }
        }
        return $url;
    }
}
