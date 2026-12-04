<?php
// A round WhatsApp button in a corner of published pages. A buyer with a question taps it and a chat
// with the store opens (wa.me), with a first message already typed. Each store sets its own number
// (or uses the one in Settings > Store), message, label, corner and pages.
//
// Plain HTML and CSS, no script: pages stay fast and the security policy needs nothing new. The
// button is written into pages when they're published, and saving the settings publishes them again.

declare(strict_types=1);

namespace Pkg\Whatsapp;

use Venturi\Blocks;
use Venturi\Countries;
use Venturi\Db;

final class Module extends \Venturi\Module
{
    /** The first message, in the store's language. {store} is its name, {page} the page's title. */
    private const MESSAGES = [
        'en' => 'Hi {store}! I have a question about: {page}',
        'ms' => 'Hai {store}! Saya ada soalan tentang: {page}',
        'id' => 'Halo {store}! Saya mau tanya tentang: {page}',
        'es' => '¡Hola, {store}! Tengo una pregunta sobre: {page}',
        'pt' => 'Olá, {store}! Tenho uma dúvida sobre: {page}',
        'fr' => 'Bonjour {store} ! J\'ai une question à propos de : {page}',
        'de' => 'Hallo {store}! Ich habe eine Frage zu: {page}',
    ];

    /** What screen readers say for the button when it has no label. */
    private const NAMES = [
        'en' => 'Chat with us on WhatsApp',
        'ms' => 'Sembang dengan kami di WhatsApp',
        'id' => 'Chat dengan kami di WhatsApp',
        'es' => 'Escríbenos por WhatsApp',
        'pt' => 'Fale conosco no WhatsApp',
        'fr' => 'Écrivez-nous sur WhatsApp',
        'de' => 'Schreiben Sie uns auf WhatsApp',
    ];

    /** An example label, in the store's language (only a placeholder: no label unless one is typed). */
    private const LABELS = [
        'en' => 'Questions? Chat with us', 'ms' => 'Ada soalan? Sembang dengan kami', 'id' => 'Ada pertanyaan? Chat kami',
        'es' => '¿Dudas? Escríbenos', 'pt' => 'Dúvidas? Fale conosco', 'fr' => 'Une question ? Écrivez-nous', 'de' => 'Fragen? Schreiben Sie uns',
    ];

    /** A chat bubble with a phone in it, drawn for Venturi (not WhatsApp's logo). */
    private const GLYPH = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        . '<path d="M12 3.3a8.7 8.7 0 0 0-7.5 13.1L3.3 20.7l4.4-1.2A8.7 8.7 0 1 0 12 3.3z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>'
        . '<path d="M9.1 7.9c.3 0 .5.2.6.4l.7 1.6c.1.3 0 .6-.2.8l-.6.6c.6 1.2 1.6 2.2 2.8 2.8l.6-.6c.2-.2.5-.3.8-.2l1.6.7c.3.1.4.3.4.6v1c0 .6-.5 1.1-1.1 1.1A7.2 7.2 0 0 1 8 9.1c0-.6.5-1.2 1.1-1.2z" fill="currentColor"/>'
        . '</svg>';

