<?php
// AI answers: the chat answers what the owner's own answers don't cover, with the owner's own AI
// key, from what the shop's live pages, chat answers and notes say. The work is in app/Ai.php;
// this is the settings form, the panel in Studio (a box to try a question, today's use) and the
// daily clean-up. The chat block has the switch for each page ("AI answers").

declare(strict_types=1);

namespace Pkg\Ai;

use Venturi\Ai;
use Venturi\Db;
use Venturi\Packages;
use Venturi\Publisher;

final class Module extends \Venturi\Module
{
    public function fields(): array
    {
        $providers = array_map(fn($p) => $p['name'], Ai::PROVIDERS);
        $embedders = ['' => 'Off: find passages by their words'] + array_map(fn($p) => $p['name'], Ai::EMBEDDERS);
        return [
            ['key' => 'provider', 'label' => 'AI service', 'type' => 'select', 'options' => $providers, 'default' => 'anthropic', 'required' => true,
                'help' => 'Where answers are written, on your own account: you pay the service for what it writes, Venturi takes nothing. A model on your server (Ollama, LM Studio) keeps every question on it.'],
            ['key' => 'api_key', 'label' => 'API key', 'type' => 'secret',
                'help' => 'From your AI service\'s dashboard (API keys). It stays on this server, sealed, and never reaches a page. Not needed for Ollama or LM Studio.'],
            ['key' => 'model', 'label' => 'Model', 'type' => 'select', 'options' => self::modelOptions($this->picker()), 'default' => '',
                'help' => 'The models your key can use, from the service\'s own list. Changed the service or the key? Save, and the list follows. Suggested (each service\'s small, low-cost model, December 2026): Claude claude-haiku-5-5, OpenAI gpt-6-luna, Gemini gemini-3.1-flash-lite, DeepSeek deepseek-flash; OpenRouter, Groq, Mistral, Ollama and LM Studio have none, so pick one.'],
            ['key' => 'model_custom', 'label' => 'Model name', 'type' => 'text', 'when' => 'model=_other', 'placeholder' => 'As the service names it, like gpt-5.4-mini',
                'help' => 'For a model the list doesn\'t show, such as a fine-tuned one.'],
            ['key' => 'base_url', 'label' => 'Address (only to change it)', 'type' => 'text', 'placeholder' => 'Leave empty for the service\'s own',
                'help' => 'For another OpenAI-compatible service (its address usually ends in /v1), or Ollama or LM Studio on another port. https://, or http:// on this server (localhost).'],
            ['key' => 'effort', 'label' => 'Thinking before answering', 'type' => 'select', 'default' => 'auto',
                'options' => ['auto' => 'Suggested: as little as the service allows', 'none' => 'The model\'s own default', 'low' => 'Low', 'medium' => 'Medium', 'high' => 'High'],
                'help' => 'Thinking is paid for and makes buyers wait; a sales chat rarely needs it. Suggested sends "low" to Claude, OpenAI and Gemini, and nothing to the others.'],
            ['key' => 'length', 'label' => 'Answer length', 'type' => 'select', 'default' => 'short',
                'options' => ['short' => 'Short: up to 3 sentences', 'medium' => 'Medium: up to 5', 'long' => 'Long: up to 8']],
            ['key' => 'notes', 'label' => 'What else the AI may use', 'type' => 'textarea',
                'placeholder' => "Delivery\nWe ship across Malaysia in 2 to 4 working days.\n\nReturns\nUnused items can be returned within 14 days.",
                'help' => 'Besides your live pages and your chat\'s answers: delivery areas and times, returns, sizes, care, opening hours. A topic per paragraph, a blank line between; a short first line is its title. Prices belong in your products, not here.'],
            ['key' => 'tone', 'label' => 'How it should talk', 'type' => 'textarea', 'placeholder' => 'Warm and short. Call buyers "kak". Use emoji sparingly.',
                'help' => 'Your instructions on tone and wording. They can\'t change the safety rules: it still never invents a price, a discount or a promise.'],
            ['key' => 'note', 'label' => 'Line under the chat', 'type' => 'text', 'placeholder' => 'Some answers are written by AI and may be wrong.',
                'help' => 'Say it in your words, but say it: the law in the EU and in some US states asks that buyers know they are talking to AI. Each AI answer is also marked.'],
            ['key' => 'whole', 'label' => 'Send everything when it\'s this short', 'type' => 'select', 'default' => '8000',
                'options' => ['0' => 'Never: always pick the passages that fit', '4000' => 'About 4,000 tokens (about 10 pages)', '8000' => 'About 8,000 tokens (about 20 pages)',
                    '16000' => 'About 16,000 tokens (about 40 pages)', '32000' => 'About 32,000 tokens (about 80 pages)'],
                'help' => 'A shop\'s pages and notes are usually short: sent whole, nothing is missed, and services that cache the start of a request (Claude, OpenAI) charge a tenth for it on later questions. Longer than this, only the passages that fit each question go.'],
            ['key' => 'embed', 'label' => 'Also find passages by meaning (embeddings)', 'type' => 'select', 'default' => '', 'options' => $embedders,
                'help' => 'Finds "can I give it as a present?" in a passage about gift wrapping, in any language. Only used when not everything is sent. Claude has no embeddings: pick another service and add its key.'],
            ['key' => 'embed_key', 'label' => 'Embeddings key', 'type' => 'secret', 'when' => 'embed', 'help' => 'Leave empty to use the key above when it\'s the same service.'],
            ['key' => 'embed_model', 'label' => 'Embeddings model', 'type' => 'text', 'when' => 'embed', 'placeholder' => 'Leave empty for the suggested one',
                'help' => 'Suggested: OpenAI text-embedding-3-small, Voyage voyage-4-lite, Gemini gemini-embedding-2, Ollama bge-m3 (many languages).'],
            ['key' => 'embed_base', 'label' => 'Embeddings address', 'type' => 'text', 'when' => 'embed=custom', 'placeholder' => 'https://…/v1'],
            ['key' => 'daily', 'label' => 'AI answers a day, at most', 'type' => 'text', 'default' => '300',
                'help' => 'For this store, all pages together (the day ends at midnight UTC). Past it, buyers are offered WhatsApp or email, the chat\'s own answers keep working, and you get one email that day.'],
            ['key' => 'visitor', 'label' => 'AI answers a day for each visitor, at most', 'type' => 'text', 'default' => '20',
                'help' => 'Stops one person, or a script, from using up your key. Counted by internet address, with a phone line\'s whole IPv6 block as one.'],
            ['key' => 'parallel', 'label' => 'Answers written at the same time, at most', 'type' => 'select', 'default' => '4', 'options' => ['2' => '2', '4' => '4', '8' => '8', '16' => '16'],
                'help' => 'Each keeps a PHP worker busy for a few seconds. Keep it well under your server\'s workers, so an order form never waits.'],
            ['key' => 'price_in', 'label' => 'Price per million input tokens (US$)', 'type' => 'text', 'placeholder' => '0.10',
                'help' => 'From your service\'s pricing page, for the spend estimate in the panel below and the daily limit. Leave the prices empty if you don\'t need them.'],
            ['key' => 'price_cached', 'label' => 'Price per million cached input tokens (US$)', 'type' => 'text', 'placeholder' => '0.01', 'help' => 'Empty: counted at the input price.'],
            ['key' => 'price_out', 'label' => 'Price per million output tokens (US$)', 'type' => 'text', 'placeholder' => '0.50'],
            ['key' => 'budget', 'label' => 'Daily spend limit (US$)', 'type' => 'text', 'placeholder' => '2.00',
                'help' => 'Needs the input and output prices. When today\'s estimate reaches it, buyers are offered WhatsApp or email until midnight UTC, and you get one email that day. Your service\'s own bill is the real number: set a budget in your account there too, if it offers one.'],
        ];
    }

