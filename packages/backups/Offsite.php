<?php
// Copies of each backup kept somewhere other than this server, so losing the server doesn't lose
// the backups: S3-compatible storage (Amazon S3, Cloudflare R2, Backblaze B2, Wasabi, DigitalOcean
// Spaces, MinIO...) or an SFTP server. Plain PHP and curl: S3 requests are signed with AWS Signature
// Version 4 here, and SFTP is curl's own (most PHP builds have it; supported() says).
//
// Copies go in {folder}/db/ and {folder}/files/, sealed with the passphrase when one is set, and only
// the newest ones are kept there.

declare(strict_types=1);

namespace Pkg\Backups;

final class Offsite
{
    /** Files bigger than this go to S3 in parts of $partSize (S3 takes one upload of up to 5 GB). */
    public static int $multipartOver = 67108864;
    public static int $partSize = 16777216;

    /** @param array $c the module's settings: offsite, s3_*, sftp_*, offsite_keep, offsite_keep_files, passphrase */
    public function __construct(private array $c)
    {
    }

    private function c(string $key, string $default = ''): string
    {
        $v = trim((string) ($this->c[$key] ?? ''));
        return $v === '' ? $default : $v;
    }

    public function kind(): string
    {
        return in_array($this->c('offsite'), ['s3', 'sftp'], true) ? $this->c('offsite') : '';
    }

    /** Can this PHP reach the destination at all? (SFTP needs a curl built with it.) */
    public static function supported(string $kind): bool
    {
        if (!function_exists('curl_init')) {
            return false;
        }
        return $kind !== 'sftp' || in_array('sftp', curl_version()['protocols'] ?? [], true);
    }

    /** What's missing from the settings, in a few words, or null. */
    public function problem(): ?string
    {
        $k = $this->kind();
        if ($k === '') {
            return 'Off-site copies are off.';
        }
        if (!self::supported($k)) {
            return $k === 'sftp' ? "This server's PHP can't use SFTP: its curl was built without it. Use S3-compatible storage, or ask your host for curl with SFTP." : "This server's PHP has no curl.";
        }
        if ($k === 's3') {
            foreach (['s3_bucket' => 'the bucket', 's3_key' => 'the access key ID', 's3_secret' => 'the secret access key'] as $key => $what) {
                if ($this->c($key) === '') {
                    return "For off-site copies, add $what.";
                }
            }
            return $this->endpoint() === null ? 'The storage address must start with https://.' : null;
        }
        if ($this->c('sftp_host') === '' || $this->c('sftp_user') === '') {
            return 'For off-site copies, add the SFTP server and the user name.';
        }
        if ((string) ($this->c['sftp_password'] ?? '') === '' && $this->c('sftp_key') === '') {
            return 'For off-site copies, add the SFTP password or a private key.';
        }
        return null;
    }

    /** Where the copies go, for people: "the bucket shop-backups on s3.ap-southeast-1.amazonaws.com". */
    public function where(): string
    {
        if ($this->kind() === 's3') {
            $ep = $this->endpoint();
            return 'the bucket ' . $this->c('s3_bucket') . ($ep ? ' on ' . parse_url($ep, PHP_URL_HOST) : '');
        }
        return $this->kind() === 'sftp' ? $this->c('sftp_user') . '@' . $this->c('sftp_host') : '';
    }

    public function keep(string $type): int
    {
        return max(1, min(365, (int) ($type === 'db' ? $this->c('offsite_keep', '30') : $this->c('offsite_keep_files', '8'))));
    }

    // ---- What the module uses ------------------------------------------------------------------------

    /** Send a copy of a backup there (sealed when there's a passphrase), then keep only the newest. Returns the copy's name. */
    public function send(string $path, string $type, array $facts = []): string
    {
        $problem = $this->problem();
        if ($problem !== null) {
            throw new \RuntimeException($problem);
        }
        $name = basename($path);
        $pass = (string) ($this->c['passphrase'] ?? '');
        $tmp = null;
        try {
            if ($pass !== '') {
                $tmp = dirname($path) . '/.' . $name . Archive::SEALED . '.part';
                Archive::seal($path, $tmp, $pass, $facts);
                $name .= Archive::SEALED;
            }
            $this->put($tmp ?? $path, $type . '/' . $name);
        } finally {
            if ($tmp !== null) {
                @unlink($tmp);
            }
        }
        $this->prune($type);
        return $name;
    }

