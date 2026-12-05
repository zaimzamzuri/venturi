<?php
// The chat block: a sales page that talks. The owner writes answers and the words that ask for
// them; the page carries them and answers in the browser, at once, with no server and no AI.
// Only questions it could not answer (and asks for a person) come back here, to the owner's list
// in Studio › Chat questions, so the answers get better week by week.
//
// What the browser does is in public/assets/page.js (chat()): text made plain (small letters, no
// accents, repeated letters squeezed), each answer's words matched whole, by their start, or with
// a small typo, weighted so rare words count more, and a short list to tap when two answers fit.

declare(strict_types=1);

namespace Venturi;

final class Chat
{
    /** Asks for a person, in the 7 buyer languages: answered with WhatsApp or email when no answer fits. */
    public const PERSON = ['human', 'person', 'real person', 'agent', 'staff', 'customer service', 'someone', 'talk to', 'call me', 'phone',
        'manusia', 'ejen', 'staf', 'khidmat pelanggan', 'cakap dengan', 'hubungi', 'telefon', 'orang sebenar',
        'petugas', 'layanan pelanggan', 'bicara dengan', 'telepon',
        'humano', 'persona', 'agente', 'asesor', 'llamar', 'hablar con',
        'atendente', 'pessoa', 'ligar', 'falar com',
        'humain', 'personne', 'conseiller', 'appeler', 'parler a',
        'mensch', 'mitarbeiter', 'berater', 'anrufen', 'sprechen',
        'whatsapp', 'wasap', 'whatapp'];

    /** Answer text with a [part to fill in]: kept off the live page until it's written. */
    public static function unfinished(string $text): bool
    {
        return (bool) preg_match('/\[[^\]\n]{3,}\](?!\()/u', $text);
    }

    /**
     * The answers a new chat starts with, in the store's language: the questions buyers ask most
     * before they buy (the total cost, delivery, how to pay, returns, can I trust you).
     * Price and ways to pay fill themselves in; the rest say what to write, in [brackets].
     */
    public static function starter(array $store): array
    {
        $t = fn(string $s) => Lang::t($s, $store);
        $rule = fn(string $title, string $keywords, string $answer, string $label = '') => ['title' => $title, 'keywords' => $keywords, 'answer' => $answer,
            'link' => $label !== '' ? 'next' : '', 'label' => $label, 'not' => ''];
        return [
            $rule($t('Price'), 'price, cost, how much, total, harga, berapa, rega, precio, cuanto, preco, quanto, prix, combien, preis, kostet',
                $t('**{product}** is **{price}**.'), $t('Order now')),
            $rule($t('Delivery'), 'delivery, deliver, shipping, ship, postage, courier, arrive, how long, penghantaran, hantar, pos, sampai, berapa lama, kurier, pengiriman, kirim, ongkir, envio, entrega, llega, frete, prazo, livraison, livrer, expedition, versand, lieferung, liefern',
                $t('[How long delivery takes, where you deliver, and what it costs.]')),
            $rule($t('Ways to pay'), 'pay, payment, card, transfer, cash, cod, cash on delivery, bayar tunai, contra reembolso, contrareembolso, pagamento na entrega, paiement a la livraison, nachnahme, bayar, pembayaran, kad, tunai, pago, pagar, tarjeta, efectivo, pagamento, cartao, pix, boleto, paiement, payer, carte, zahlung, zahlen, karte, uberweisung',
                $t('You can pay by {pay}.'), $t('Order now')),
            $rule($t('Returns'), 'refund, return, guarantee, money back, exchange, warranty, wang balik, pulangan, jaminan, tukar, garansi, pengembalian, reembolso, devolucion, garantia, devolucao, troca, remboursement, retour, echange, garantie, ruckgabe, erstattung, umtausch',
                $t('[Your return or money-back promise, in a line or two.]')),
            $rule($t('Can I trust you?'), 'legit, real, scam, trust, safe, review, reviews, genuine, original, fake, tipu, selamat, asli, ori, penipuan, palsu, estafa, confiable, seguro, resenas, golpe, confiavel, avaliacoes, arnaque, fiable, avis, betrug, serios, sicher, bewertungen',
                $t('[Who you are, how long you have been selling, and where buyers can see reviews.]')),
            $rule('', 'order, buy, purchase, checkout, where to buy, beli, tempah, pesan, comprar, pedido, compra, acheter, commander, commande, kaufen, bestellen, bestellung',
                $t('Tap the button below to order.'), $t('Order now')),
            $rule('', 'hi, hello, hey, hai, helo, salam, assalamualaikum, halo, hola, buenas, ola, oi, bom dia, bonjour, salut, hallo, guten tag',
                $t('Hi! Ask me anything about {product}, or tap a question below.')),
        ];
    }

