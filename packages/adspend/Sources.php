<?php
// Daily spend straight from the ad platforms, so the report fills itself: Meta's Marketing API
// (insights by campaign and day, version v27.0) and TikTok's API for Business (the basic report by
// campaign and day, version v1.3). Each asks for at most 30 days at a time, follows every page,
// and returns the same rows a CSV import gives.

declare(strict_types=1);

namespace Pkg\Adspend;

use Venturi\Http;

/** The platform didn't answer, or asked to slow down: try again later. */
final class Busy extends \RuntimeException
{
}

/** The platform said no: the owner has something to fix (a token, a permission). */
final class Refused extends \RuntimeException
{
}

abstract class Source
{
    /** Tests send the platforms' addresses to a stand-in: [real base => stand-in base]. */
    public static array $hosts = [];

    abstract public function name(): string;

    /** Spend rows for the platform's days $from..$to: [day, campaign_id, campaign, spend (float), currency, impressions, clicks, account]. */
    abstract public function spend(string $from, string $to): array;

    protected static function at(string $url): string
    {
        foreach (self::$hosts as $from => $to) {
            if (str_starts_with($url, $from)) {
                return $to . substr($url, strlen($from));
            }
        }
        return $url;
    }

    /** Call the platform: no answer, 429 and 5xx become Busy. */
    protected function call(string $method, string $url, array $headers = [], array|string|null $body = null): array
    {
        try {
            $r = Http::request($method, self::at($url), $headers, $body, 60);
        } catch (\Throwable $e) {
            throw new Busy($this->name() . ' didn\'t answer: ' . $e->getMessage());
        }
        if ($r['status'] === 429 || $r['status'] >= 500) {
            throw new Busy($this->name() . ' is busy right now (' . $r['status'] . ').');
        }
        return $r;
    }

    /** $from..$to cut into windows of at most $days days: [[from, to], ...]. */
    public static function windows(string $from, string $to, int $days = 30): array
    {
        $out = [];
        $a = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);
        while ($a <= $end) {
            $b = $a->modify('+' . ($days - 1) . ' days');
            $b = $b > $end ? $end : $b;
            $out[] = [$a->format('Y-m-d'), $b->format('Y-m-d')];
            $a = $b->modify('+1 day');
        }
        return $out;
    }
}

final class Meta extends Source
{
    public const API = 'https://graph.facebook.com';
    public const VERSION = 'v27.0';

    private string $account;

    public function __construct(string $account, private string $token)
    {
        $this->account = (string) preg_replace('/\D+/', '', $account);
    }

    public function name(): string
    {
        return 'Meta';
    }

    /** The ad account: ['name', 'currency', 'timezone', 'active']. */
    public function account(): array
    {
        $j = $this->fetch(self::API . '/' . self::VERSION . '/act_' . $this->account . '?' . http_build_query(['fields' => 'name,currency,timezone_name,account_status']));
        return ['name' => (string) ($j['name'] ?? ''), 'currency' => strtoupper((string) ($j['currency'] ?? '')), 'timezone' => (string) ($j['timezone_name'] ?? ''),
            'active' => (int) ($j['account_status'] ?? 1) === 1];
    }

    public function spend(string $from, string $to): array
    {
        $out = [];
        foreach (self::windows($from, $to) as [$a, $b]) {
            $url = self::API . '/' . self::VERSION . '/act_' . $this->account . '/insights?' . http_build_query([
                'level' => 'campaign', 'fields' => 'campaign_id,campaign_name,spend,account_currency,impressions,clicks,date_start,date_stop',
                'time_increment' => 1, 'time_range' => json_encode(['since' => $a, 'until' => $b]), 'limit' => 500]);
            // follow paging.next until it's gone (a short page isn't the last one; an empty one can have a next)
            for ($pages = 0; $url !== '' && $pages < 500; $pages++) {
                $j = $this->fetch($url);
                foreach ((array) ($j['data'] ?? []) as $r) {
                    if (!is_array($r) || ($r['date_start'] ?? '') === '') {
                        continue;
                    }
                    $out[] = ['day' => substr((string) $r['date_start'], 0, 10), 'campaign_id' => (string) ($r['campaign_id'] ?? ''), 'campaign' => (string) ($r['campaign_name'] ?? ''),
                        'spend' => (float) ($r['spend'] ?? 0), 'currency' => strtoupper((string) ($r['account_currency'] ?? '')), 'impressions' => (int) ($r['impressions'] ?? 0),
                        'clicks' => (int) ($r['clicks'] ?? 0), 'account' => $this->account];
                }
                $url = (string) ($j['paging']['next'] ?? '');
            }
        }
        return $out;
    }