    /**
     * The button's look. The label uses the page theme's own colours, so it reads well on light and
     * dark themes alike; the footer gets room at the bottom so the button never hides its last line.
     */
    private const STYLE = '<style id="vt-wa-css">'
        . '.vt-wa{position:fixed;z-index:90;bottom:calc(18px + env(safe-area-inset-bottom,0px));right:calc(18px + env(safe-area-inset-right,0px));display:flex;align-items:center;gap:10px;'
        . 'max-width:calc(100vw - 36px);text-decoration:none;-webkit-tap-highlight-color:transparent;animation:vt-wa-in .4s cubic-bezier(.2,.9,.3,1.15) .6s both}'
        . '.vt-wa.l{right:auto;left:calc(18px + env(safe-area-inset-left,0px));flex-direction:row-reverse}'
        . '.vt-wa-ic{flex:none;display:grid;place-items:center;width:60px;height:60px;border-radius:50%;background:#25d366;color:#fff;'
        . 'box-shadow:0 10px 24px -8px rgba(0,0,0,.42),0 2px 6px rgba(0,0,0,.16);transition:transform .2s ease,box-shadow .2s ease}'
        . '.vt-wa .vt-wa-ic svg{display:block;width:34px;height:34px;max-width:none}'
        . '.vt-wa-lb{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding:10px 16px;border-radius:999px;background:var(--bg,#fff);color:var(--text,#15161a);'
        . 'border:1px solid var(--line,rgba(17,18,22,.12));box-shadow:0 10px 24px -12px rgba(0,0,0,.4);font:650 15px/1.25 var(--font,system-ui,sans-serif)}'
        . '.vt-wa:hover .vt-wa-ic{transform:translateY(-2px) scale(1.04);box-shadow:0 14px 28px -10px rgba(0,0,0,.45),0 2px 6px rgba(0,0,0,.16)}'
        . '.vt-wa:focus{outline:0}.vt-wa:focus-visible .vt-wa-ic{outline:3px solid var(--text,#15161a);outline-offset:3px}'
        . '.foot{padding-bottom:calc(104px + env(safe-area-inset-bottom,0px))}'
        . '@keyframes vt-wa-in{from{opacity:0;transform:translateY(14px) scale(.9)}}'
        . '@media (max-width:760px){.vt-wa{bottom:calc(14px + env(safe-area-inset-bottom,0px));right:calc(14px + env(safe-area-inset-right,0px));max-width:calc(100vw - 28px)}'
        . '.vt-wa.l{left:calc(14px + env(safe-area-inset-left,0px))}.vt-wa-ic{width:56px;height:56px}.vt-wa .vt-wa-ic svg{width:31px;height:31px}'
        . '.vt-wa-lb{font-size:14px;padding:9px 14px}.k-checkout .vt-wa-lb{display:none}.k-checkout .vt-wa-ic{width:48px;height:48px}.k-checkout .vt-wa .vt-wa-ic svg{width:27px;height:27px}}'
        . '@media (prefers-reduced-motion:reduce){.vt-wa{animation:none}.vt-wa-ic{transition:none}.vt-wa:hover .vt-wa-ic{transform:none}}'
        . '@media print{.vt-wa{display:none}}'
        . '</style>';

    public function fields(): array
    {
        // In Studio, show the store's own number and language; on buyer pages this runs without a session.
        $store = PHP_SAPI !== 'cli' && str_starts_with(path(), '/studio') ? current_store() : null;
        $own = $store ? Countries::intl((string) ($store['settings']['whatsapp'] ?? ''), (string) $store['country']) : '';
        $loc = self::lang($store);
        return [
            ['key' => 'number', 'label' => 'WhatsApp number', 'type' => 'text', 'placeholder' => $own !== '' ? '+' . $own : '+60 12 345 6789',
                'help' => $own !== ''
                    ? 'With the country code. Leave it empty to use the store\'s number from Settings › Store (+' . $own . ').'
                    : 'With the country code. Or leave it empty and add the store\'s number in Settings › Store.'],
            ['key' => 'message', 'label' => 'First message', 'type' => 'textarea', 'placeholder' => self::MESSAGES[$loc],
                'help' => 'Already typed in when the chat opens; the buyer can change it before sending. {page} is the page\'s title and {store} the store\'s name. Leave it empty for the one shown, in the store\'s language.'],
            ['key' => 'button_text', 'label' => 'Text beside the button', 'type' => 'text', 'placeholder' => self::LABELS[$loc],
                'help' => 'A few words in a bubble next to the button. Leave it empty for the round button alone.'],
            ['key' => 'position', 'label' => 'Corner', 'type' => 'select', 'required' => true, 'default' => 'right',
                'options' => ['right' => 'Bottom right', 'left' => 'Bottom left']],
            ['key' => 'show', 'label' => 'Show it on', 'type' => 'select', 'required' => true, 'default' => 'most',
                'options' => ['most' => 'Every page but order forms and thank-you pages', 'all' => 'Every page', 'sales' => 'Only sales and landing pages'],
                'help' => 'Order forms sell more without it: nothing to tap between the buyer and the button that places the order.'],
        ];
    }

