<?php
// Every word a buyer reads that isn't typed into a page block: order form labels, messages,
// thank-you texts, emails. Each one comes in the store's language, and each store can replace any
// of them with its own words (Settings > Wording). Placeholders in {braces} are filled in.

declare(strict_types=1);

namespace Venturi;

final class Words
{
    /**
     * Texts with a key (emails, page parts): key => [default in English, where it shows, placeholders,
     * and the package they belong to: listed in Settings › Wording only while it's on].
     */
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
        'whatsapp.unfinished'    => ['Hi {name}, this is {store}. Your order #{order} ({total}) didn\'t go through. You can finish it here: {link}', 'WhatsApp message to a buyer who didn\'t finish paying ({link} opens their order, ready to pay)', '{name} {order} {store} {total} {link}'],
        'whatsapp.confirm'       => ['Hi {name}, this is {store}. Please confirm your order #{order} ({total}, cash on delivery) so we can send it: {link}', 'WhatsApp message asking a cash-on-delivery buyer to confirm their order ({link} opens it, with Confirm and Cancel)', '{name} {order} {store} {total} {link}'],
        'email.reminder.subject' => ['Your order from {store} is waiting', 'Unfinished order email: subject of the first one', '{name} {order} {store} {total}', 'recovery'],
        'email.reminder.subject2' => ['Still thinking it over, {name}?', 'Unfinished order email: subject of the second one', '{name} {order} {store} {total}', 'recovery'],
        'email.reminder.title'   => ['Your order is waiting, {name}', 'Unfinished order email: title', '{name} {order}', 'recovery'],
        'email.reminder.text'    => ['You didn\'t finish paying for order #{order} ({total}). It\'s saved: one tap and it\'s yours.', 'Unfinished order email: text', '{name} {order} {store} {total}', 'recovery'],
        'email.reminder.code'    => ['Use the code {code} to save {discount}. It\'s already applied when you tap the button.', 'Unfinished order email: the discount line (only when it offers a code)', '{code} {discount}', 'recovery'],
        'email.reminder.button'  => ['Finish my order', 'Unfinished order email: button', '', 'recovery'],
        'email.confirm.text'     => ['Please confirm your order so we can send it.', 'Order email for cash on delivery: asking to confirm (when Payments › Cash on delivery asks for it)', ''],
        'email.confirm.button'   => ['Confirm my order', 'Order email for cash on delivery: the Confirm button', ''],
        'email.aff.welcome.subject' => ['Your affiliate link for {store}', 'Affiliate email: subject of the welcome (sent with their link once they can share it)', '{name} {store}', 'affiliates'],
        'email.aff.welcome.title' => ['Welcome, {name}', 'Affiliate email: title of the welcome', '{name} {store}', 'affiliates'],
        'email.aff.welcome.text' => ['Your affiliate page has your link, your sales and what you\'ve earned. Keep this email: the button opens it.', 'Affiliate email: text of the welcome', '{name} {store}', 'affiliates'],
        'email.aff.welcome.button' => ['Open my affiliate page', 'Affiliate emails: the button to their page', '', 'affiliates'],
        'email.aff.sale.subject' => ['You made a sale: {commission}', 'Affiliate email about a sale from their link: subject and title', '{name} {commission} {total} {store}', 'affiliates'],
        'email.aff.sale.text' => ['A sale of {total} came from your link. Your commission of {commission} is approved once the order is paid and its return time is over.', 'Affiliate email about a sale from their link: text', '{name} {commission} {total} {store}', 'affiliates'],
        'email.shipped.subject' => ['Your order #{order} is on its way', 'Tracking email: subject (sent once the parcel is booked, or picked up)', '{name} {order} {store} {courier} {tracking}', 'couriers'],
        'email.shipped.title' => ['It\'s on its way, {name}', 'Tracking email: title', '{name} {order} {courier}', 'couriers'],
        'email.shipped.text' => ['Your order #{order} is with {courier}. Your tracking number is {tracking}.', 'Tracking email: text', '{name} {order} {store} {courier} {tracking}', 'couriers'],
        'email.shipped.button' => ['Track my parcel', 'Tracking email: button', '', 'couriers'],
        'whatsapp.shipped' => ['Hi {name}, this is {store}. Your order #{order} is on its way with {courier}. Tracking number: {tracking}. Follow it here: {link}', 'WhatsApp message with the tracking, from the Courier card on an order in Studio', '{name} {order} {store} {courier} {tracking} {link}', 'couriers'],
        'email.sub.due.subject' => ['Your {product} renews on {date}', 'Subscription email before a payment that\'s paid by link: subject', '{name} {product} {amount} {date} {store}'],
        'email.sub.due.text' => ['{product} renews on {date} for {amount}. Pay with the button below to keep it without a break.', 'Subscription email before a payment that\'s paid by link: text', '{name} {product} {amount} {date} {store}'],
        'email.sub.late.subject' => ['Your payment for {product} is due', 'Subscription email when a payment by link is due or late: subject', '{name} {product} {amount} {date} {end} {store}'],
        'email.sub.late.text' => ['Your payment of {amount} for {product} is due. Pay by {end} to keep it.', 'Subscription email when a payment by link is due or late: text ({end}: the last day before it ends)', '{name} {product} {amount} {date} {end} {store}'],
        'email.sub.failed.subject' => ['Your payment for {product} didn\'t go through', 'Subscription email when the saved card was declined: subject', '{name} {product} {amount} {date} {end} {store}'],
        'email.sub.failed.text' => ['We tried to take {amount} for {product} and it didn\'t go through. Pay with the button below by {end} to keep it.', 'Subscription email when the saved card was declined: text', '{name} {product} {amount} {date} {end} {store}'],
        'email.sub.pay.button' => ['Pay now', 'Subscription emails: the button to pay', ''],
        'email.sub.cancelled.subject' => ['Your {product} is cancelled', 'Subscription email when it\'s cancelled: subject', '{name} {product} {date} {store}'],
        'email.sub.cancelled.text' => ['Your {product} is cancelled. You keep it until {date}, and no more payments are taken.', 'Subscription email when it\'s cancelled for the end of what\'s paid for: text', '{name} {product} {date} {store}'],
        'email.sub.cancelled.now' => ['Your {product} is cancelled and has ended. No more payments are taken.', 'Subscription email when it\'s cancelled at once: text', '{name} {product} {store}'],
        'email.sub.ended.subject' => ['Your {product} has ended', 'Subscription email when it ends unpaid: subject', '{name} {product} {store}'],
        'email.sub.ended.text' => ['We didn\'t receive the payment for {product}, so it has ended. You\'re welcome back any time.', 'Subscription email when it ends unpaid: text', '{name} {product} {store}'],
        'email.sub.manage.button' => ['Manage my subscription', 'Subscription emails: the link to the buyer\'s subscription page', ''],
        'email.login.subject' => ['Your sign-in link for {store}', 'Sign-in email (buyers\' account and members-only pages): subject', '{name} {store}'],
        'email.login.text' => ['Tap the button to see your purchases and subscriptions. The link works once, for 30 minutes.', 'Sign-in email: text', '{name} {store}'],
        'email.login.button' => ['Sign in', 'Sign-in email: button', ''],
        'email.login.ignore' => ['Didn\'t ask for it? Ignore this email: nobody can sign in without it.', 'Sign-in email: last line', '{name} {store}'],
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
            if (isset(Lang::GROUP_PACKAGE[$group]) && !Packages::on(Lang::GROUP_PACKAGE[$group])) {
                continue; // a module's pages show once it's on
            }
            $groups[$group][] = [$phrase, Lang::t($phrase, $lang), ''];
        }
        foreach (self::KEYS as $key => $k) {
            [$default, $where, $vars] = $k;
            if (isset($k[3]) && !Packages::on($k[3])) {
                continue; // a module's texts show once it's on
            }
            $group = match (explode('.', $key)[0]) { 'email' => 'Emails', 'whatsapp' => 'WhatsApp messages', default => 'Payment check page' };
            $groups[$group][] = [$key, Lang::t($default, $lang), $where . ($vars !== '' ? ' · can use ' . $vars : '')];
        }
        return $groups;
    }
}
