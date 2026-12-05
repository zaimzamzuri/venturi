<?php
// A stand-in for the AI services, for the AI answers checks in tests/run.php and the test box:
//   php -S 127.0.0.1:PORT tests/fake-ai.php   (FAKE_AI_DIR names its folder)
// /anthropic/v1/messages        Anthropic's Messages API: x-api-key "test-key" and anthropic-version
//                               2026-10-21 checked; system as blocks, turns that alternate starting and
//                               ending with the buyer; temperature, top_p and top_k refused (400), as
//                               that API version does
// /openai/v1/chat/completions   the Chat Completions format: "Authorization: Bearer test-key" (none for
//                               /local/...), a system message first
// /openai/v1/embeddings         number lists: each word adds to one of 64 places, so texts that share
//                               words point the same way
// What it answers, from the last question (in <question>) and what it was sent:
//   "discount"  a reply naming 50% off and RM10, which the shop never says
//   "boom"      HTTP 500, with a key-like string in the message (Venturi must not show it)
//   "busy"      HTTP 429
//   "refuse"    a refusal (Anthropic stop_reason "refusal"; OpenAI message.refusal)
//   otherwise   the passage sent that shares the most words with the question, as one sentence
//               starting "From the shop:", with {price} when the question asks about price;
//               NO_ANSWER when none shares a word
// GET /_last reads the last request (path, headers, body); POST /_control clears it. Never deploy tests/.

declare(strict_types=1);

$dir = (string) getenv('FAKE_AI_DIR');
if ($dir === '' || PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
@mkdir($dir, 0777, true);
$last = $dir . '/.last.json';
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$out = function (int $status, array $body) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
if ($path === '/_last') {
    $out(200, json_decode((string) @file_get_contents($last), true) ?: []);
}
if ($path === '/_control') {
    @unlink($last);
    $out(200, ['ok' => true]);
}
$raw = (string) file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];
$headers = [];
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
    }
}
file_put_contents($last, json_encode(['path' => $path, 'headers' => $headers, 'body' => $body], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

$words = fn(string $s) => array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)), fn($w) => mb_strlen($w) > 2));

// The list of models (GET .../v1/models), with some that don't answer chats, a dated copy and a -pro one.
if (str_ends_with($path, '/v1/models')) {
    if (str_starts_with($path, '/anthropic/')) {
        if (($headers['x-api-key'] ?? '') !== 'test-key' || ($headers['anthropic-version'] ?? '') !== '2026-10-21') {
            $out(401, ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
        }
        $out(200, ['data' => [['type' => 'model', 'id' => 'claude-sonnet-5-5', 'display_name' => 'Claude Sonnet 5.5'], ['type' => 'model', 'id' => 'claude-haiku-5-5', 'display_name' => 'Claude Haiku 5.5'],
            ['type' => 'model', 'id' => 'claude-3-5-haiku-20241022', 'display_name' => 'Claude Haiku 3.5']], 'has_more' => false]);
    }
    if (!str_starts_with($path, '/local/') && ($headers['authorization'] ?? '') !== 'Bearer test-key') {
        $out(401, ['error' => ['message' => 'Incorrect API key provided: sk-abc12***wxyz']]);
    }
    $ids = ['gpt-5.4-mini', 'gpt-5.4-mini-2026-03-17', 'gpt-5.4-pro', 'gpt-6-luna', 'text-embedding-3-small', 'gpt-4o-mini-tts', 'whisper-1', 'gpt-image-1', 'omni-moderation-latest', 'gpt-live-1', 'models/gemini-3.1-flash-lite'];
    $out(200, ['object' => 'list', 'data' => array_map(fn($id) => ['id' => $id, 'object' => 'model', 'owned_by' => 'test'], $ids)]);
}

if (str_ends_with($path, '/embeddings')) {
    if (($headers['authorization'] ?? '') !== 'Bearer test-key') {
        $out(401, ['error' => ['message' => 'Invalid key']]);
    }
    $data = [];
    foreach ((array) ($body['input'] ?? []) as $i => $text) {
        $v = array_fill(0, 64, 0.0);
        foreach ($words((string) $text) as $w) {
            $v[crc32(rtrim($w, 's')) % 64] += 1.0;
        }
        $data[] = ['object' => 'embedding', 'index' => $i, 'embedding' => $v];
    }
    $out(200, ['object' => 'list', 'data' => $data, 'model' => $body['model'] ?? '']);
}

$anthropic = str_starts_with($path, '/anthropic/');
if ($anthropic) {
    if (!str_ends_with($path, '/v1/messages')) {
        $out(404, ['type' => 'error', 'error' => ['type' => 'not_found_error', 'message' => 'Not found']]);
    }
    if (($headers['x-api-key'] ?? '') !== 'test-key') {
        $out(401, ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
    }
    if (($headers['anthropic-version'] ?? '') !== '2026-10-21') {
        $out(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'anthropic-version must be 2026-10-21 here']]);
    }
    foreach (['temperature', 'top_p', 'top_k'] as $k) {
        if (array_key_exists($k, $body)) {
            $out(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => "$k: sampling parameters are not accepted on this API version"]]);
        }
    }
    $msgs = (array) ($body['messages'] ?? []);
    $ok = $msgs && is_array($body['system'] ?? null) && (int) ($body['max_tokens'] ?? 0) > 0 && ($msgs[0]['role'] ?? '') === 'user' && (end($msgs)['role'] ?? '') === 'user';
    foreach ($msgs as $i => $m) {
        $ok = $ok && ($i === 0 || $m['role'] !== $msgs[$i - 1]['role']);
    }
    if (!$ok) {
        $out(400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'messages: roles must alternate, starting and ending with user; system must be blocks; max_tokens is required']]);
    }
    $system = implode("\n", array_map(fn($b) => (string) ($b['text'] ?? ''), $body['system']));
    $user = (string) end($msgs)['content'];
} else {
    $local = str_starts_with($path, '/local/');
    if (!str_ends_with($path, '/chat/completions')) {
        $out(404, ['error' => ['message' => 'Not found']]);
    }
    if (!$local && ($headers['authorization'] ?? '') !== 'Bearer test-key') {
        $out(401, ['error' => ['message' => 'Incorrect API key provided: sk-abc12***wxyz', 'type' => 'invalid_request_error']]);
    }
    $msgs = (array) ($body['messages'] ?? []);
    if (($msgs[0]['role'] ?? '') !== 'system' || (end($msgs)['role'] ?? '') !== 'user') {
        $out(400, ['error' => ['message' => 'messages: a system message first and the user last, please']]);
    }
    $system = (string) $msgs[0]['content'];
    $user = (string) end($msgs)['content'];
}