    /** What the page's script needs: answers made safe, words, texts in the store's language. */
    public static function config(array $d, array $ctx): array
    {
        $store = $ctx['store'];
        $t = fn(string $s) => Lang::t($s, $ctx);
        $p = $ctx['products'][(int) ($d['product'] ?? 0)] ?? null;
        $fill = self::filler($p, $ctx);
        $preview = !empty($ctx['preview']);
        $rules = [];
        foreach ((array) ($d['rules'] ?? []) as $r) {
            if (!is_array($r)) {
                continue;
            }
            $answer = trim((string) ($r['answer'] ?? ''));
            $keys = self::words((string) ($r['keywords'] ?? ''));
            $title = trim((string) ($r['title'] ?? ''));
            // Nothing to say, nothing that asks for it, or a part still to write: not on the live page.
            if ($answer === '' || ($keys === [] && $title === '') || (!$preview && self::unfinished($answer))) {
                $rules[] = null;
                continue;
            }
            $label = trim((string) ($r['label'] ?? ''));
            $rules[] = array_filter(['t' => mb_substr($title, 0, 40), 'k' => $keys, 'n' => self::words((string) ($r['not'] ?? '')),
                'a' => Blocks::rich($fill($answer)),
                'l' => $label !== '' ? ['h' => Blocks::href((string) ($r['link'] ?? ''), $ctx), 'x' => mb_substr($label, 0, 40)] : null,
                'u' => $preview && self::unfinished($answer) ? 1 : null], fn($v) => $v !== null && $v !== []);
        }
        $rules = array_values(array_filter($rules));
        $same = [];
        foreach (preg_split('/\R/', (string) ($d['words'] ?? '')) as $line) {
            $g = self::words($line);
            if (count($g) > 1) {
                $same[] = $g;
            }
        }
        $wa = preg_replace('/\D/', '', (string) ($d['whatsapp'] ?? ''));
        $email = trim((string) ($d['email'] ?? ''));
        $name = trim((string) ($d['name'] ?? '')) ?: (string) $store['name'];
        $order = trim((string) ($d['button'] ?? ''));
        // AI answers: the live page asks the server when no answer fits (the module on and set up, and this chat's switch on).
        $ai = !$preview && ($d['ai'] ?? 'on') !== 'off' && Ai::conf($store) !== null;
        return array_filter([
            'post' => $preview ? '' : site_path('_v/chat/' . (int) $ctx['step']['id']),
            'ai' => $ai ? site_path('_v/chat/' . (int) $ctx['step']['id'] . '/ai') : '',
            'v' => (int) ($ctx['variant_id'] ?? 0),
            'pv' => $preview ? 1 : 0,
            'rules' => $rules,
            'same' => $same,
            'person' => array_values(array_unique(array_map([self::class, 'plain'], self::PERSON))),
            'miss' => Blocks::rich($fill(trim((string) ($d['miss'] ?? '')) ?: $t('Sorry, I don\'t have an answer for that yet. Try other words, or tap a question below.'))),
            'wa' => strlen($wa) >= 7 && strlen($wa) <= 15 ? $wa : '',
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '',
            'order' => $order !== '' ? ['h' => Blocks::href((string) ($d['to'] ?? 'next'), $ctx), 'x' => mb_substr($order, 0, 40)] : null,
            'name' => $name,
            'txt' => [
                // Plain text: you, bot, wa, mail, back, hello. The other three are shown as messages (HTML).
                'you' => $t('You said'), 'bot' => sprintf($t('%s said'), $name), 'wa' => $t('Chat on WhatsApp'), 'mail' => $t('Send an email'),
                'back' => $t('Back to the chat'), 'hello' => $t('Hello, I have a question about %s:'),
                'mean' => '<p>' . e($t('Did you mean one of these?')) . '</p>',
                'person' => '<p>' . e($t('Of course. A person can help you here:')) . '</p>',
                'stuck' => '<p>' . e($t('I can\'t answer that one, but a person can:')) . '</p>',
            ] + ($ai ? ['ai' => $t('Answered by AI')] : []),
            'product' => $p ? (string) $p['name'] : '',
        ], fn($v) => $v !== null && $v !== '');
    }