    /** Every setting for a store, defaults and the chosen service's address and model filled in, and 'ready' (null, or what is missing). */
    public function conf(array|int|null $store = null): array
    {
        $g = fn(string $k) => trim($this->setting($k, '', $store));
        $prov = isset(Ai::PROVIDERS[$g('provider')]) ? $g('provider') : 'anthropic';
        $pre = Ai::PROVIDERS[$prov];
        $base = $g('base_url') ?: $pre['base'];
        $model = $g('model') === '_other' ? $g('model_custom') : ($g('model') ?: $pre['model']);
        $key = $g('api_key');
        $int = fn(string $k, int $min, int $max) => max($min, min($max, (int) preg_replace('/\D/', '', $g($k))));
        $price = function (string $k) use ($g): ?float {
            $v = str_replace(',', '.', $g($k));
            return $v !== '' && is_numeric($v) && (float) $v >= 0 ? (float) $v : null;
        };
        $embed = null;
        $embedProblem = null;
        $ep = $g('embed');
        if (isset(Ai::EMBEDDERS[$ep])) {
            $ebase = $ep === 'custom' ? $g('embed_base') : Ai::EMBEDDERS[$ep]['base'];
            $same = $ep === $prov || ($ep === 'custom' && $prov === 'custom');
            $ekey = $g('embed_key') ?: ($same ? $key : '');
            $emodel = $g('embed_model') ?: Ai::EMBEDDERS[$ep]['model'];
            if ($ebase === '' || $emodel === '') {
                $embedProblem = 'Search by meaning needs the embeddings address and model.';
            } elseif ($ekey === '' && !in_array($ep, ['ollama', 'custom'], true)) {
                $embedProblem = 'Search by meaning needs a key for ' . Ai::EMBEDDERS[$ep]['name'] . '.';
            } elseif (!self::addressOk($ebase)) {
                $embedProblem = 'The embeddings address must start with https:// (or http:// on this server).';
            } else {
                $embed = ['name' => Ai::EMBEDDERS[$ep]['name'], 'base' => $ebase, 'key' => $ekey, 'model' => $emodel, 'host' => (string) parse_url($ebase, PHP_URL_HOST)];
            }
        }
        $ready = match (true) {
            $pre['key'] && $key === '' => 'Add your API key.',
            $base === '' => 'Add the service\'s address.',
            !self::addressOk($base) => 'The address must start with https:// (or http:// on this server, localhost).',
            $model === '' => 'Name the model to use.',
            default => null,
        };
        $daily = $g('daily');
        $visitor = $g('visitor');
        return [
            'provider' => $prov, 'format' => $pre['format'], 'base' => $base, 'key' => $key, 'model' => $model,
            'effort' => in_array($g('effort'), ['auto', 'none', 'low', 'medium', 'high'], true) ? $g('effort') : 'auto',
            'length' => isset(Ai::LENGTHS[$g('length')]) ? $g('length') : 'short',
            'notes' => mb_substr($this->setting('notes', '', $store), 0, 60000), 'tone' => $g('tone'), 'note' => $g('note'),
            'whole' => in_array($g('whole'), ['0', '4000', '8000', '16000', '32000'], true) ? $g('whole') : '8000',
            'embed' => $embed, 'embed_problem' => $embedProblem,
            'daily' => $daily === '' ? 300 : $int('daily', 0, 100000), 'visitor' => $visitor === '' ? 20 : $int('visitor', 0, 1000),
            'parallel' => in_array($g('parallel'), ['2', '4', '8', '16'], true) ? (int) $g('parallel') : 4,
            'price_in' => $price('price_in'), 'price_cached' => $price('price_cached'), 'price_out' => $price('price_out'), 'budget' => $price('budget'),
            'ready' => $ready,
        ];
    }