    /** The copies there, newest first: [['name', 'size', 'time', 'sealed']]. */
    public function list(string $type): array
    {
        $problem = $this->problem();
        if ($problem !== null) {
            throw new \RuntimeException($problem);
        }
        $pattern = $type === 'db' ? '/^[\w.-]+\.sql(\.enc)?$/' : '/^[\w.-]+\.zip(\.enc)?$/';
        $out = [];
        foreach ($this->kind() === 's3' ? $this->s3List($type . '/') : $this->sftpList($type) as $f) {
            if (preg_match($pattern, $f['name'])) {
                $f['time'] = Archive::timeFromName($f['name']) ?? $f['time'];
                $f['sealed'] = str_ends_with($f['name'], Archive::SEALED);
                $out[] = $f;
            }
        }
        usort($out, fn($a, $b) => [$b['time'], Archive::copyNumber($b['name']), $b['name']] <=> [$a['time'], Archive::copyNumber($a['name']), $a['name']]);
        return $out;
    }

    /** Bring a copy back into this server's backups (opened with the passphrase when sealed). Returns its name here. */
    public function fetch(string $type, string $name): string
    {
        $sealed = str_ends_with($name, Archive::SEALED);
        $plain = $sealed ? substr($name, 0, -strlen(Archive::SEALED)) : $name;
        if (Archive::safeName($type, $plain) !== $plain) {
            throw new \RuntimeException("That isn't a backup's name.");
        }
        $dir = Archive::dir($type);
        @mkdir($dir, 0775, true);
        $dest = $dir . '/' . $plain;
        if (is_file($dest)) {
            throw new \RuntimeException("$plain is already on this server.");
        }
        $pass = (string) ($this->c['passphrase'] ?? '');
        if ($sealed && $pass === '') {
            throw new \RuntimeException('This copy is sealed: add its passphrase in the settings above first.');
        }
        $tmp = $dir . '/.' . $name . '.part';
        try {
            $this->get($type . '/' . $name, $tmp);
            if ($sealed) {
                $facts = Archive::open($tmp, $dest . '.part', $pass);
                rename($dest . '.part', $dest);
                if (($facts['key'] ?? '') !== (string) APP_KEY) {
                    Archive::keepKey($type, $plain, (string) ($facts['key'] ?? ''));
                }
            } else {
                rename($tmp, $dest);
            }
        } finally {
            @unlink($tmp);
            @unlink($dest . '.part');
        }
        return $plain;
    }

    public function delete(string $type, string $name): void
    {
        $this->kind() === 's3' ? $this->s3Delete($type . '/' . $name) : $this->sftpDelete($type . '/' . $name);
    }

    /** Try the settings for real: a small file is sent, listed, read back and deleted. Null when it all worked, or what failed. */
    public function test(): ?string
    {
        $problem = $this->problem();
        if ($problem !== null) {
            return $problem;
        }
        $name = 'venturi-check-' . bin2hex(random_bytes(4)) . '.txt';
        $body = 'Venturi checked it can keep backups here on ' . gmdate('c') . ".\n";
        $local = (string) tempnam(sys_get_temp_dir(), 'vtchk');
        file_put_contents($local, $body);
        $step = 'Sending a test file';
        try {
            $this->put($local, 'db/' . $name);
            $step = 'Listing the files there';
            $names = array_column($this->kind() === 's3' ? $this->s3List('db/') : $this->sftpList('db'), 'name');
            if (!in_array($name, $names, true)) {
                return 'The test file was sent but is not listed there.';
            }
            $step = 'Reading the test file back';
            $this->get('db/' . $name, $local);
            if ((string) file_get_contents($local) !== $body) {
                return 'The test file came back different.';
            }
            $step = 'Deleting the test file';
            $this->delete('db', $name);
            return null;
        } catch (\Throwable $e) {
            return $step . ' failed: ' . $e->getMessage();
        } finally {
            @unlink($local);
        }
    }

    /** Keep the newest keep() copies of a kind there and delete the rest. */
    private function prune(string $type): void
    {
        foreach (array_slice($this->list($type), $this->keep($type)) as $old) {
            $this->delete($type, $old['name']);
        }
    }