    /** {price}, {was}, {product}, {pay} and {store} filled in from the product and the store. */
    public static function filler(?array $p, array $ctx): \Closure
    {
        $store = $ctx['store'];
        $cur = (string) $store['currency'];
        $map = [
            '{product}' => $p ? (string) $p['name'] : '',
            '{price}' => $p ? money((int) $p['price_minor'], $cur) : '',
            '{was}' => $p && (int) $p['compare_minor'] > 0 ? money((int) $p['compare_minor'], $cur) : '',
            '{store}' => (string) $store['name'],
        ];
        return function (string $text) use ($map, $ctx): string {
            if (str_contains($text, '{pay}')) {
                $text = str_replace('{pay}', self::ways($ctx), $text);
            }
            return strtr($text, $map);
        };
    }

    /** The ways to pay buyers see on the order form, in one line: "Card, FPX or Cash on delivery". */
    public static function ways(array $ctx): string
    {
        $store = $ctx['store'];
        $all = $ctx['gateways'] ?: Publisher::gateways($store);
        // Test payments are for the owner; buyers never see them in an answer.
        $real = array_filter($all, fn($g) => $g['id'] !== 'test-pay');
        $names = [];
        foreach ($real ?: $all as $g) {
            $n = trim((string) $g['label']);
            if ($n !== '' && !isset($names[mb_strtolower($n)])) {
                $names[mb_strtolower($n)] = $n;
            }
        }
        $names = array_values($names);
        if (!$names) {
            return '';
        }
        $last = array_pop($names);
        return $names ? sprintf(Lang::t('%s or %s', $store), implode(', ', $names), $last) : $last;
    }

    /** Words from a comma (or line) list, made plain: ["how much", "price"]. */
    public static function words(string $list): array
    {
        $out = [];
        foreach (preg_split('/[,;\n،、，]+/u', $list) as $w) {
            $w = self::plain($w);
            if ($w !== '' && mb_strlen($w) <= 60) {
                $out[$w] = true;
            }
        }
        return array_slice(array_keys($out), 0, 80);
    }