    /** What the model picker needs, read straight from the saved settings (fields() can't use setting(): it reads fields() for defaults). */
    private function picker(): array
    {
        $sid = PHP_SAPI === 'cli' ? 0 : (int) (current_store()['id'] ?? 0);
        $s = (array) (Packages::settings('ai')['_stores'][$sid] ?? []);
        $prov = isset(Ai::PROVIDERS[$s['provider'] ?? '']) ? (string) $s['provider'] : 'anthropic';
        $pre = Ai::PROVIDERS[$prov];
        $c = ['provider' => $prov, 'format' => $pre['format'], 'base' => trim((string) ($s['base_url'] ?? '')) ?: $pre['base'], 'key' => trim((string) ($s['api_key'] ?? ''))];
        return ['provider' => $prov, 'current' => trim((string) ($s['model'] ?? '')), 'models' => $sid ? Ai::models($c, $sid, 'cache')['models'] : []];
    }

    /**
     * The model picker's choices: the suggested one, the models the key can use (shown only while
     * that service is picked), the saved one when the list lacks it, and "another" to type a name.
     */
    public static function modelOptions(array $p): array
    {
        $when = 'provider=' . $p['provider'];
        $opts = ['' => 'Suggested (listed below)'];
        foreach ((array) ($p['models'] ?? []) as $id => $label) {
            $opts[(string) $id] = ['label' => (string) $label, 'when' => $when];
        }
        $cur = (string) ($p['current'] ?? '');
        if ($cur !== '' && $cur !== '_other' && !isset($opts[$cur])) {
            $opts[$cur] = ['label' => $cur, 'when' => $when];
        }
        $opts['_other'] = 'Another model: type its name';
        return $opts;
    }

