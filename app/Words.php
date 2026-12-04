<?php
// Every word a buyer reads that isn't typed into a page block: order form labels, messages,
// thank-you texts, emails. Each one comes in the store's language, and each store can replace any
// of them with its own words (Settings > Wording). Placeholders in {braces} are filled in.

declare(strict_types=1);

namespace Venturi;

final class Words
{
    /** Texts with a key (emails, page parts): key => [default in English, where it shows, placeholders]. */
    public const KEYS = [
        'email.receipt.subject'  => ['Your order #{order} from {store}', 'Receipt email: subject', '{order} {store} {name}'],
        'email.receipt.title'    => ['Thank you, {name}', 'Receipt email: title', '{name} {order}'],
        'email.receipt.intro'    => ['We have your order. Here are the details.', 'Receipt email: first line', ''],
        'email.receipt.awaiting' => ['Your order is placed. Here is how to pay for it.', 'Receipt email: first line when payment is still to come', ''],
        'email.receipt.outro'    => ['Questions? Reply to this email and we will help.', 'Receipt email: last line', ''],
        'email.optin.subject'    => ['Here it is, {name}', 'Lead form email: subject (only sent when the step has a message)', '{name} {store}'],
        'page.wait.title'        => ['Confirming your payment', 'Payment check page: title', ''],
        'page.wait.text'         => ['This takes a few seconds. Please keep this page open.', 'Payment check page: text', ''],
        'page.wait.slow'         => ['Your bank is taking longer than usual. We will email you as soon as the payment is confirmed.', 'Payment check page: after a minute', ''],
        'whatsapp.order'         => ['Hi {name}, this is {store} about your order #{order} ({total}).', 'WhatsApp message to a buyer, started from Studio > Orders', '{name} {order} {store} {total}'],
        'whatsapp.contact'       => ['Hi {name}, this is {store}.', 'WhatsApp message to a contact, started from Studio > Contacts', '{name} {store}'],
        'whatsapp.unfinished'    => ['Hi {name}, this is {store}. Your order #{order} ({total}) didn\'t go through. Can we help you finish it?', 'WhatsApp message to a buyer who didn\'t finish paying', '{name} {order} {store} {total}'],
    ];

    /** A keyed text for a store, with {placeholders} filled in. */
    public static function get(array $store, string $key, array $vars = []): string
    {
        $text = trim((string) (self::overrides($store)[$key] ?? ''));
        if ($text === '') {
            $text = Lang::t(self::KEYS[$key][0] ?? $key, (string) ($store['locale'] ?? 'en'));
        }
        return self::fill($text, $vars);
    }

    public static function fill(string $text, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{' . $k . '}'] = (string) $v;
        }
        return strtr($text, $map);
    }

    /** The store's own words: English phrase or key => its text. */
    public static function overrides(?array $store): array
    {
        if (!$store) {
            return [];
        }
        $settings = is_array($store['settings'] ?? null) ? $store['settings'] : json_col($store['settings'] ?? null);
        return is_array($settings['words'] ?? null) ? $settings['words'] : [];
    }

    /**
     * Everything that can be reworded, grouped for Settings > Wording:
     * [group => [[key, default in the store's language, where it shows], ...]].
     */
    public static function catalogue(string $lang): array
    {
        $groups = [];
        foreach (Lang::phrases() as [$phrase, $group]) {
            $groups[$group][] = [$phrase, Lang::t($phrase, $lang), ''];
        }
        foreach (self::KEYS as $key => [$default, $where, $vars]) {
            $group = match (explode('.', $key)[0]) { 'email' => 'Emails', 'whatsapp' => 'WhatsApp messages', default => 'Payment check page' };
            $groups[$group][] = [$key, Lang::t($default, $lang), $where . ($vars !== '' ? ' · can use ' . $vars : '')];
        }
        return $groups;
    }
}