    /** Text as the matcher reads it: small letters, no accents, only letters and digits, repeats squeezed. */
    public static function plain(string $s): string
    {
        $s = mb_strtolower(trim($s));
        if (class_exists(\Normalizer::class)) {
            $s = (string) \Normalizer::normalize($s, \Normalizer::FORM_D);
            $s = (string) preg_replace('/\p{Mn}+/u', '', $s);
        }
        $s = strtr($s, ['ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'đ' => 'd', 'ł' => 'l', 'ı' => 'i']);
        $s = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
        $s = (string) preg_replace('/(\p{L})\1{2,}/u', '$1', $s);
        return trim((string) preg_replace('/\s+/', ' ', $s));
    }

    /**
     * A question the chat could not answer (or a buyer who asked for a person), kept for the owner.
     * Email addresses and long numbers are blanked out first: the list is for answers, not contacts.
     */
    public static function record(array $step, int $variantId, string $question, string $kind, string $answer = ''): void
    {
        $q = mb_substr(Ai::redact(trim((string) preg_replace('/\s+/u', ' ', $question))), 0, 300);
        $norm = mb_substr(self::plain($q), 0, 190);
        // A lone number or letter (a button picked by typing "2") is not a question.
        if (!preg_match('/\p{L}\p{L}/u', $norm)) {
            return;
        }
        // kind: miss, person (asked for one: stays so), or ai (the AI answered it: the answer is kept beside it).
        $kind = in_array($kind, ['person', 'ai'], true) ? $kind : 'miss';
        $now = now();
        Db::run('INSERT INTO chat_questions (store_id, step_id, variant_id, question, norm, kind, answer, times, status, first_at, last_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, \'open\', ?, ?)'
            . ' ON DUPLICATE KEY UPDATE times = times + 1, last_at = VALUES(last_at), status = \'open\', question = VALUES(question),'
            . ' answer = IF(VALUES(kind) = \'ai\', VALUES(answer), answer), kind = IF(kind = \'person\' OR VALUES(kind) = \'person\', \'person\', VALUES(kind))',
            [(int) $step['store_id'], (int) $step['id'], $variantId ?: null, $q, $norm, $kind, $kind === 'ai' ? mb_substr($answer, 0, 4000) : null, $now, $now]);
    }

    /** Open questions of a store (Studio's list), most asked first. */
    public static function open(int $storeId, int $limit = 200): array
    {
        return Db::all("SELECT q.*, s.name AS step_name, s.kind AS step_kind, f.name AS flow_name, f.id AS flow_id FROM chat_questions q
            JOIN steps s ON s.id = q.step_id JOIN flows f ON f.id = s.flow_id
            WHERE q.store_id = ? AND q.status = 'open' AND s.deleted_at IS NULL ORDER BY q.times DESC, q.last_at DESC LIMIT " . max(1, $limit), [$storeId]);
    }

    /** The answers of the chat on a page (its first version with a chat block): [variant row, block index, rules]. */
    public static function answers(int $stepId): ?array
    {
        foreach (Db::all('SELECT * FROM variants WHERE step_id = ? ORDER BY active DESC, id', [$stepId]) as $v) {
            $doc = json_col($v['doc']);
            foreach ((array) ($doc['blocks'] ?? []) as $i => $b) {
                if (($b['t'] ?? '') === 'chat') {
                    return [$v, $i, array_values((array) ($b['d']['rules'] ?? []))];
                }
            }
        }
        return null;
    }

    /**
     * Teach the chat from a question: add words to one of its answers, or a new answer. Every version
     * of the page gets it; a version that was live with no other changes goes live with it at once.
     * Returns how many versions went live.
     */
    public static function teach(int $stepId, ?int $rule, string $keywords, string $answer = '', string $title = ''): int
    {
        $live = 0;
        foreach (Db::all('SELECT * FROM variants WHERE step_id = ?', [$stepId]) as $v) {
            $wasLive = $v['published_doc'] !== null && $v['doc'] === $v['published_doc'];
            $doc = json_col($v['doc']);
            $hit = false;
            foreach ((array) ($doc['blocks'] ?? []) as $i => $b) {
                if (($b['t'] ?? '') !== 'chat') {
                    continue;
                }
                $rules = array_values((array) ($b['d']['rules'] ?? []));
                if ($rule !== null && isset($rules[$rule])) {
                    $have = trim((string) ($rules[$rule]['keywords'] ?? ''));
                    $rules[$rule]['keywords'] = ltrim($have . ($have !== '' ? ', ' : '') . $keywords, ', ');
                } elseif ($rule === null && $answer !== '') {
                    $rules[] = ['title' => mb_substr($title, 0, 40), 'keywords' => $keywords, 'answer' => $answer, 'link' => '', 'label' => '', 'not' => ''];
                } else {
                    continue;
                }
                $doc['blocks'][$i]['d']['rules'] = array_slice($rules, 0, 40);
                $hit = true;
                break;
            }
            if (!$hit) {
                continue;
            }
            $json = json_encode(Controllers\Editor::clean($doc), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $set = ['doc' => $json, 'updated_at' => now()];
            if ($wasLive) {
                $set += ['published_doc' => $json, 'published_at' => now()];
                $live++;
            }
            Db::update('variants', $set, 'id = ?', [$v['id']]);
        }
        return $live;
    }
}