    private function put(string $file, string $key): void
    {
        $this->kind() === 's3' ? $this->s3Put($file, $key) : $this->sftpPut($file, $key);
    }

    private function get(string $key, string $to): void
    {
        $this->kind() === 's3' ? $this->s3Get($key, $to) : $this->sftpGet($key, $to);
    }

    // ---- S3-compatible storage ---------------------------------------------------------------------

    /** The endpoint without a trailing slash, or null when it isn't usable. Empty means Amazon S3 in the region. http:// only for this machine. */
    public function endpoint(): ?string
    {
        $ep = rtrim($this->c('s3_endpoint'), '/');
        if ($ep === '') {
            return 'https://s3.' . $this->c('s3_region', 'us-east-1') . '.amazonaws.com';
        }
        $u = parse_url($ep);
        if (!$u || empty($u['host']) || !in_array($u['scheme'] ?? '', ['https', 'http'], true)) {
            return null;
        }
        if ($u['scheme'] === 'http' && !in_array($u['host'], ['127.0.0.1', 'localhost', '[::1]'], true)) {
            return null;
        }
        return $ep;
    }

    private function s3Key(string $key): string
    {
        $folder = trim(str_replace('\\', '/', $this->c('s3_folder')), '/');
        return ($folder !== '' ? $folder . '/' : '') . $key;
    }

