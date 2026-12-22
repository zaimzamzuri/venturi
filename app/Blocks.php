<?php
// Page blocks: what each one asks for in the editor (its fields) and the HTML it becomes.
// A page is a list of blocks: {"t": "hero", "id": "k3x9", "tone": "plain", "d": {...fields}}.
// The editor builds its forms from schema(); the publisher and the preview call render().
//
// Text fields marked 'rich' take a little formatting: **bold**, *italic*, [link](https://...),
// lines starting with "- " become a list, a blank line starts a new paragraph.

declare(strict_types=1);

namespace Venturi;

final class Blocks
{
    public const TONES = ['plain' => 'Plain', 'soft' => 'Soft', 'accent' => 'Accent', 'dark' => 'Dark'];

    /** Block types for the editor. Fields: k key, t type, l label, h help, o options, sub (for lists). */
    public static function schema(): array
    {
        $btn = [['k' => 'button', 't' => 'text', 'l' => 'Button text'], ['k' => 'to', 't' => 'link', 'l' => 'Button goes to']];
        $types = [
            'hero' => ['Headline', 'heading', 'Content', [
                ['k' => 'eyebrow', 't' => 'text', 'l' => 'Small line above'],
                ['k' => 'heading', 't' => 'text', 'l' => 'Headline', 'big' => true],
                ['k' => 'text', 't' => 'rich', 'l' => 'Text under it'],
                ...$btn,
                ['k' => 'note', 't' => 'text', 'l' => 'Small note under the button'],
                ['k' => 'image', 't' => 'image', 'l' => 'Picture'],
                ['k' => 'layout', 't' => 'seg', 'l' => 'Layout', 'o' => ['center' => 'Centered', 'split' => 'Side by side']],
            ]],
            'text' => ['Text', 'text', 'Content', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'body', 't' => 'rich', 'l' => 'Text', 'rows' => 8],
                ['k' => 'align', 't' => 'seg', 'l' => 'Align', 'o' => ['left' => 'Left', 'center' => 'Center']],
            ]],
            'media' => ['Picture and text', 'columns', 'Content', [
                ['k' => 'image', 't' => 'image', 'l' => 'Picture'],
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'body', 't' => 'rich', 'l' => 'Text'],
                ...$btn,
                ['k' => 'side', 't' => 'seg', 'l' => 'Picture on the', 'o' => ['left' => 'Left', 'right' => 'Right']],
            ]],
            'image' => ['Picture', 'image', 'Content', [
                ['k' => 'image', 't' => 'image', 'l' => 'Picture'],
                ['k' => 'alt', 't' => 'text', 'l' => 'What it shows', 'h' => 'Read aloud to people who can\'t see it.'],
                ['k' => 'caption', 't' => 'text', 'l' => 'Caption'],
                ['k' => 'width', 't' => 'seg', 'l' => 'Width', 'o' => ['text' => 'Like text', 'wide' => 'Wide', 'full' => 'Edge to edge']],
            ]],
            'video' => ['Video', 'video', 'Content', [
                ['k' => 'url', 't' => 'text', 'l' => 'YouTube or Vimeo link', 'p' => 'https://youtu.be/...'],
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading above'],
                ['k' => 'poster', 't' => 'image', 'l' => 'Cover picture', 'h' => 'Shown until play is pressed. The video loads only then, so the page stays fast.'],
            ]],
            'features' => ['Benefits', 'list', 'Content', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'style', 't' => 'seg', 'l' => 'Look', 'o' => ['checks' => 'Checklist', 'cards' => 'Cards']],
                ['k' => 'items', 't' => 'list', 'l' => 'Points', 'add' => 'Add a point', 'sub' => [
                    ['k' => 'title', 't' => 'text', 'l' => 'Point'], ['k' => 'text', 't' => 'textarea', 'l' => 'More detail (optional)']]],
            ]],
            'testimonials' => ['Reviews', 'quote', 'Trust', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'items', 't' => 'list', 'l' => 'Reviews', 'add' => 'Add a review', 'sub' => [
                    ['k' => 'quote', 't' => 'textarea', 'l' => 'What they said'], ['k' => 'name', 't' => 'text', 'l' => 'Name'],
                    ['k' => 'detail', 't' => 'text', 'l' => 'Detail (city, job)'], ['k' => 'photo', 't' => 'image', 'l' => 'Photo'],
                    ['k' => 'stars', 't' => 'seg', 'l' => 'Stars', 'o' => ['5' => '5', '4' => '4', '0' => 'None']]]],
            ]],
            'guarantee' => ['Guarantee', 'shield', 'Trust', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'body', 't' => 'rich', 'l' => 'Text'],
                ['k' => 'badge', 't' => 'text', 'l' => 'Badge text', 'p' => '30 days'],
            ]],
            'faq' => ['Questions', 'help', 'Trust', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'items', 't' => 'list', 'l' => 'Questions', 'add' => 'Add a question', 'sub' => [
                    ['k' => 'q', 't' => 'text', 'l' => 'Question'], ['k' => 'a', 't' => 'rich', 'l' => 'Answer']]],
            ]],
            'offer' => ['Price box', 'tag', 'Selling', [
                ['k' => 'product', 't' => 'product', 'l' => 'Product', 'h' => 'Its price and picture are shown, always up to date.'],
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'body', 't' => 'rich', 'l' => 'What they get', 'h' => 'One point per line, starting with "- ".'],
                ...$btn,
                ['k' => 'note', 't' => 'text', 'l' => 'Small note under the button'],
            ]],
            'cta' => ['Button', 'target', 'Selling', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading (optional)'],
                ['k' => 'text', 't' => 'rich', 'l' => 'Text (optional)'],
                ...$btn,
                ['k' => 'note', 't' => 'text', 'l' => 'Small note under the button'],
            ]],
            'countdown' => ['Countdown', 'timer', 'Selling', [
                ['k' => 'label', 't' => 'text', 'l' => 'Text next to it', 'p' => 'Offer ends in'],
                ['k' => 'mode', 't' => 'seg', 'l' => 'Counts down', 'o' => ['visitor' => 'From each visit', 'date' => 'To a date']],
                ['k' => 'minutes', 't' => 'number', 'l' => 'Minutes from the first visit', 'when' => 'mode=visitor'],
                ['k' => 'until', 't' => 'datetime', 'l' => 'Ends at (your store\'s time)', 'when' => 'mode=date'],
                ['k' => 'sticky', 't' => 'toggle', 'l' => 'Stay at the top while scrolling'],
            ]],
            'chat' => ['Chat', 'chat', 'Selling', [
                ['k' => 'layout', 't' => 'seg', 'l' => 'Show it as', 'o' => ['full' => 'The whole page', 'box' => 'A box on the page'],
                    'h' => 'The whole page: the page opens as a chat, full screen on phones, and the rest of the page is one tap away (search engines still read all of it).'],
                ['k' => 'name', 't' => 'text', 'l' => 'Name at the top', 'p' => 'Your store\'s name'],
                ['k' => 'avatar', 't' => 'image', 'l' => 'Picture next to the name'],
                ['k' => 'status', 't' => 'text', 'l' => 'Line under the name', 'p' => 'Automated replies', 'h' => 'Say it in your words, but say it: buyers should know the answers are automatic.'],
                ['k' => 'messages', 't' => 'list', 'l' => 'First messages', 'add' => 'Add a message', 'sub' => [
                    ['k' => 'text', 't' => 'rich', 'l' => 'Message'], ['k' => 'image', 't' => 'image', 'l' => 'Picture (optional)']]],
                ['k' => 'product', 't' => 'product', 'l' => 'Product card', 'h' => 'Shown after the first messages, with its picture and price, always up to date.'],
                ['k' => 'button', 't' => 'text', 'l' => 'Order button text', 'p' => 'Order now'],
                ['k' => 'to', 't' => 'link', 'l' => 'Order button goes to'],
                ['k' => 'rules', 't' => 'list', 'l' => 'Answers', 'add' => 'Add an answer', 'sub' => [
                    ['k' => 'title', 't' => 'text', 'l' => 'Button to tap', 'p' => 'Delivery', 'h' => 'Short (up to about 20 letters). Leave it empty to answer only when typed.'],
                    ['k' => 'keywords', 't' => 'textarea', 'l' => 'Words that ask for it', 'rows' => 3,
                        'h' => 'Commas between them, any language. Word endings and small typos are understood: "deliver" also finds "delivery".'],
                    ['k' => 'answer', 't' => 'rich', 'l' => 'Answer', 'h' => '{price}, {was}, {product}, {pay} and {store} fill themselves in. An answer with a [part to fill in] stays off the live page.'],
                    ['k' => 'label', 't' => 'text', 'l' => 'Button under the answer (optional)', 'p' => 'Order now'],
                    ['k' => 'link', 't' => 'link', 'l' => 'That button goes to'],
                    ['k' => 'not', 't' => 'text', 'l' => 'Not when these words are in it (optional)', 'p' => 'free', 'h' => 'Commas between them.'],
                ]],
                ['k' => 'words', 't' => 'textarea', 'l' => 'Words that mean the same', 'rows' => 3, 'p' => "parcel, package, box\ncod, cash on delivery",
                    'h' => 'One group per line. A word in a group finds answers that list any word of it.'],
                ['k' => 'miss', 't' => 'rich', 'l' => 'When no answer fits', 'p' => 'Sorry, I don\'t have an answer for that yet. Try other words, or tap a question below.'],
                ['k' => 'whatsapp', 't' => 'text', 'l' => 'WhatsApp number for a person', 'p' => '60123456789',
                    'h' => 'With the country code. When the chat can\'t answer three times in a row, or a buyer asks for a person, they get a WhatsApp link with their question typed in.'],
                ['k' => 'email', 't' => 'text', 'l' => 'Or an email address', 'p' => 'hello@yourstore.com'],
                ['k' => 'placeholder', 't' => 'text', 'l' => 'Text in the empty box', 'p' => 'Type your question…'],
                ['k' => 'fine', 't' => 'text', 'l' => 'Small print under the box', 'p' => 'Questions you type are saved to improve the answers.',
                    'h' => 'Questions the chat couldn\'t answer are listed in Studio › Chat questions. A link works here: [Privacy](https://…).'],
                ['k' => 'ai', 't' => 'seg', 'l' => 'AI answers', 'o' => ['on' => 'When no answer fits', 'off' => 'Never'],
                    'h' => 'With the AI answers module on (Studio › Modules), a question none of your answers fits is answered by AI on your own key, from what your pages say. Prices only ever come from your products.'],
            ], 'hint' => 'Your answers run in the buyer\'s browser: instant, nothing to pay per chat. AI answers, on your own key, are optional.'],
            'html' => ['Custom code', 'code', 'Layout', [
                ['k' => 'code', 't' => 'code', 'l' => 'HTML', 'rows' => 12, 'p' => '<div class="my-box">…</div>',
                    'h' => 'Any HTML, CSS (<style>) or script. Scripts run on the live page, not in this preview.'],
                ['k' => 'frame', 't' => 'seg', 'l' => 'Space around it', 'o' => ['page' => 'Like other blocks', 'none' => 'None, edge to edge']],
            ], 'admin' => true],
            'spacer' => ['Space', 'spacer', 'Layout', [
                ['k' => 'size', 't' => 'seg', 'l' => 'Size', 'o' => ['s' => 'Small', 'm' => 'Medium', 'l' => 'Large']],
                ['k' => 'line', 't' => 'toggle', 'l' => 'Show a line'],
            ]],
            'checkout' => ['Order form', 'cart', 'Forms', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'button', 't' => 'text', 'l' => 'Button text', 'p' => 'Complete my order'],
                ['k' => 'note', 't' => 'text', 'l' => 'Small note under the button'],
                ['k' => 'pay', 't' => 'seg', 'l' => 'Card form', 'o' => ['auto' => 'As in Payments', 'away' => 'Service\'s page'],
                    'h' => 'Some payment methods, like Stripe, can show their card form right here: turn it on in Payments. Pick "Service\'s page" to leave it out of this form. To see which sells more, run a split test with one of each.'],
            ], 'only' => ['checkout'], 'hint' => 'Products, extra offer, fields and payment methods are in the step\'s settings.'],
            'optin' => ['Sign-up form', 'form', 'Forms', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'text', 't' => 'rich', 'l' => 'Text'],
                ['k' => 'button', 't' => 'text', 'l' => 'Button text', 'p' => 'Send it to me'],
                ['k' => 'note', 't' => 'text', 'l' => 'Small note under the button', 'p' => 'No spam. Leave any time.'],
            ], 'only' => ['optin', 'landing', 'sales', 'page'], 'hint' => 'Phone, tags and the welcome email are in the step\'s settings.'],
            'accept' => ['Yes / No buttons', 'offer', 'Forms', [
                ['k' => 'yes', 't' => 'text', 'l' => 'Yes button', 'p' => 'Yes, add it to my order'],
                ['k' => 'no', 't' => 'text', 'l' => 'No link', 'p' => 'No thanks'],
                ['k' => 'note', 't' => 'text', 'l' => 'Small note', 'p' => 'One click: no need to type your card again.'],
            ], 'only' => ['upsell', 'downsell']],
            'receipt' => ['Order details', 'orders', 'Forms', [
                ['k' => 'heading', 't' => 'text', 'l' => 'Heading'],
                ['k' => 'text', 't' => 'rich', 'l' => 'Text'],
            ], 'only' => ['thankyou']],
        ];
        $out = [];
        foreach ($types as $t => [$label, $ic, $group, $fields]) {
            $out[$t] = ['label' => $label, 'icon' => $ic, 'group' => $group, 'fields' => $fields,
                'only' => $types[$t]['only'] ?? null, 'hint' => $types[$t]['hint'] ?? null, 'admin' => !empty($types[$t]['admin'])];
        }
        return Hooks::filter('blocks.schema', $out);
    }

    // ---- Rendering ------------------------------------------------------------------------------

    /** The blocks of a page as HTML. $ctx comes from Publisher::context(). */
    public static function body(array $doc, array $ctx): string
    {
        $html = '';
        foreach ((array) ($doc['blocks'] ?? []) as $i => $b) {
            if (!is_array($b) || !isset($b['t'])) {
                continue;
            }
            $html .= self::one($b, $ctx, $i);
        }
        return $html;
    }

    public static function one(array $b, array $ctx, int $i = 0): string
    {
        $d = is_array($b['d'] ?? null) ? $b['d'] : [];
        $t = (string) $b['t'];
        $method = 'r' . ucfirst($t);
        if (method_exists(self::class, $method)) {
            $inner = self::$method($d, $ctx, $b);
        } else {
            $inner = (string) Hooks::filter('block.' . $t, '', $d, $ctx);
        }
        if ($inner === '') {
            return '';
        }
        $tone = isset(self::TONES[$b['tone'] ?? '']) ? $b['tone'] : 'plain';
        $id = preg_replace('/[^a-z0-9_-]/i', '', (string) ($b['anchor'] ?? ''));
        $cls = self::classes((string) ($b['cls'] ?? ''));
        if ($t === 'html' && ($d['frame'] ?? 'page') === 'none') {
            $cls = trim('bare ' . $cls);
        }
        $attrs = ' class="b b-' . e($t) . ' tone-' . $tone . ($cls !== '' ? ' ' . e($cls) : '') . '"' . ($id !== '' ? ' id="' . e($id) . '"' : '') . (!empty($ctx['preview']) ? ' data-b="' . $i . '"' : '');
        return '<section' . $attrs . '>' . $inner . "</section>\n";
    }

    private static function rHero(array $d, array $ctx): string
    {
        $img = self::img($d['image'] ?? '', $d['heading'] ?? '', 1600, true);
        $split = ($d['layout'] ?? 'center') === 'split' && $img !== '';
        $copy = self::eyebrow($d) . (($d['heading'] ?? '') !== '' ? '<h1>' . self::inline($d['heading']) . '</h1>' : '')
            . (($d['text'] ?? '') !== '' ? '<div class="lead">' . self::rich($d['text']) . '</div>' : '')
            . self::button($d, $ctx, 'lg') . self::note($d);
        return $split
            ? '<div class="w split"><div class="copy">' . $copy . '</div><div class="art">' . $img . '</div></div>'
            : '<div class="w center"><div class="copy">' . $copy . '</div>' . ($img ? '<div class="art">' . $img . '</div>' : '') . '</div>';
    }

    private static function rText(array $d): string
    {
        if (trim(($d['heading'] ?? '') . ($d['body'] ?? '')) === '') {
            return '';
        }
        return '<div class="w text ' . (($d['align'] ?? 'left') === 'center' ? 'center' : '') . '">' . self::h2($d) . '<div class="prose">' . self::rich($d['body'] ?? '') . '</div></div>';
    }

    private static function rMedia(array $d, array $ctx): string
    {
        $img = self::img($d['image'] ?? '', $d['heading'] ?? '', 960);
        return '<div class="w media ' . (($d['side'] ?? 'left') === 'right' ? 'flip' : '') . '"><div class="art">' . ($img ?: '<div class="ph"></div>') . '</div><div class="copy">'
            . self::h2($d) . '<div class="prose">' . self::rich($d['body'] ?? '') . '</div>' . self::button($d, $ctx) . '</div></div>';
    }

    private static function rImage(array $d): string
    {
        $img = self::img($d['image'] ?? '', $d['alt'] ?? '', ($d['width'] ?? 'wide') === 'text' ? 960 : 1600);
        if ($img === '') {
            return '';
        }
        $cap = ($d['caption'] ?? '') !== '' ? '<figcaption>' . e($d['caption']) . '</figcaption>' : '';
        return '<figure class="w img ' . e($d['width'] ?? 'wide') . '">' . $img . $cap . '</figure>';
    }

    private static function rVideo(array $d): string
    {
        $url = trim((string) ($d['url'] ?? ''));
        $embed = self::embed($url);
        if (!$embed) {
            return '';
        }
        $poster = ($d['poster'] ?? '') !== '' ? Media::url($d['poster'], 1600) : ($embed[1] ?? '');
        return '<div class="w video">' . self::h2($d) . '<div class="frame" data-embed="' . e($embed[0]) . '">'
            . ($poster ? '<img src="' . e($poster) . '" width="1280" height="720" alt="" loading="lazy" decoding="async">' : '')
            . '<button type="button" class="play" aria-label="Play the video"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg></button></div></div>';
    }

    private static function rFeatures(array $d): string
    {
        $items = array_filter((array) ($d['items'] ?? []), fn($x) => is_array($x) && trim((string) ($x['title'] ?? '')) !== '');
        if (!$items) {
            return '';
        }
        $cards = ($d['style'] ?? 'checks') === 'cards';
        $li = '';
        foreach ($items as $x) {
            $li .= '<li>' . ($cards ? '' : '<span class="tick" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.2 4.2L19 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>')
                . '<div><b>' . self::inline((string) $x['title']) . '</b>' . (($x['text'] ?? '') !== '' ? '<p>' . self::inline((string) $x['text']) . '</p>' : '') . '</div></li>';
        }
        return '<div class="w">' . self::h2($d) . '<ul class="feats ' . ($cards ? 'cards' : 'checks') . '">' . $li . '</ul></div>';
    }

    private static function rTestimonials(array $d): string
    {
        $items = array_filter((array) ($d['items'] ?? []), fn($x) => is_array($x) && trim((string) ($x['quote'] ?? '')) !== '');
        if (!$items) {
            return '';
        }
        $out = '';
        foreach ($items as $x) {
            $stars = (int) ($x['stars'] ?? 5);
            $photo = ($x['photo'] ?? '') !== '' ? '<img src="' . e(Media::url($x['photo'], 480)) . '" width="44" height="44" alt="" loading="lazy" decoding="async">' : '<span class="ini">' . e(mb_strtoupper(mb_substr((string) ($x['name'] ?? '?'), 0, 1))) . '</span>';
            $out .= '<figure class="quote">' . ($stars > 0 ? '<div class="stars" aria-label="' . $stars . ' out of 5">' . str_repeat('★', $stars) . '<span>' . str_repeat('★', 5 - $stars) . '</span></div>' : '')
                . '<blockquote>' . self::inline((string) $x['quote']) . '</blockquote><figcaption>' . $photo . '<span><b>' . e($x['name'] ?? '') . '</b>'
                . (($x['detail'] ?? '') !== '' ? '<small>' . e($x['detail']) . '</small>' : '') . '</span></figcaption></figure>';
        }
        return '<div class="w">' . self::h2($d) . '<div class="quotes">' . $out . '</div></div>';
    }

    private static function rGuarantee(array $d): string
    {
        $badge = trim((string) ($d['badge'] ?? ''));
        return '<div class="w guarantee">' . '<div class="seal" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 2.8l7.5 3v5.6c0 4.6-3.1 8.4-7.5 9.8-4.4-1.4-7.5-5.2-7.5-9.8V5.8z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M8.6 12.2l2.4 2.4 4.6-4.8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>'
            . ($badge !== '' ? '<span>' . e($badge) . '</span>' : '') . '</div><div>' . self::h2($d) . '<div class="prose">' . self::rich($d['body'] ?? '') . '</div></div></div>';
    }

    private static function rFaq(array $d): string
    {
        $items = array_filter((array) ($d['items'] ?? []), fn($x) => is_array($x) && trim((string) ($x['q'] ?? '')) !== '');
        if (!$items) {
            return '';
        }
        $out = '';
        foreach ($items as $x) {
            $out .= '<details><summary>' . e($x['q']) . '<i aria-hidden="true"></i></summary><div class="prose">' . self::rich((string) ($x['a'] ?? '')) . '</div></details>';
        }
        return '<div class="w text">' . self::h2($d) . '<div class="faq">' . $out . '</div></div>';
    }

    private static function rOffer(array $d, array $ctx): string
    {
        $p = $ctx['products'][(int) ($d['product'] ?? 0)] ?? null;
        $cur = $ctx['store']['currency'];
        $price = $p ? '<div class="price"><b>' . e(money($p['price_minor'], $cur)) . '</b>' . ($p['compare_minor'] ? '<s>' . e(money($p['compare_minor'], $cur)) . '</s><em>' . e(self::save($p)) . '</em>' : '') . '</div>'
            : (!empty($ctx['preview']) ? '<div class="price"><b>' . e(money(0, $cur)) . '</b></div><p class="pv-hint">Pick a product in this block\'s settings.</p>' : '');
        $img = $p && $p['image'] ? '<div class="art">' . self::img($p['image'], $p['name'], 960) . '</div>' : '';
        return '<div class="w"><div class="offer">' . $img . '<div class="copy">' . self::h2($d, $p['name'] ?? '') . '<div class="prose">' . self::rich($d['body'] ?? '') . '</div>'
            . $price . self::button($d, $ctx, 'lg block') . self::note($d) . '</div></div></div>';
    }

    /**
     * A chat: the first messages and the product card are in the HTML (search engines and pages
     * without scripts see them); page.js adds the box to type in and answers from data-chat.
     */
    private static function rChat(array $d, array $ctx, array $b = []): string
    {
        $t = fn(string $s) => Lang::t($s, $ctx);
        $cfg = Chat::config($d, $ctx);
        $name = (string) $cfg['name'];
        $full = ($d['layout'] ?? 'full') !== 'box';
        $p = $ctx['products'][(int) ($d['product'] ?? 0)] ?? null;
        $fill = Chat::filler($p, $ctx);
        $cur = $ctx['store']['currency'];
        $said = '<span class="sr">' . e($cfg['txt']['bot']) . ': </span>';
        $av = ($d['avatar'] ?? '') !== '' ? '<span class="chat-av">' . self::img((string) $d['avatar'], '', 96, true) . '</span>'
            : '<span class="chat-av" aria-hidden="true">' . e(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>';
        $msgs = '';
        foreach ((array) ($d['messages'] ?? []) as $m) {
            $text = trim((string) ($m['text'] ?? ''));
            $img = (string) ($m['image'] ?? '');
            if ($text === '' && $img === '') {
                continue;
            }
            $msgs .= '<div class="cm bot">' . $said . '<div class="bub' . ($img !== '' ? ' has-img' : '') . '">' . ($img !== '' ? self::img($img, '', 720) : '')
                . ($text !== '' ? '<div class="bub-t">' . self::rich($fill($text)) . '</div>' : '') . '</div></div>';
        }
        if ($p) {
            $msgs .= '<div class="cm bot">' . $said . '<div class="bub card">' . ($p['image'] ? self::img($p['image'], $p['name'], 720) : '')
                . '<div class="card-c"><b class="card-n">' . e($p['name']) . '</b><div class="price"><b>' . e(money($p['price_minor'], $cur)) . '</b>'
                . ($p['compare_minor'] ? '<s>' . e(money($p['compare_minor'], $cur)) . '</s><em>' . e(self::save($p)) . '</em>' : '') . '</div>'
                . self::button($d, $ctx, 'block') . '</div></div></div>';
        } elseif (trim((string) ($d['button'] ?? '')) !== '') {
            $msgs .= '<div class="cm bot go">' . self::button($d, $ctx) . '</div>';
        } elseif (!empty($ctx['preview']) && (int) ($d['product'] ?? 0) === 0) {
            $msgs .= '<p class="pv-hint">Pick a product in this block\'s settings to show its card and price.</p>';
        }
        $todo = 0;
        foreach ((array) ($cfg['rules'] ?? []) as $r) {
            $todo += (int) ($r['u'] ?? 0);
        }
        $hint = !empty($ctx['preview']) && $todo ? '<p class="pv-hint">' . $todo . ($todo === 1 ? ' answer still has' : ' answers still have') . ' a [part to fill in], so '
            . ($todo === 1 ? 'it stays' : 'they stay') . ' off the live page until it\'s written.</p>' : '';
        $id = 'chat-q-' . preg_replace('/[^a-z0-9]/', '', (string) ($b['id'] ?? 'x'));
        $fine = trim((string) ($d['fine'] ?? ''));
        // With AI answers on, buyers are told, in the owner's words or ours (it can be reworded, not removed).
        $aiNote = !empty($cfg['ai']) ? (trim((string) (Ai::conf($ctx['store'])['note'] ?? '')) ?: $t('Some answers are written by AI and may be wrong.')) : '';
        $ph = trim((string) ($d['placeholder'] ?? '')) ?: $t('Type your question…');
        return '<div class="w chat-w">' . $hint . '<div class="chat' . ($full ? ' full' : '') . '" data-chat="' . e((string) json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '">'
            . '<div class="chat-top">' . $av . '<div class="chat-who"><b>' . e($name) . '</b><small>' . e(trim((string) ($d['status'] ?? '')) ?: $t('Automated replies')) . '</small></div>'
            . ($full ? '<button type="button" class="chat-all" data-chat-all hidden>' . e($t('See the whole page')) . '</button>' : '') . '</div>'
            . '<div class="chat-log" role="log" aria-label="' . e($t('Chat')) . '" tabindex="0">' . $msgs . '</div>'
            . '<form class="chat-in" hidden><label class="sr" for="' . $id . '">' . e($t('Your question')) . '</label>'
            . '<input id="' . $id . '" type="text" name="q" maxlength="300" autocomplete="off" enterkeyhint="send" placeholder="' . e($ph) . '">'
            . '<button type="submit" aria-label="' . e($t('Send')) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 12h14M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button></form>'
            . ($fine !== '' || $aiNote !== '' ? '<p class="chat-fine">' . ($aiNote !== '' ? '<span class="chat-ai">' . e($aiNote) . '</span>' . ($fine !== '' ? ' ' : '') : '') . ($fine !== '' ? self::inline($fine) : '') . '</p>' : '')
            . '</div></div>';
    }

    private static function rCta(array $d, array $ctx): string
    {
        return '<div class="w center cta">' . self::h2($d) . (($d['text'] ?? '') !== '' ? '<div class="prose">' . self::rich($d['text']) . '</div>' : '') . self::button($d, $ctx, 'lg') . self::note($d) . '</div>';
    }

    private static function rCountdown(array $d, array $ctx): string
    {
        $mode = ($d['mode'] ?? 'visitor') === 'date' ? 'date' : 'visitor';
        $end = '';
        if ($mode === 'date' && ($d['until'] ?? '') !== '') {
            try {
                $end = (string) (new \DateTimeImmutable((string) $d['until'], new \DateTimeZone($ctx['store']['timezone'] ?: 'UTC')))->getTimestamp();
            } catch (\Throwable) {
                $end = '';
            }
        }
        $mins = max(1, (int) ($d['minutes'] ?? 15));
        $cells = '';
        $start = $mode === 'visitor' ? ['h' => intdiv($mins, 60), 'm' => $mins % 60, 's' => 0] : ['h' => 0, 'm' => 0, 's' => 0];
        foreach (['h' => 'hours', 'm' => 'min', 's' => 'sec'] as $k => $l) {
            $cells .= '<span><b data-' . $k . '>' . sprintf('%02d', $start[$k]) . '</b><small>' . e(Lang::t($l, $ctx)) . '</small></span>';
        }
        return '<div class="w countdown' . (!empty($d['sticky']) ? ' sticky' : '') . '" data-countdown data-mode="' . $mode . '" data-end="' . e($end) . '" data-minutes="' . $mins . '" data-key="' . (int) ($ctx['step']['id'] ?? 0) . '">'
            . '<span class="lbl">' . e($d['label'] ?? 'Offer ends in') . '</span><span class="cells">' . $cells . '</span></div>';
    }

    /** Custom code: the admin's own HTML, as it is (only owners and admins can edit pages). */
    private static function rHtml(array $d, array $ctx): string
    {
        $code = (string) ($d['code'] ?? '');
        if (trim($code) === '') {
            return '';
        }
        if (!empty($ctx['preview'])) {
            // Scripts don't run in the editor's preview: a broken one could stop the editor.
            $code = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $code);
        } elseif (Demo::on()) {
            // The public demo runs nobody's code on a page others open.
            return '<div class="w code"><p class="demo-code">' . 'Custom code goes here. The public demo shows this note instead of running it.' . '</p></div>';
        }
        return ($d['frame'] ?? 'page') === 'none' ? $code : '<div class="w code">' . $code . '</div>';
    }

    /** Class names typed for a block: letters, digits, - and _, space-separated. */
    public static function classes(string $text): string
    {
        $out = [];
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $c) {
            if (preg_match('/^-?[a-z_][a-z0-9_-]{0,40}$/i', $c)) {
                $out[$c] = $c;
            }
        }
        return implode(' ', array_slice($out, 0, 8));
    }

    private static function rSpacer(array $d): string
    {
        return '<div class="w space s-' . e(in_array($d['size'] ?? 'm', ['s', 'm', 'l'], true) ? $d['size'] : 'm') . '">' . (!empty($d['line']) ? '<hr>' : '') . '</div>';
    }

    private static function rCheckout(array $d, array $ctx): string
    {
        return Checkout::form($d, $ctx);
    }

    private static function rOptin(array $d, array $ctx): string
    {
        $s = json_col($ctx['step']['settings'] ?? null);
        $phone = $s['phone'] ?? 'off';
        $action = site_path('_v/optin/' . (int) ($ctx['step']['id'] ?? 0));
        return '<div class="w text center">' . self::h2($d) . (($d['text'] ?? '') !== '' ? '<div class="prose">' . self::rich($d['text']) . '</div>' : '')
            . '<form class="optin" method="post" action="' . e($action) . '" data-busy data-msg-name="' . e(Lang::t('Enter your name.', $ctx)) . '" data-msg-email="' . e(Lang::t('Enter a valid email.', $ctx))
            . '" data-msg-phone="' . e(Lang::t('Enter your phone number.', $ctx)) . '">'
            . '<input type="hidden" name="v" value="' . (int) ($ctx['variant_id'] ?? 0) . '">'
            . '<label class="f"><span>' . e(Lang::t('Name', $ctx)) . '</span><input name="name" autocomplete="name" required maxlength="120"></label>'
            . '<label class="f"><span>' . e(Lang::t('Email', $ctx)) . '</span><input name="email" type="email" autocomplete="email" required maxlength="190"></label>'
            . ($phone !== 'off' ? '<label class="f"><span>' . e(Lang::t('Phone', $ctx)) . ($phone === 'optional' ? ' <i>(' . e(Lang::t('optional', $ctx)) . ')</i>' : '') . '</span><input name="phone" type="tel" autocomplete="tel" maxlength="40"' . ($phone === 'required' ? ' required' : '') . '></label>' : '')
            . '<div class="hp" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>'
            . '<button class="btn lg block" type="submit">' . e(($d['button'] ?? '') ?: Lang::t('Send it to me', $ctx)) . '</button>' . self::note($d) . '</form></div>';
    }

    private static function rAccept(array $d, array $ctx): string
    {
        $s = json_col($ctx['step']['settings'] ?? null);
        $p = $ctx['products'][(int) ($s['product'] ?? 0)] ?? null;
        $action = site_path('_v/offer/' . (int) ($ctx['step']['id'] ?? 0));
        $cur = $ctx['store']['currency'];
        $price = $p ? '<div class="price center"><b>' . e(money($p['price_minor'], $cur)) . '</b>' . ($p['compare_minor'] ? '<s>' . e(money($p['compare_minor'], $cur)) . '</s>' : '') . '</div>'
            : (!empty($ctx['preview']) ? '<p class="pv-hint">Pick the product to offer in this step\'s settings.</p>' : '');
        return '<div class="w text center accept">' . $price
            . '<form method="post" action="' . e($action) . '" data-busy><input type="hidden" name="v" value="' . (int) ($ctx['variant_id'] ?? 0) . '"><input type="hidden" name="answer" value="yes">'
            . '<button class="btn lg block pulse" type="submit">' . e(($d['yes'] ?? '') ?: Lang::t('Yes, add it to my order', $ctx)) . '</button></form>'
            . (($d['note'] ?? '') !== '' ? '<p class="note">' . e($d['note']) . '</p>' : '')
            . '<form method="post" action="' . e($action) . '"><input type="hidden" name="v" value="' . (int) ($ctx['variant_id'] ?? 0) . '"><input type="hidden" name="answer" value="no">'
            . '<button class="linkbtn" type="submit">' . e(($d['no'] ?? '') ?: Lang::t('No thanks', $ctx)) . '</button></form></div>';
    }

    private static function rReceipt(array $d, array $ctx): string
    {
        return '<div class="w text">' . self::h2($d) . (($d['text'] ?? '') !== '' ? '<div class="prose">' . self::rich($d['text']) . '</div>' : '')
            . Checkout::receipt($ctx) . '</div>';
    }

    // ---- Pieces --------------------------------------------------------------------------------

    private static function h2(array $d, string $fallback = ''): string
    {
        $h = trim((string) ($d['heading'] ?? '')) ?: $fallback;
        return $h !== '' ? '<h2>' . self::inline($h) . '</h2>' : '';
    }

    private static function eyebrow(array $d): string
    {
        return ($d['eyebrow'] ?? '') !== '' ? '<p class="eyebrow">' . e($d['eyebrow']) . '</p>' : '';
    }

    private static function note(array $d): string
    {
        return ($d['note'] ?? '') !== '' ? '<p class="note">' . self::inline($d['note']) . '</p>' : '';
    }

    private static function button(array $d, array $ctx, string $size = ''): string
    {
        $label = trim((string) ($d['button'] ?? ''));
        if ($label === '') {
            return '';
        }
        return '<a class="btn ' . $size . '" href="' . e(self::href((string) ($d['to'] ?? 'next'), $ctx)) . '">' . e($label)
            . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13m-5-5.5L18.5 12 13 17.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>';
    }

    /** Where a button goes: 'next', 'step:12', '#order', or a full https:// address. */
    public static function href(string $to, array $ctx): string
    {
        $to = trim($to);
        if ($to === '' || $to === 'next') {
            return $ctx['next_url'] ?? '#';
        }
        if (str_starts_with($to, '#')) {
            return '#' . preg_replace('/[^a-z0-9_-]/i', '', substr($to, 1));
        }
        if (preg_match('/^step:(\d+)$/', $to, $m)) {
            return $ctx['urls'][(int) $m[1]] ?? '#';
        }
        if (preg_match('#^(https?://|mailto:|tel:)#i', $to)) {
            return $to;
        }
        if (preg_match('#^(wa\.me/|https?://wa\.me/)#i', $to)) {
            return 'https://' . preg_replace('#^https?://#', '', $to);
        }
        return '#';
    }

    public static function img(string $path, string $alt, int $width, bool $eager = false): string
    {
        if ($path === '') {
            return '';
        }
        $alt = trim(html_entity_decode(strip_tags(self::inline($alt)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $row = preg_match('#^https?://#', $path) ? null : Media::row($path);
        $size = $row && $row['width'] ? ' width="' . (int) $row['width'] . '" height="' . (int) $row['height'] . '"' : '';
        $set = Media::srcset($path);
        return '<img src="' . e(Media::url($path, $width)) . '"' . ($set ? ' srcset="' . e($set) . '" sizes="(max-width: 700px) 100vw, ' . $width . 'px"' : '')
            . $size . ' alt="' . e($alt) . '"' . ($eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"') . '>';
    }

    /** "Save 29%" for a product with a "was" price. */
    public static function save(array $p): string
    {
        $c = (int) $p['compare_minor'];
        return $c > 0 ? 'Save ' . (int) round(100 * ($c - (int) $p['price_minor']) / $c) . '%' : '';
    }

    /** YouTube / Vimeo link to [embed url, poster]. */
    public static function embed(string $url): ?array
    {
        if (preg_match('#(?:youtu\.be/|youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([\w-]{11})#', $url, $m)) {
            return ['https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0&playsinline=1', 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg'];
        }
        if (preg_match('#vimeo\.com/(?:video/)?(\d+)#', $url, $m)) {
            return ['https://player.vimeo.com/video/' . $m[1] . '?autoplay=1', null];
        }
        return null;
    }

    /** Text with **bold**, *italic*, [links](https://..), "- " lists and paragraphs, made safe. */
    public static function rich(string $text): string
    {
        $text = str_replace("\r", '', trim($text));
        if ($text === '') {
            return '';
        }
        $out = '';
        foreach (preg_split("/\n{2,}/", $text) as $para) {
            $lines = explode("\n", $para);
            if (count(array_filter($lines, fn($l) => preg_match('/^\s*[-•✓]\s+/u', $l))) === count($lines)) {
                $out .= '<ul>' . implode('', array_map(fn($l) => '<li>' . self::inline(preg_replace('/^\s*[-•✓]\s+/u', '', $l)) . '</li>', $lines)) . '</ul>';
            } else {
                $out .= '<p>' . implode('<br>', array_map([self::class, 'inline'], $lines)) . '</p>';
            }
        }
        return $out;
    }

    public static function inline(string $text): string
    {
        $s = e($text);
        $s = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
        $s = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/u', '<em>$1</em>', $s);
        $s = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+|#[\w-]+)\)/u', fn($m) => '<a href="' . $m[2] . '">' . $m[1] . '</a>', $s);
        $s = preg_replace('/==(.+?)==/u', '<mark>$1</mark>', $s);
        return $s;
    }

    /** A new block id. */
    public static function newId(): string
    {
        return substr(strtolower(token(6)), 0, 7);
    }
}