    private static function addressOk(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return str_starts_with($url, 'https://') || (str_starts_with($url, 'http://') && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true));
    }

    public function ready(): ?string
    {
        return $this->conf()['ready'];
    }

    public function boot(): void
    {
        $this->post('/studio/modules/ai/test', fn() => $this->test(), ['auth', 'role:admin']);
        $this->post('/studio/modules/ai/prepare', fn() => $this->prepare(), ['auth', 'role:admin']);
        $this->post('/studio/modules/ai/models', fn() => $this->refreshModels(), ['auth', 'role:admin']);
        // Answers kept a day, number lists unused for 60 days, a year of daily counts.
        $this->on('daily', function () {
            Db::run('DELETE FROM ai_cache WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
            Db::run('DELETE FROM ai_vectors WHERE used_at < ?', [gmdate('Y-m-d', time() - 60 * 86400)]);
            Db::run('DELETE FROM ai_usage WHERE day < ?', [gmdate('Y-m-d', time() - 400 * 86400)]);
        });
    }

    /** The store's live pages with a Chat block: [step row + vid (the version), ai (on or off)]. */
    public static function chatPages(int $storeId): array
    {
        $out = [];
        $rows = Db::all("SELECT s.*, f.name AS flow_name, f.status AS flow_status, v.id AS vid, v.published_doc FROM steps s JOIN flows f ON f.id = s.flow_id JOIN variants v ON v.step_id = s.id
            WHERE f.store_id = ? AND s.deleted_at IS NULL AND f.deleted_at IS NULL AND v.published_doc LIKE '%\"t\":\"chat\"%' ORDER BY f.id, s.position, v.active DESC, v.id", [$storeId]);
        foreach ($rows as $r) {
            if (isset($out[(int) $r['id']])) {
                continue;
            }
            $chat = Ai::chatBlock(json_col($r['published_doc'])) ?? [];
            $r['ai'] = ($chat['ai'] ?? 'on') !== 'off';
            unset($r['published_doc']);
            $out[(int) $r['id']] = $r;
        }
        return array_values($out);
    }

    private function test(): void
    {
        $store = current_store();
        $c = $this->conf($store);
        $back = studio_url('modules/ai');
        if ($c['ready'] !== null) {
            flash('error', $c['ready']);
            redirect($back);
        }
        $q = trim((string) input('q'));
        $step = Db::one("SELECT s.* FROM steps s JOIN flows f ON f.id = s.flow_id WHERE s.id = ? AND f.store_id = ? AND s.deleted_at IS NULL", [(int) input('step'), $store['id']]);
        $variant = $step ? Db::one('SELECT * FROM variants WHERE step_id = ? AND published_doc IS NOT NULL ORDER BY active DESC, id LIMIT 1', [$step['id']]) : null;
        if ($q === '' || !$variant) {
            flash('error', $q === '' ? 'Type a question to try.' : 'Pick a published page with a Chat block.');
            redirect($back);
        }
        $r = Ai::answer($c, $step, $variant, Publisher::loadStore((int) $store['id']) ?? $store, $q, [], true);
        $_SESSION['ai_test'] = ['q' => mb_substr($q, 0, 500), 'step' => (int) $step['id'], 'page' => $step['name'], 'r' => $r];
        redirect($back . '#try');
    }

    /** Ask the service for its list of models again (a new model came out, or the account changed). */
    private function refreshModels(): void
    {
        $store = current_store();
        $c = $this->conf($store);
        $r = Ai::models($c, (int) $store['id'], 'fresh');
        if ($r['at'] === 0) {
            flash('error', 'Add your API key and save first.');
        } else {
            flash($r['error'] === '' ? 'ok' : 'error', $r['error'] === '' ? count($r['models']) . ' models your key can use: pick one under Model.' : 'The list could not be read: ' . $r['error']);
        }
        redirect(studio_url('modules/ai'));
    }

    /** Make the number lists for every passage of every chat page now, so the first buyers don't wait for them. */
    private function prepare(): void
    {
        $store = Publisher::loadStore((int) current_store()['id']);
        $c = $this->conf($store);
        $back = studio_url('modules/ai');
        if ($c['ready'] !== null || $c['embed'] === null) {
            flash('error', $c['ready'] ?? $c['embed_problem'] ?? 'Turn on search by meaning first.');
            redirect($back);
        }
        @set_time_limit(300);
        $made = 0;
        try {
            foreach (self::chatPages((int) $store['id']) as $s) {
                $variant = Db::one('SELECT * FROM variants WHERE id = ?', [$s['vid']]);
                $ctx = Publisher::context($s, $variant, false, null, $store);
                $chunks = Ai::corpus($s, $variant, $store, $ctx, Ai::chatBlock(json_col($variant['published_doc'])) ?? [], $c['notes']);
                $made += count(Ai::vectors($c['embed'], (int) $store['id'], array_map(fn($ch) => $ch['title'] . "\n" . $ch['text'], $chunks), 2000));
            }
        } catch (\Throwable $e) {
            flash('error', 'The embeddings service said: ' . mb_substr($e->getMessage(), 0, 300));
            redirect($back);
        }
        flash('ok', $made === 0 ? 'No passages yet: publish a page with a Chat block.' : 'Ready: ' . $made . ' passages can be found by meaning.');
        redirect($back);
    }

    public function panel(): string
    {
        $store = Publisher::loadStore((int) current_store()['id']) ?? current_store();
        $sid = (int) $store['id'];
        $c = $this->conf($store);
        $pre = Ai::PROVIDERS[$c['provider']];
        $pages = self::chatPages($sid);
        $on = array_filter($pages, fn($p) => $p['ai']);

        // How it's set up.
        $h = '<section class="card"><div class="card-head"><div><h2 class="h3">How it\'s set up</h2><div class="sub">For ' . e($store['name']) . '</div></div></div><div class="card-body"><ul class="ticks syschecks">';
        $tick = fn(bool $ok, string $title, string $text) => '<li class="' . ($ok ? '' : 'opt') . '">' . icon($ok ? 'check' : 'info', 'sm') . '<span><b>' . e($title) . '</b> <span class="muted">' . $text . '</span></span></li>';
        $h .= $tick($c['ready'] === null, $pre['name'], $c['ready'] === null ? e($c['model']) . ' at ' . e((string) parse_url($c['base'], PHP_URL_HOST)) : e($c['ready']));
        // The model picker's list: asked of the service here (kept a day), so the form below shows it.
        $list = Ai::models($c, $sid);
        if ($list['at'] > 0) {
            $h .= $tick($list['error'] === '', 'Models', $list['error'] === '' ? count($list['models']) . ' your key can use, listed ' . e(ago(gmdate('Y-m-d H:i:s', $list['at'])))
                . (isset($list['models'][$c['model']]) || $c['ready'] !== null ? '' : '. ' . e($c['model']) . ' isn\'t among them: check its name')
                : 'the list could not be read (' . e($list['error']) . '). Type the model\'s name under Model › Another model.');
        }
        $h .= $tick((bool) $on, 'Chat pages', $on ? e(implode(', ', array_map(fn($p) => $p['name'] . ' (' . $p['flow_name'] . ')', $on))) . ' ask the AI when no answer of theirs fits'
            : ($pages ? 'every Chat block has AI answers off (the block\'s settings › AI answers)' : 'add a Chat block to a page and publish it'));
        $h .= $tick(true, 'Prices', 'only ever from your products: a reply that names an amount your pages and products don\'t is never shown');
        if ($c['embed'] !== null) {
            $h .= $tick(true, 'Search by meaning', e($c['embed']['name'] . ', ' . $c['embed']['model']));
        } elseif ($c['embed_problem'] !== null) {
            $h .= $tick(false, 'Search by meaning', e($c['embed_problem']));
        }
        $h .= '<li class="opt">' . icon('lock', 'sm') . '<span><b>Privacy</b> <span class="muted">' . e($pre['privacy']) . ' Questions go with email addresses and phone numbers blanked out.</span></span></li></ul>';
        // Amounts in the notes: prices belong in the products, where the order form reads them.
        $money = [];
        if (preg_match_all('/(?:RM|Rp|US\$|S\$|\$|€|£|¥|₱|฿|₹)\s?\d[\d.,]*|\d[\d.,]*\s?(?:RM|USD|EUR|€)/u', $c['notes'], $mm)) {
            $money = array_slice(array_unique($mm[0]), 0, 4);
        }
        if ($money) {
            $h .= '<p class="small" style="margin:10px 0 0">' . icon('alert', 'sm') . ' Your notes name amounts (' . e(implode(', ', $money)) . '). The AI may repeat them; if one is a price, keep it in the product, so the page and the order form always agree.</p>';
        }
        if ($c['embed'] !== null && $c['ready'] === null) {
            $h .= '<form method="post" action="' . e(studio_url('modules/ai/prepare')) . '" class="row" style="margin-top:14px">' . csrf_field()
                . '<button class="btn sm" type="submit">' . icon('refresh', 'sm') . 'Prepare search by meaning now</button><span class="small muted">Otherwise it happens a little at a time as buyers ask.</span></form>';
        }
        if ($list['at'] > 0) {
            $h .= '<form method="post" action="' . e(studio_url('modules/ai/models')) . '" class="row" style="margin-top:14px">' . csrf_field()
                . '<button class="btn sm" type="submit">' . icon('refresh', 'sm') . 'Refresh the list of models</button><span class="small muted">When the service adds a model, or after changing your plan with it.</span></form>';
        }
        $h .= '</div></section>';

        // Try a question.
        $test = $_SESSION['ai_test'] ?? null;
        unset($_SESSION['ai_test']);
        $h .= '<section class="card" id="try"><div class="card-head"><div><h2 class="h3">Try a question</h2><div class="sub">The answer a buyer would get from your live page, and the passages it read. It counts toward today\'s use.</div></div></div><div class="card-body">';
        if (!$pages) {
            $h .= '<p class="small muted">Publish a page with a Chat block first.</p>';
        } else {
            $h .= '<form method="post" action="' . e(studio_url('modules/ai/test')) . '" class="stack">' . csrf_field()
                . '<div class="field"><label for="ai-step">Page</label><select class="select" id="ai-step" name="step">';
            foreach ($pages as $p) {
                $h .= '<option value="' . (int) $p['id'] . '"' . ((int) ($test['step'] ?? 0) === (int) $p['id'] ? ' selected' : '') . '>' . e($p['name'] . ' · ' . $p['flow_name']) . '</option>';
            }
            $h .= '</select></div><div class="field"><label for="ai-q">Question</label><input class="input" id="ai-q" name="q" maxlength="500" required value="' . e((string) ($test['q'] ?? '')) . '" placeholder="Can I get it delivered to Sabah?">'
                . '<span class="help">Try what buyers ask, the price ("how much?"), a refund window, a cheeky "can I get 50% off?", and something off topic.</span></div>'
                . '<div class="row"><button class="btn primary" type="submit"' . ($c['ready'] !== null ? ' disabled' : '') . '>' . icon('sparkle', 'sm') . 'Ask</button></div></form>';
        }
        if ($test) {
            $r = $test['r'];
            $label = ['ai' => ['ok', 'Answered'], 'none' => ['plain', 'Not in your words: the chat says it has no answer'], 'blocked' => ['bad', 'Held back: it named an amount you don\'t'], 'error' => ['bad', 'Failed']][$r['kind']] ?? ['plain', $r['kind']];
            $h .= '<div style="margin-top:18px;border-top:1px solid var(--line);padding-top:16px"><p class="small muted" style="margin:0 0 8px">“' . e($test['q']) . '” on ' . e($test['page'])
                . ' · <span class="pill ' . $label[0] . '">' . e($label[1]) . '</span> · ' . (int) $r['ms'] . ' ms · ' . ($r['mode'] === 'whole' ? 'everything sent' : 'passages that fit')
                . (!empty($r['cached']) ? ' · repeated, free' : '') . '</p>';
            if ($r['html'] !== '') {
                $h .= '<div class="prose" style="padding:12px 14px;border-radius:12px;background:var(--sunk)">' . $r['html'] . '</div>';
            }
            if ($r['kind'] === 'blocked' && ($r['said'] ?? '') !== '') {
                $h .= '<p class="small muted" style="margin:8px 0 0">What the AI wrote (not shown to buyers): ' . e((string) $r['said']) . '</p>';
            }
            if ($r['error'] !== '') {
                $h .= '<p class="small" style="margin:8px 0 0">' . icon('alert', 'sm') . ' ' . e($r['error']) . '</p>';
            }
            $u = $r['usage'];
            $cost = Ai::cost($c, $u);
            $h .= '<p class="small muted" style="margin:8px 0 0">' . number_format($u['in']) . ' tokens in' . ($u['cached'] ? ' (' . number_format($u['cached']) . ' cached)' : '') . ', ' . number_format($u['out']) . ' out'
                . ($cost !== null ? ' · about US$' . number_format($cost, 5) : '') . '</p>';
            if ($r['passages']) {
                $h .= '<details style="margin-top:10px"><summary class="small">What it read (' . count($r['passages']) . ' passages)</summary><ul class="small" style="margin:8px 0 0;padding-left:18px">';
                foreach (array_slice($r['passages'], 0, 60) as [$src, $title, $score]) {
                    $h .= '<li>' . e($title) . ' <span class="muted">· ' . e(['page' => 'page', 'faq' => 'question', 'review' => 'review', 'answer' => 'chat answer', 'notes' => 'your notes'][$src] ?? $src) . ($score !== null ? ' · ' . e((string) $score) : '') . '</span></li>';
                }
                $h .= '</ul></details>';
            }
            $h .= '</div>';
        }
        $h .= '</div></section>';

        // Use.
        $t = Ai::today($sid);
        $rows = Db::all('SELECT * FROM ai_usage WHERE store_id = ? AND day >= ? ORDER BY day DESC', [$sid, gmdate('Y-m-d', time() - 13 * 86400)]);
        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Use</h2><div class="sub">Today: ' . $t['answers'] . ' of ' . (int) $c['daily'] . ' answers'
            . ($t['blocked'] ? ', ' . $t['blocked'] . ' held back' : '') . ($t['limited'] ? ', ' . $t['limited'] . ' turned away by a limit' : '') . ($c['price_in'] !== null && $c['price_out'] !== null ? ', about US$' . number_format($t['spend'], 4) . ($c['budget'] !== null ? ' of US$' . number_format($c['budget'], 2) : '') : '') . ' (days in UTC)</div></div></div>';
        if (!$rows) {
            $h .= '<div class="card-body"><p class="small muted">Nothing yet. Each day\'s answers, tokens and estimated spend show here.</p></div>';
        } else {
            $h .= '<div class="table-wrap"><table class="t"><thead><tr><th>Day</th><th class="r">Answers</th><th class="r">Held back</th><th class="r">Failed</th><th class="r" title="Requests a limit turned away: per visitor, answers a day, or the spend limit">Turned away</th><th class="r">Tokens in</th><th class="r">Cached</th><th class="r">Out</th><th class="r">Spend (est.)</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $h .= '<tr><td>' . e($r['day']) . '</td><td class="r">' . (int) $r['answers'] . '</td><td class="r">' . (int) $r['blocked'] . '</td><td class="r">' . (int) $r['failed'] . '</td><td class="r">' . number_format((int) ($r['limited'] ?? 0)) . '</td><td class="r">' . number_format((int) $r['input_tokens'])
                    . '</td><td class="r">' . number_format((int) $r['cached_tokens']) . '</td><td class="r">' . number_format((int) $r['output_tokens']) . '</td><td class="r">'
                    . ($c['price_in'] !== null ? 'US$' . number_format((int) $r['spend_micro'] / 1e6, 4) : '–') . '</td></tr>';
            }
            $h .= '</tbody></table></div>';
        }
        $h .= '</section>';

        $bad = array_filter($this->recent(8, $sid), fn($r) => in_array($r['status'], ['failed', 'limit'], true));
        if ($bad) {
            $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Problems lately</h2><div class="sub">Buyers got the chat\'s usual "no answer" and the way to a person instead.</div></div></div><div class="rows">';
            foreach ($bad as $r) {
                $h .= '<div class="r"><span class="grow small">' . e($r['detail']) . '</span><span class="small muted nowrap">' . time_ago($r['created_at']) . '</span></div>';
            }
            $h .= '</div></section>';
        }
        $h .= '<p class="small muted">Answers the AI wrote are in <a href="' . e(studio_url('chat')) . '">Chat questions</a>: check them, and keep a good one as a fixed answer, so the next buyer gets it at once and for free.</p>';
        return $h;
    }
}