    private function fetch(string $url): array
    {
        if (!str_contains($url, 'access_token=')) {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'access_token=' . rawurlencode($this->token);
        }
        $r = $this->call('GET', $url);
        $e = $r['json']['error'] ?? null;
        if ($r['status'] < 400 && !$e && is_array($r['json'])) {
            return $r['json'];
        }
        $code = (int) ($e['code'] ?? 0);
        $said = trim((string) ($e['error_user_msg'] ?? $e['message'] ?? ('HTTP ' . $r['status'])));
        if (in_array($code, [1, 2, 4, 17, 32, 341, 613, 80000, 80004], true)) {
            throw new Busy('Meta asked to slow down: ' . $said);
        }
        if (in_array($code, [102, 190], true)) {
            throw new Refused('Meta refused the access token: it expired or was changed. Make a new one and paste it in the settings. Meta said: ' . $said);
        }
        if ($code === 100 && (int) ($e['error_subcode'] ?? 0) === 33 || $code === 803) {
            throw new Refused('Meta can\'t find the ad account ' . $this->account . ', or the token can\'t see it. Meta said: ' . $said);
        }
        if ($code >= 200 && $code <= 299) {
            throw new Refused('The token can\'t read this ad account\'s numbers. Give it the ads_read permission and the ad account. Meta said: ' . $said);
        }
        if ($code === 2635) {
            throw new Refused('Meta stopped answering this version of its API. Update Venturi. Meta said: ' . $said);
        }
        throw new Refused('Meta said: ' . $said);
    }
}

final class TikTok extends Source
{
    public const API = 'https://business-api.tiktok.com/open_api/v1.3';

    public function __construct(private string $token, private string $advertiser)
    {
    }

    public function name(): string
    {
        return 'TikTok';
    }

    /** Trade the code from TikTok's sign-in for a long-term token: ['token', 'advertisers' => [ids]]. */
    public static function exchange(string $appId, string $secret, string $code): array
    {
        $t = new self('', '');
        $d = $t->check($t->call('POST', self::API . '/oauth2/access_token/', [], ['app_id' => $appId, 'secret' => $secret, 'auth_code' => $code]));
        $token = (string) ($d['access_token'] ?? '');
        if ($token === '') {
            throw new Refused('TikTok didn\'t send a token. Connect again.');
        }
        return ['token' => $token, 'advertisers' => array_values(array_map('strval', (array) ($d['advertiser_ids'] ?? [])))];
    }

    public function spend(string $from, string $to): array
    {
        $out = [];
        foreach (self::windows($from, $to) as [$a, $b]) {
            for ($page = 1, $pages = 1; $page <= $pages && $page <= 200; $page++) {
                $url = self::API . '/report/integrated/get/?' . http_build_query([
                    'advertiser_id' => $this->advertiser, 'service_type' => 'AUCTION', 'report_type' => 'BASIC', 'data_level' => 'AUCTION_CAMPAIGN',
                    'dimensions' => json_encode(['campaign_id', 'stat_time_day']), 'metrics' => json_encode(['campaign_name', 'spend', 'impressions', 'clicks', 'currency']),
                    'start_date' => $a, 'end_date' => $b, 'page' => $page, 'page_size' => 1000]);
                $d = $this->check($this->call('GET', $url, ['Access-Token: ' . $this->token]));
                foreach ((array) ($d['list'] ?? []) as $r) {
                    $dim = (array) ($r['dimensions'] ?? []);
                    $m = (array) ($r['metrics'] ?? []);
                    if (($dim['stat_time_day'] ?? '') === '') {
                        continue;
                    }
                    $out[] = ['day' => substr((string) $dim['stat_time_day'], 0, 10), 'campaign_id' => (string) ($dim['campaign_id'] ?? ''), 'campaign' => (string) ($m['campaign_name'] ?? ''),
                        'spend' => (float) ($m['spend'] ?? 0), 'currency' => strtoupper((string) ($m['currency'] ?? '')), 'impressions' => (int) ($m['impressions'] ?? 0),
                        'clicks' => (int) ($m['clicks'] ?? 0), 'account' => $this->advertiser];
                }
                $pages = max(1, (int) ($d['page_info']['total_page'] ?? 1));
            }
        }
        return $out;
    }

    /** TikTok's answer: its "code" counts, not the HTTP status (0 is done, 20001 partly done). */
    private function check(array $r): array
    {
        $j = $r['json'];
        if (!is_array($j) || !isset($j['code'])) {
            throw new Busy('TikTok sent an answer Venturi can\'t read (HTTP ' . $r['status'] . ').');
        }
        $code = (int) $j['code'];
        if ($code === 0 || $code === 20001) {
            return (array) ($j['data'] ?? []);
        }
        $said = trim((string) ($j['message'] ?? '')) . ' (' . $code . ')';
        if (in_array($code, [40016, 40100, 40133], true) || $code >= 50000) {
            throw new Busy('TikTok asked to slow down: ' . $said);
        }
        if (in_array($code, [40102, 40104, 40105, 40106], true)) {
            throw new Refused('TikTok refused the connection: connect TikTok again. TikTok said: ' . $said);
        }
        if (in_array($code, [40101, 40110, 40131], true)) {
            throw new Refused('TikTok refused the sign-in: check the app ID and secret, then connect again. TikTok said: ' . $said);
        }
        if ($code === 40001) {
            throw new Refused('The connection can\'t read this advertiser\'s reports. Give the app the Reporting permission, then connect again. TikTok said: ' . $said);
        }
        throw new Refused('TikTok said: ' . $said);
    }
}