    public function ready(): ?string
    {
        $store = PHP_SAPI === 'cli' ? null : current_store();
        if (!$store) {
            return null;
        }
        if (trim($this->setting('number', '', $store)) === '' && trim((string) ($store['settings']['whatsapp'] ?? '')) === '') {
            return 'Add a WhatsApp number: here, or for the whole store in Settings › Store.';
        }
        return $this->number($store) === '' ? 'The WhatsApp number doesn\'t look right. Write it with the country code, like +60 12 345 6789.' : null;
    }

    public function boot(): void
    {
        $this->on('page.head', fn(string $html, array $page) => $html . ($this->shows($page) ? self::STYLE : ''));
        $this->on('page.body_end', fn(string $html, array $page) => $html . $this->button($page));
    }

    /** The button for a page, or '' where it doesn't show. */
    private function button(array $page): string
    {
        if (!$this->shows($page)) {
            return '';
        }
        $store = $page['store'];
        $loc = self::lang($store);
        $msg = trim($this->setting('message', '', $store));
        $msg = $msg !== '' ? $msg : self::MESSAGES[$loc];
        if (str_contains($msg, '{page}')) {
            $msg = str_replace('{page}', self::title($page), $msg);
        }
        $msg = mb_substr(str_replace('{store}', (string) $store['name'], $msg), 0, 1000);
        $href = 'https://wa.me/' . $this->number($store) . ($msg !== '' ? '?text=' . rawurlencode($msg) : '');
        $label = mb_substr(trim($this->setting('button_text', '', $store)), 0, 60);
        $left = $this->setting('position', 'right', $store) === 'left';
        return '<a class="vt-wa' . ($left ? ' l' : '') . '" href="' . e($href) . '" target="_blank" rel="noopener" aria-label="'
            . e($label !== '' ? $label . ' (WhatsApp)' : self::NAMES[$loc]) . '">'
            . ($label !== '' ? '<span class="vt-wa-lb">' . e($label) . '</span>' : '')
            . '<span class="vt-wa-ic">' . self::GLYPH . '</span></a>';
    }

    /** True when the button goes on this page: live (not the editor's preview), a page kind it's set for, and a number to call. */
    private function shows(array $page): bool
    {
        if (!empty($page['preview']) || empty($page['store'])) {
            return false;
        }
        $kind = (string) ($page['step']['kind'] ?? '');
        $on = match ($this->setting('show', 'most', $page['store'])) {
            'all' => true,
            'sales' => in_array($kind, ['sales', 'landing'], true),
            default => !in_array($kind, ['checkout', 'thankyou'], true),
        };
        return $on && $this->number($page['store']) !== '';
    }

    /** The number as international digits for wa.me ("60123456789"), or '' when there's none that works. */
    private function number(array $store): string
    {
        $own = trim($this->setting('number', '', $store));
        $raw = $own !== '' ? $own : (string) ($store['settings']['whatsapp'] ?? '');
        $digits = Countries::intl($raw, (string) ($store['country'] ?? ''));
        return strlen($digits) >= 7 && strlen($digits) <= 15 ? $digits : '';
    }

    /** The page's title as buyers see it in the browser tab (the same choice the publisher makes). */
    private static function title(array $page): string
    {
        if (isset($page['title']) && trim((string) $page['title']) !== '') {
            return trim((string) $page['title']);
        }
        $doc = json_col((string) Db::value('SELECT published_doc FROM variants WHERE id = ?', [(int) ($page['variant_id'] ?? 0)]));
        $t = trim((string) ($doc['meta']['title'] ?? ''));
        if ($t === '') {
            foreach ((array) ($doc['blocks'] ?? []) as $b) {
                if (trim((string) ($b['d']['heading'] ?? '')) !== '') {
                    $t = (string) $b['d']['heading'];
                    break;
                }
            }
        }
        if ($t === '') {
            return (string) ($page['step']['name'] ?? '');
        }
        return trim(html_entity_decode(strip_tags(Blocks::inline($t)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** The store's language when there's wording for it, else English. */
    private static function lang(?array $store): string
    {
        $loc = (string) ($store['locale'] ?? 'en');
        return isset(self::MESSAGES[$loc]) ? $loc : 'en';
    }
}