preg_match('#<question>(.*)</question>#s', $user, $m);
$q = mb_strtolower((string) ($m[1] ?? $user));
$send = function (string $text, string $stop = 'end_turn', bool $refusal = false) use ($anthropic, $body, $out, $system, $user) {
    $in = intdiv(mb_strlen($system . $user), 4);
    if ($anthropic) {
        $out(200, ['id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => $body['model'] ?? '', 'stop_reason' => $refusal ? 'refusal' : $stop,
            'content' => $refusal ? [] : [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => $text]],
            'usage' => ['input_tokens' => 40, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => max(0, $in - 40), 'output_tokens' => 30]]);
    }
    $out(200, ['id' => 'chatcmpl-test', 'object' => 'chat.completion', 'model' => $body['model'] ?? '',
        'choices' => [['index' => 0, 'finish_reason' => $stop === 'end_turn' ? 'stop' : $stop, 'message' => ['role' => 'assistant', 'content' => $refusal ? null : $text, 'refusal' => $refusal ? 'I can\'t help with that.' : null]]],
        'usage' => ['prompt_tokens' => $in, 'completion_tokens' => 30, 'prompt_tokens_details' => ['cached_tokens' => 0]]]);
};
if (str_contains($q, 'boom')) {
    $out(500, $anthropic ? ['type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'Internal error for key sk-live-abcdefgh12345678']] : ['error' => ['message' => 'Internal error for key sk-live-abcdefgh12345678']]);
}
if (str_contains($q, 'busy')) {
    $out(429, $anthropic ? ['type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'Rate limited']] : ['error' => ['message' => 'Rate limited']]);
}
if (str_contains($q, 'refuse')) {
    $send('', 'end_turn', true);
}
if (str_contains($q, 'discount')) {
    $send('Good news: you get **50% off** today, so it is only RM10.00!');
}
// The passage sharing the most words with the question.
preg_match_all('#<passage source="[^"]*" title="([^"]*)">\s*(.*?)\s*</passage>#s', $system . "\n" . $user, $ps, PREG_SET_ORDER);
$qw = $words($q);
$best = null;
$bestN = 0;
foreach ($ps as $p) {
    $pw = $words($p[1] . ' ' . $p[2]);
    $n = count(array_intersect($qw, $pw));
    if ($n > $bestN) {
        [$best, $bestN] = [$p, $n];
    }
}
if (!$best) {
    $send('NO_ANSWER');
}
$first = trim((string) preg_split('/(?<=[.!?])\s/u', trim($best[2]))[0]);
$send('From the shop: ' . $first . (preg_match('/price|how much|harga|cost/u', $q) ? ' It is **{price}**.' : ''));