    /** AWS Signature Version 4 for one request: the signature, the signed header names, the canonical request and the scope. */
    public static function sign(string $method, string $uri, array $query, array $headers, string $payloadHash, string $region, string $secret, string $amzDate, string $service = 's3'): array
    {
        ksort($query, SORT_STRING);
        $q = [];
        foreach ($query as $k => $v) {
            $q[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
        }
        $h = [];
        foreach ($headers as $k => $v) {
            $h[strtolower(trim((string) $k))] = preg_replace('/\s+/', ' ', trim((string) $v));
        }
        ksort($h, SORT_STRING);
        $canonHeaders = '';
        foreach ($h as $k => $v) {
            $canonHeaders .= "$k:$v\n";
        }
        $signed = implode(';', array_keys($h));
        $canonical = "$method\n$uri\n" . implode('&', $q) . "\n$canonHeaders\n$signed\n$payloadHash";
        $date = substr($amzDate, 0, 8);
        $scope = "$date/$region/$service/aws4_request";
        $toSign = "AWS4-HMAC-SHA256\n$amzDate\n$scope\n" . hash('sha256', $canonical);
        $k = hash_hmac('sha256', $date, 'AWS4' . $secret, true);
        $k = hash_hmac('sha256', $region, $k, true);
        $k = hash_hmac('sha256', $service, $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);
        return ['signature' => hash_hmac('sha256', $toSign, $k), 'signed' => $signed, 'canonical' => $canonical, 'scope' => $scope];
    }

    /** One signed request. $body: a string, ['file' => path], or null; $saveTo writes the answer to a file. Returns ['status', 'headers', 'body']. */
    private function s3(string $method, string $key, array $query = [], array|string|null $body = null, ?string $saveTo = null, array $extra = []): array
    {
        $ep = (string) $this->endpoint();
        $u = parse_url($ep);
        $bucket = $this->c('s3_bucket');
        $region = $this->c('s3_region', 'us-east-1');
        // Amazon's own endpoints take the bucket in the host name; the others, and buckets with dots
        // in them (which don't match the certificate that way), take it in the path.
        $virtual = str_ends_with($u['host'], '.amazonaws.com') && !str_contains($bucket, '.');
        $host = ($virtual ? $bucket . '.' : '') . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
        $path = rtrim($u['path'] ?? '', '/') . ($virtual ? '' : '/' . rawurlencode($bucket));
        $encKey = implode('/', array_map('rawurlencode', explode('/', $key)));
        $uri = $path . ($key !== '' ? '/' . $encKey : ($virtual ? '/' : ''));
        if ($uri === '') {
            $uri = '/';
        }
        $hash = is_array($body) ? hash_file('sha256', $body['file']) : hash('sha256', (string) $body);
        $amzDate = gmdate('Ymd\THis\Z');
        $headers = ['host' => $host, 'x-amz-content-sha256' => $hash, 'x-amz-date' => $amzDate] + $extra;
        $sig = self::sign($method, $uri, $query, $headers, $hash, $region, (string) ($this->c['s3_secret'] ?? ''), $amzDate);
        $auth = 'AWS4-HMAC-SHA256 Credential=' . $this->c('s3_key') . '/' . $sig['scope'] . ', SignedHeaders=' . $sig['signed'] . ', Signature=' . $sig['signature'];
        $qs = [];
        ksort($query, SORT_STRING);
        foreach ($query as $k => $v) {
            $qs[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
        }
        $url = $u['scheme'] . '://' . $host . $uri . ($qs ? '?' . implode('&', $qs) : '');
        $send = ['Authorization: ' . $auth, 'Expect:'];
        foreach ($headers as $k => $v) {
            $send[] = $k . ': ' . $v;
        }
        $ch = curl_init($url);
        $respHeaders = [];
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $send,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => 120,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$respHeaders) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    $respHeaders[strtolower(trim($k))] = trim($v);
                }
                return strlen($line);
            },
        ];
        $in = null;
        $out = null;
        if (is_array($body)) {
            $in = fopen($body['file'], 'rb');
            $opts += [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $in, CURLOPT_INFILESIZE => filesize($body['file'])];
        } elseif (($body !== null && $body !== '') || $method === 'POST' || $method === 'PUT') {
            $opts[CURLOPT_POSTFIELDS] = (string) $body; // an empty POST still says Content-Length: 0, which some services insist on
        } elseif ($method === 'HEAD') {
            $opts[CURLOPT_NOBODY] = true;
        }
        if ($saveTo !== null) {
            $out = fopen($saveTo, 'wb');
            $opts[CURLOPT_FILE] = $out;
        } else {
            $opts[CURLOPT_RETURNTRANSFER] = true;
        }
        curl_setopt_array($ch, $opts);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($in) {
            fclose($in);
        }
        if ($out) {
            fclose($out);
        }
        if ($res === false) {
            throw new \RuntimeException("Couldn't reach $u[host]: $err");
        }
        $text = $saveTo !== null ? ($status >= 300 ? (string) @file_get_contents($saveTo) : '') : (string) $res;
        if ($status >= 300) {
            throw new \RuntimeException(self::s3Error($status, $text));
        }
        return ['status' => $status, 'headers' => $respHeaders, 'body' => $text];
    }

    private static function s3Error(int $status, string $xml): string
    {
        $code = self::xmlValue($xml, 'Code');
        $msg = self::xmlValue($xml, 'Message');
        $plain = [
            'InvalidAccessKeyId' => "The storage doesn't know that access key ID.",
            'SignatureDoesNotMatch' => "The secret access key isn't the one for that access key ID.",
            'NoSuchBucket' => "There's no bucket with that name there.",
            'AccessDenied' => "The key isn't allowed to do that in this bucket: it needs to read, write, list and delete.",
            'AuthorizationHeaderMalformed' => 'The region is wrong for this bucket' . ($msg ? " ($msg)" : '') . '.',
            'PermanentRedirect' => 'The bucket is in another region: change the storage address or the region.',
            'RequestTimeTooSkewed' => "This server's clock is off by too much: set its time.",
        ];
        return $plain[$code] ?? ("The storage answered $status" . ($code ? " $code" : '') . ($msg ? ": $msg" : '') . '.');
    }

    private static function xmlValue(string $xml, string $tag): ?string
    {
        return preg_match('#<' . $tag . '>(.*?)</' . $tag . '>#s', $xml, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8') : null;
    }

    private function s3Put(string $file, string $key): void
    {
        $key = $this->s3Key($key);
        if ((int) filesize($file) <= self::$multipartOver) {
            $this->s3('PUT', $key, [], ['file' => $file], null, ['content-type' => 'application/octet-stream']);
            return;
        }
        // A big file goes in parts, then S3 puts them together; parts left behind by a failure are thrown away.
        $r = $this->s3('POST', $key, ['uploads' => ''], null, null, ['content-type' => 'application/octet-stream']);
        $id = self::xmlValue($r['body'], 'UploadId');
        if (!$id) {
            throw new \RuntimeException("The storage didn't start the upload.");
        }
        $parts = [];
        $fh = fopen($file, 'rb');
        try {
            for ($n = 1; !feof($fh); $n++) {
                $chunk = (string) fread($fh, self::$partSize);
                if ($chunk === '' && $n > 1) {
                    break;
                }
                $pr = $this->s3('PUT', $key, ['partNumber' => (string) $n, 'uploadId' => $id], $chunk, null, ['content-type' => 'application/octet-stream']);
                $etag = $pr['headers']['etag'] ?? '';
                if ($etag === '') {
                    throw new \RuntimeException("The storage didn't confirm part $n.");
                }
                $parts[$n] = $etag;
            }
            $xml = '<CompleteMultipartUpload>';
            foreach ($parts as $num => $etag) {
                $xml .= '<Part><PartNumber>' . $num . '</PartNumber><ETag>' . htmlspecialchars($etag, ENT_XML1) . '</ETag></Part>';
            }
            $done = $this->s3('POST', $key, ['uploadId' => $id], $xml . '</CompleteMultipartUpload>', null, ['content-type' => 'application/xml']);
            if (str_contains($done['body'], '<Error>')) {
                throw new \RuntimeException(self::s3Error(200, $done['body']));
            }
        } catch (\Throwable $e) {
            try {
                $this->s3('DELETE', $key, ['uploadId' => $id]);
            } catch (\Throwable) {
            }
            throw $e;
        } finally {
            fclose($fh);
        }
    }

    private function s3Get(string $key, string $to): void
    {
        $this->s3('GET', $this->s3Key($key), [], null, $to);
    }

    private function s3Delete(string $key): void
    {
        $this->s3('DELETE', $this->s3Key($key));
    }

    private function s3List(string $prefix): array
    {
        $full = $this->s3Key($prefix);
        $out = [];
        $token = null;
        do {
            $q = ['list-type' => '2', 'prefix' => $full];
            if ($token !== null) {
                $q['continuation-token'] = $token;
            }
            $r = $this->s3('GET', '', $q);
            preg_match_all('#<Contents>(.*?)</Contents>#s', $r['body'], $m);
            foreach ($m[1] as $c) {
                $rest = substr((string) self::xmlValue($c, 'Key'), strlen($full));
                if ($rest === '' || str_contains($rest, '/')) {
                    continue;
                }
                $out[] = ['name' => $rest, 'size' => (int) self::xmlValue($c, 'Size'), 'time' => strtotime((string) self::xmlValue($c, 'LastModified')) ?: 0];
            }
            $token = self::xmlValue($r['body'], 'IsTruncated') === 'true' ? self::xmlValue($r['body'], 'NextContinuationToken') : null;
        } while ($token !== null && $token !== '');
        return $out;
    }

    // ---- SFTP (curl's own) -------------------------------------------------------------------------

    /** The folder: absolute when it starts with /, else in the user's home folder. */
    private function sftpDir(): string
    {
        $f = trim(str_replace('\\', '/', $this->c('sftp_folder', 'venturi-backups')));
        return str_starts_with($f, '/') ? rtrim($f, '/') : trim($f, '/');
    }

    /**
     * A path in a URL (home-relative paths start with /~/) and in an SFTP command, where a path without a
     * leading / is relative to the folder the server starts in (home). curl reads /~/ only in a command path
     * that isn't quoted, and these are quoted so a space can't split them.
     */
    private function sftpUrl(string $rel): string
    {
        $dir = $this->sftpDir();
        $path = ($dir !== '' ? $dir . '/' : '') . $rel;
        $host = $this->c('sftp_host');
        $port = (int) $this->c('sftp_port', '22') ?: 22;
        $enc = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
        return 'sftp://' . (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port . (str_starts_with($path, '/') ? '/' : '/~/') . $enc;
    }

    private function sftpCmdPath(string $rel): string
    {
        $dir = $this->sftpDir();
        return '"' . addcslashes(($dir !== '' ? $dir . '/' : '') . $rel, '"\\') . '"';
    }

    private function sftp(string $url, array $opts): string
    {
        $ch = curl_init($url);
        $keyFile = null;
        $base = [
            CURLOPT_USERNAME => $this->c('sftp_user'),
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => 120,
        ];
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $base[CURLOPT_PROTOCOLS_STR] = 'sftp';
        } else {
            $base[CURLOPT_PROTOCOLS] = CURLPROTO_SFTP;
        }
        $types = 0;
        $pem = $this->c('sftp_key');
        if ($pem !== '') {
            $keyFile = (string) tempnam(sys_get_temp_dir(), 'vtkey');
            @chmod($keyFile, 0600);
            file_put_contents($keyFile, str_replace("\r\n", "\n", $pem) . "\n");
            $base[CURLOPT_SSH_PRIVATE_KEYFILE] = $keyFile;
            $base[CURLOPT_SSH_PUBLIC_KEYFILE] = '';
            $types |= CURLSSH_AUTH_PUBLICKEY;
        }
        $pass = (string) ($this->c['sftp_password'] ?? '');
        if ($pass !== '') {
            $base[CURLOPT_PASSWORD] = $pass;
            $types |= CURLSSH_AUTH_PASSWORD | CURLSSH_AUTH_KEYBOARD;
        }
        $base[CURLOPT_SSH_AUTH_TYPES] = $types;
        $fp = $this->c('sftp_fingerprint');
        if ($fp !== '') {
            $base[CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256] = rtrim((string) preg_replace('/^SHA256:/i', '', $fp), '=');
        }
        curl_setopt_array($ch, $opts + $base);
        $res = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        if ($keyFile !== null) {
            @unlink($keyFile);
        }
        if ($res === false || $errno !== 0) {
            throw new \RuntimeException(self::sftpError($errno, $err));
        }
        return is_string($res) ? $res : '';
    }

    private static function sftpError(int $errno, string $err): string
    {
        return [
            6 => "The SFTP server's name doesn't resolve: check the server.",
            7 => "Couldn't connect to the SFTP server: check the server and the port.",
            28 => "The SFTP server didn't answer in time.",
            51 => "The server's host key doesn't match the fingerprint: it may not be your server.",
            60 => "The server's host key doesn't match the fingerprint: it may not be your server.",
            67 => "The SFTP server didn't accept the user name with that password or key.",
            78 => "That file or folder isn't there.",
            79 => 'The SFTP server refused it: ' . $err,
            9 => "The user can't write in that folder.",
        ][$errno] ?? ('SFTP: ' . $err);
    }

    private function sftpPut(string $file, string $rel): void
    {
        // Sent under a temporary name and renamed when complete, so a copy cut short is never listed.
        $tmpRel = dirname($rel) . '/.' . basename($rel) . '.part';
        $in = fopen($file, 'rb');
        try {
            $this->sftp($this->sftpUrl($tmpRel), [
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILE => $in,
                CURLOPT_INFILESIZE => filesize($file),
                CURLOPT_FTP_CREATE_MISSING_DIRS => CURLFTP_CREATE_DIR,
                CURLOPT_POSTQUOTE => ['rename ' . $this->sftpCmdPath($tmpRel) . ' ' . $this->sftpCmdPath($rel)],
                CURLOPT_RETURNTRANSFER => true,
            ]);
        } finally {
            fclose($in);
        }
    }

    private function sftpGet(string $rel, string $to): void
    {
        $out = fopen($to, 'wb');
        try {
            $this->sftp($this->sftpUrl($rel), [CURLOPT_FILE => $out]);
        } finally {
            fclose($out);
        }
    }

    private function sftpDelete(string $rel): void
    {
        $this->sftp($this->sftpUrl(dirname($rel) . '/'), [CURLOPT_NOBODY => true, CURLOPT_QUOTE => ['rm ' . $this->sftpCmdPath($rel)], CURLOPT_RETURNTRANSFER => true]);
    }

    /** The files in {folder}/{type}/ (none when the folder isn't there yet). */
    private function sftpList(string $type): array
    {
        try {
            $raw = $this->sftp($this->sftpUrl($type . '/'), [CURLOPT_RETURNTRANSFER => true]);
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), "isn't there")) {
                return [];
            }
            throw $e;
        }
        $out = [];
        foreach (preg_split('/\r?\n/', $raw) ?: [] as $line) {
            // -rw-r--r--    1 user  group   12345 Dec  3 10:00 name
            if (preg_match('/^-\S*\s+\d+\s+\S+\s+\S+\s+(\d+)\s+(\w{3}\s+\d+\s+[\d:]+)\s+(.+)$/', $line, $m)) {
                $out[] = ['name' => $m[3], 'size' => (int) $m[1], 'time' => strtotime($m[2]) ?: 0];
            }
        }
        return $out;
    }
}
