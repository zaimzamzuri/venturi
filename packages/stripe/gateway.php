<?php
// Stripe: the buyer pays on Stripe Checkout, Stripe's own hosted payment page (cards, wallets and
// the other methods turned on in the Stripe Dashboard), or right on the order form, in Stripe's
// Payment Element (form.js), when the owner picks that. A return or a webhook counts only after the
// Checkout Session or PaymentIntent is read back from Stripe's API with the secret key. When one-click
// upsells follow, the card is saved on a Stripe customer and chargeSaved() charges it again
// off-session. Refunds go through the Refunds API. README.md lists the Stripe docs this follows.

declare(strict_types=1);

namespace Pkg\Stripe;

final class Gateway extends \Venturi\PaymentGateway
{
    private const API = 'https://api.stripe.com/v1';

    /** The API version this code was written against (docs.stripe.com/api/versioning). */
    private const VERSION = '2026-11-18.endive';

    /** Seconds a webhook signature stays good: the 5 minutes Stripe's own libraries use. */
    private const TOLERANCE = 300;

    /** Sent in whole units, "the charge and the amount are the same" (docs.stripe.com/currencies#zero-decimal). */
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /** Three-decimal currencies Stripe charges in. */
    private const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    /**
     * Special cases: whole units only, but written with two decimals that are always 00 ("to charge
     * 5 ISK, provide an amount value of 500"; the same for UGX). UGX also appears in Stripe's
     * zero-decimal list; the special-case rule is the specific one, so it wins here.
     */
    private const WHOLE_IN_CENTS = ['ISK', 'UGX'];

    /** Languages Stripe Checkout and Stripe's form fields can show (the locale parameter). */
    private const LOCALES = ['bg', 'cs', 'da', 'de', 'el', 'en', 'en-GB', 'es', 'es-419', 'et', 'fi', 'fil', 'fr', 'fr-CA', 'hr', 'hu', 'id',
        'it', 'ja', 'ko', 'lt', 'lv', 'ms', 'mt', 'nb', 'nl', 'pl', 'pt', 'pt-BR', 'ro', 'ru', 'sk', 'sl', 'sv', 'th', 'tr', 'vi', 'zh', 'zh-HK', 'zh-TW'];

    /**
     * Ways to pay the admin can turn off. Most are Stripe payment method types, left out with
     * excluded_payment_method_types; Link isn't a type (wallet_options hides it), and Apple Pay and
     * Google Pay ride on Card (only a payment method configuration hides them). Stripe still only
     * shows a way that is on in the Dashboard and takes the order's currency. 'more': under "More ways".
     */
    private const WAYS = [
        'card' => ['label' => 'Card', 'help' => 'Visa, Mastercard, American Express and more', 'buyer' => 'Card'],
        'apple_pay' => ['label' => 'Apple Pay', 'help' => 'iPhone, iPad and Safari on a Mac. Works through Card.', 'buyer' => 'Apple Pay'],
        'google_pay' => ['label' => 'Google Pay', 'help' => 'Android phones and Chrome. Works through Card.', 'buyer' => 'Google Pay'],
        'link' => ['label' => 'Link', 'help' => 'Stripe\'s saved details for paying in one tap. On your order form it adds a "save my information" box under the card fields', 'buyer' => 'Link'],
        'paypal' => ['label' => 'PayPal', 'help' => 'Europe and the UK', 'buyer' => 'PayPal'],
        'klarna' => ['label' => 'Klarna', 'help' => 'Pay later or in parts', 'buyer' => 'Klarna'],
        'fpx' => ['label' => 'FPX', 'help' => 'Online banking in Malaysia', 'buyer' => 'FPX'],
        'grabpay' => ['label' => 'GrabPay', 'help' => 'Malaysia and Singapore', 'buyer' => 'GrabPay'],
        'alipay' => ['label' => 'Alipay', 'help' => 'Buyers from China', 'buyer' => 'Alipay'],
        'wechat_pay' => ['label' => 'WeChat Pay', 'help' => 'Buyers from China', 'buyer' => 'WeChat Pay'],
        'paynow' => ['label' => 'PayNow', 'help' => 'Singapore', 'buyer' => 'PayNow', 'more' => true],
        'promptpay' => ['label' => 'PromptPay', 'help' => 'Thailand', 'buyer' => 'PromptPay', 'more' => true],
        'ideal' => ['label' => 'iDEAL', 'help' => 'The Netherlands', 'buyer' => 'iDEAL', 'more' => true],
        'bancontact' => ['label' => 'Bancontact', 'help' => 'Belgium', 'buyer' => 'Bancontact', 'more' => true],
        'eps' => ['label' => 'EPS', 'help' => 'Austria', 'buyer' => 'EPS', 'more' => true],
        'p24' => ['label' => 'Przelewy24', 'help' => 'Poland', 'buyer' => 'Przelewy24', 'more' => true],
        'blik' => ['label' => 'BLIK', 'help' => 'Poland', 'buyer' => 'BLIK', 'more' => true],
        'twint' => ['label' => 'TWINT', 'help' => 'Switzerland', 'buyer' => 'TWINT', 'more' => true],
        'mobilepay' => ['label' => 'MobilePay', 'help' => 'Denmark and Finland', 'buyer' => 'MobilePay', 'more' => true],
        'swish' => ['label' => 'Swish', 'help' => 'Sweden', 'buyer' => 'Swish', 'more' => true],
        'bizum' => ['label' => 'Bizum', 'help' => 'Spain', 'buyer' => 'Bizum', 'more' => true],
        'multibanco' => ['label' => 'Multibanco', 'help' => 'Portugal', 'buyer' => 'Multibanco', 'more' => true],
        'mb_way' => ['label' => 'MB WAY', 'help' => 'Portugal', 'buyer' => 'MB WAY', 'more' => true],
        'satispay' => ['label' => 'Satispay', 'help' => 'Italy and nearby', 'buyer' => 'Satispay', 'more' => true],
        'sepa_debit' => ['label' => 'SEPA Direct Debit', 'help' => 'Euro bank accounts', 'buyer' => 'SEPA Direct Debit', 'more' => true],
        'afterpay_clearpay' => ['label' => 'Afterpay / Clearpay', 'help' => 'Pay in four', 'buyer' => 'Afterpay', 'more' => true],
        'affirm' => ['label' => 'Affirm', 'help' => 'Pay over time, US and Canada', 'buyer' => 'Affirm', 'more' => true],
        'zip' => ['label' => 'Zip', 'help' => 'Pay later', 'buyer' => 'Zip', 'more' => true],
        'revolut_pay' => ['label' => 'Revolut Pay', 'help' => 'Revolut app users', 'buyer' => 'Revolut Pay', 'more' => true],
        'amazon_pay' => ['label' => 'Amazon Pay', 'help' => 'Pay with an Amazon account', 'buyer' => 'Amazon Pay', 'more' => true],
        'cashapp' => ['label' => 'Cash App Pay', 'help' => 'United States', 'buyer' => 'Cash App Pay', 'more' => true],
        'us_bank_account' => ['label' => 'ACH Direct Debit', 'help' => 'US bank accounts', 'buyer' => 'Bank account', 'more' => true],
        'pix' => ['label' => 'Pix', 'help' => 'Brazil', 'buyer' => 'Pix', 'more' => true],
        'boleto' => ['label' => 'Boleto', 'help' => 'Brazil', 'buyer' => 'Boleto', 'more' => true],
        'oxxo' => ['label' => 'OXXO', 'help' => 'Mexico', 'buyer' => 'OXXO', 'more' => true],
        'konbini' => ['label' => 'Konbini', 'help' => 'Japan', 'buyer' => 'Konbini', 'more' => true],
        'paypay' => ['label' => 'PayPay', 'help' => 'Japan', 'buyer' => 'PayPay', 'more' => true],
        'upi' => ['label' => 'UPI', 'help' => 'India', 'buyer' => 'UPI', 'more' => true],
        'kr_card' => ['label' => 'Korean cards', 'help' => 'South Korea', 'buyer' => 'Card', 'more' => true],
        'kakao_pay' => ['label' => 'Kakao Pay', 'help' => 'South Korea', 'buyer' => 'Kakao Pay', 'more' => true],
        'naver_pay' => ['label' => 'Naver Pay', 'help' => 'South Korea', 'buyer' => 'Naver Pay', 'more' => true],
    ];

    /** Ways that aren't payment method types of their own. */
    private const WALLETS = ['apple_pay', 'google_pay', 'link'];

    /** What an order form with Stripe's fields may load (docs.stripe.com/security/guide#content-security-policy). */
    private const PAGE_LOADS = [
        'script' => ['https://js.stripe.com', 'https://*.js.stripe.com'],
        'frame' => ['https://js.stripe.com', 'https://*.js.stripe.com', 'https://hooks.stripe.com'],
        'connect' => ['https://api.stripe.com'],
    ];

    /** Webhook events for payments made on the order form (Checkout's own are checkout.session.*). */
    private const FORM_EVENTS = ['payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.canceled'];

    public function fields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk_live_...',
                'help' => 'Stripe Dashboard › Developers › API keys. With Test mode on, paste the test key (sk_test_...) instead.'],
            ['key' => 'where', 'label' => 'Where buyers pay', 'type' => 'select', 'default' => 'page',
                'options' => ['page' => 'On Stripe\'s page', 'form' => 'Right on your order form'],
                'help' => 'On Stripe\'s page: the button takes buyers to Stripe, then back to you. Nothing of Stripe\'s runs on your page, so it stays light. '
                    . 'On your order form: the card fields show right there, and buyers never leave your page. The fields are Stripe\'s own, so card numbers still never reach your site. '
                    . 'They are heavy (about 2.3 MB the first time), so they load last, once a buyer gets near them.'],
            ['key' => 'publishable_key', 'label' => 'Publishable key', 'type' => 'text', 'optional' => false, 'when' => 'where=form', 'placeholder' => 'pk_live_...',
                'help' => 'It sits right above the secret key in Stripe. This one is public: your order forms carry it. With Test mode on, paste pk_test_... instead.'],
            ['key' => 'layout', 'label' => 'Show the ways to pay', 'type' => 'select', 'when' => 'where=form', 'default' => 'tabs',
                'options' => ['tabs' => 'Side by side', 'list' => 'In a list']],
            ['key' => 'webhook_secret', 'label' => 'Webhook signing secret', 'type' => 'secret', 'placeholder' => 'whsec_...',
                'help' => 'Recommended. In Stripe Workbench › Webhooks, add a destination with the notification address shown here and the events '
                    . 'checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed and '
                    . 'checkout.session.expired, then reveal its signing secret. Without it, payments are still confirmed when the buyer comes back from Stripe. '
                    . 'For the card form on your order form, Venturi adds the events it needs when you save.'],
            ['key' => 'ways', 'label' => 'Ways to pay', 'type' => 'switches', 'required' => true, 'options' => self::WAYS,
                'help' => 'Untick a way to stop offering it here. Stripe only ever shows ways that are on in your Stripe Dashboard '
                    . '(Settings › Payment methods) and take the order\'s currency. Apple Pay or Google Pay off: Venturi copies your '
                    . 'Dashboard\'s choices into a payment method configuration named Venturi when you save. Change the Dashboard later? Save here again. '
                    . 'Before a one-click upsell, a card is saved when the buyer pays by card; other ways still show, and those buyers pay the upsell on Stripe\'s page.'],
        ];
    }

    public function ready(): ?string
    {
        $missing = parent::ready();
        if ($missing !== null) {
            return $missing;
        }
        // Keys say which mode they belong to: catch a live key in test mode and the other way round.
        if (preg_match('/^(?:sk|rk)_(test|live)_/', trim($this->setting('secret_key')), $m)) {
            if ($this->testMode() && $m[1] === 'live') {
                return 'Test mode is on but the secret key is a live key: paste your test key (sk_test_...) or turn Test mode off.';
            }
            if (!$this->testMode() && $m[1] === 'test') {
                return 'The secret key is a test key: paste your live key (sk_live_...) or turn Test mode on.';
            }
        }
        if (!array_diff($this->switchedOn('ways'), self::WALLETS)) {
            return 'Turn on Card or another way to pay: Apple Pay, Google Pay and Link can\'t be offered on their own.';
        }
        return null;
    }

    public function afterSave(): ?string
    {
        return implode(' ', array_filter([$this->saveWays(), $this->saveForm()])) ?: null;
    }

    /**
     * After a save: with Apple Pay or Google Pay turned off, copy the account's own payment method
     * configuration (what the Dashboard has on) into one named Venturi, with every way turned off
     * here off too. Checkout then uses it. A new configuration starts with everything off, so each
     * way is set. Kept per secret key: another account or mode makes its own.
     */
    private function saveWays(): ?string
    {
        $off = $this->switchedOff('ways');
        if (!array_intersect(['apple_pay', 'google_pay'], $off)) {
            return null; // Checkout follows the Dashboard: nothing to send
        }
        $r = $this->call('GET', '/payment_method_configurations?limit=100');
        if ($r['status'] !== 200) {
            return 'Stripe didn\'t list your payment method settings (' . $this->error($r) . '), so Apple Pay and Google Pay still show.';
        }
        $own = null;
        foreach ((array) ($r['json']['data'] ?? []) as $c) {
            // The account's own default: not one an app connected to the account made for itself.
            if (is_array($c) && !empty($c['is_default']) && empty($c['parent']) && empty($c['application'])) {
                $own = $c;
                break;
            }
        }
        if ($own === null) {
            return 'Stripe didn\'t show your Dashboard\'s payment method settings, so Apple Pay and Google Pay still show.';
        }
        $form = ['name' => 'Venturi'];
        foreach ($own as $method => $v) {
            if (is_array($v) && isset($v['display_preference']['value']) && preg_match('/^[a-z0-9_]{2,40}$/', (string) $method)) {
                $on = $v['display_preference']['value'] === 'on' && !in_array($method, $off, true);
                $form[$method] = ['display_preference' => ['preference' => $on ? 'on' : 'off']];
            }
        }
        [$mark, $id] = array_pad(explode('|', $this->kept('pmc'), 2), 2, '');
        $id = $mark === $this->keyMark() && $this->isId($id, 'pmc_') ? $id : '';
        $r = $id !== '' ? $this->call('POST', '/payment_method_configurations/' . rawurlencode($id), $form) : null;
        if ($r === null || $r['status'] === 404) {
            $r = $this->call('POST', '/payment_method_configurations', $form);
        }
        $new = (string) ($r['json']['id'] ?? '');
        if ($r['status'] !== 200 || !$this->isId($new, 'pmc_')) {
            return 'Stripe didn\'t take the Apple Pay and Google Pay choice (' . $this->error($r) . '), so they still show.';
        }
        if ($new !== $id) {
            $this->keep('pmc', $this->keyMark() . '|' . $new);
        }
        return null;
    }

    // ---- Paying on the order form -------------------------------------------------------------------

    public function onPage(array $page): ?array
    {
        // Stripe.js takes real payments on https pages only (test ones on http too).
        if ($this->setting('where') !== 'form' || $this->formProblem() !== null || (!$this->testMode() && !str_starts_with((string) $page['origin'], 'https://'))) {
            return null;
        }
        $currency = strtoupper((string) $page['currency']);
        $off = $this->switchedOff('ways');
        $csp = self::PAGE_LOADS;
        if (!in_array('link', $off, true)) {
            foreach (['frame', 'connect'] as $k) {
                array_push($csp[$k], 'https://link.com', 'https://*.link.com');
            }
        }
        return [
            'data' => [
                'key' => trim($this->setting('publishable_key')),
                'locale' => $this->locale((string) $page['locale']),
                'currency' => strtolower($currency),
                'scale' => 10 ** ($this->stripeDecimals($currency) - $this->venturiDecimals($currency)), // the page's total to Stripe's amount
                'country' => (string) $page['country'],
                'name' => (string) $page['name'],
                'layout' => $this->setting('layout'),
                'font' => str_starts_with((string) ($page['font']['src'] ?? ''), 'https://') ? $page['font'] : null, // Stripe takes fonts from https only
                'card' => !in_array('card', $off, true),
                'off' => $this->typesOff(),
                'wallets' => ['applePay' => in_array('apple_pay', $off, true) ? 'never' : 'auto',
                    'googlePay' => in_array('google_pay', $off, true) ? 'never' : 'auto', 'link' => in_array('link', $off, true) ? 'never' : 'auto'],
            ],
            'csp' => $csp,
            'try' => 'Pay with card 4242 4242 4242 4242, any future date and any CVC.',
        ];
    }

    /** Why Stripe's fields can't show on the order form though the owner picked that (null when they can). */
    private function formProblem(): ?string
    {
        if (!preg_match('/^pk_(test|live)_[A-Za-z0-9]{10,240}$/', trim($this->setting('publishable_key')), $m)) {
            return trim($this->setting('publishable_key')) === '' ? 'Add your publishable key to show the card fields on your order form.'
                : 'The publishable key should start with pk_live_ or pk_test_: copy it again from Stripe.';
        }
        if (($m[1] === 'test') !== $this->testMode()) {
            return $this->testMode() ? 'Test mode is on but the publishable key is a live key: paste pk_test_... to show the card fields on your order form.'
                : 'The publishable key is a test key: paste pk_live_... to show the card fields on your order form.';
        }
        return $this->kept('pair') === $this->pairMark() . '|no' ? 'The publishable key and the secret key aren\'t from the same Stripe account: copy both from one place.' : null;
    }

    /** After a save: check that the two keys belong together, then tell Stripe the shops' domains and the events it should send. */
    private function saveForm(): ?string
    {
        if ($this->setting('where') !== 'form') {
            return null;
        }
        if ($this->formProblem() === null) {
            $this->checkPair();
        }
        if (($why = $this->formProblem()) !== null) {
            return $why . ' Until then, buyers pay on Stripe\'s page.';
        }
        $urls = $this->notifyUrls();
        $notes = [];
        $http = array_filter($urls, fn($u) => !str_starts_with($u, 'https://'));
        if ($http && !$this->testMode()) {
            $notes[] = 'Real card fields need https, so buyers at ' . implode(', ', array_map(fn($u) => (string) parse_url($u, PHP_URL_HOST), $http)) . ' pay on Stripe\'s page.';
        }
        return implode(' ', array_filter([...$notes, $this->saveDomains(array_diff($urls, $http)), $this->saveEvents($urls)])) ?: null;
    }

    /**
     * Do the publishable and secret keys belong to the same account? A SetupIntent (it moves no money) made
     * with the secret key can be read with its own publishable key only. A restricted key that may not
     * make one isn't checked.
     */
    private function checkPair(): void
    {
        if (str_starts_with($this->kept('pair'), $this->pairMark())) {
            return;
        }
        $r = $this->call('POST', '/setup_intents', ['usage' => 'off_session']);
        $id = (string) ($r['json']['id'] ?? '');
        if ($r['status'] !== 200 || !$this->isId($id, 'seti_')) {
            return;
        }
        $seen = $this->http('GET', self::API . '/setup_intents/' . rawurlencode($id) . '?client_secret=' . rawurlencode((string) $r['json']['client_secret']),
            ['Authorization: Bearer ' . trim($this->setting('publishable_key')), 'Stripe-Version: ' . self::VERSION]);
        $this->call('POST', '/setup_intents/' . rawurlencode($id) . '/cancel', []);
        if ($seen['status'] === 200 || in_array($seen['status'], [400, 401, 404], true)) {
            $this->keep('pair', $this->pairMark() . '|' . ($seen['status'] === 200 ? 'yes' : 'no'));
        }
    }

    private function pairMark(): string
    {
        return substr(hash('sha256', $this->keyMark() . '|' . trim($this->setting('publishable_key'))), 0, 16);
    }

    /** Wallets (Apple Pay, Google Pay, Link) show on a shop's page only once Stripe knows its domain. */
    private function saveDomains(array $urls): ?string
    {
        [$mark, $known] = array_pad(explode('|', $this->kept('domains'), 2), 2, '');
        $known = $mark === $this->keyMark() ? array_filter(explode(',', $known)) : [];
        $failed = $waiting = [];
        $apple = !in_array('apple_pay', $this->switchedOff('ways'), true);
        foreach (array_diff(array_map(fn($u) => strtolower((string) parse_url($u, PHP_URL_HOST)), $urls), $known) as $host) {
            $r = $this->call('POST', '/payment_method_domains', ['domain_name' => $host]);
            $off = fn(array $r) => $apple && $r['status'] === 200 && ($r['json']['apple_pay']['status'] ?? '') === 'inactive';
            // Apple checks the address itself, and may not have managed yet: ask for one more check.
            if ($off($r) && $this->isId($id = (string) ($r['json']['id'] ?? ''), 'pmd_')) {
                $again = $this->call('POST', '/payment_method_domains/' . $id . '/validate', []);
                $r = $again['status'] === 200 ? $again : $r;
            }
            if ($r['status'] !== 200) {
                $failed[$host] = $this->error($r);
            } elseif ($off($r)) {
                $waiting[$host] = rtrim((string) ($r['json']['apple_pay']['status_details']['error_message'] ?? 'no reason given'), '. ');
            } else {
                $known[] = $host;
            }
        }
        $this->keep('domains', $this->keyMark() . '|' . implode(',', $known));
        return implode(' ', array_filter([
            $failed ? 'Stripe didn\'t take ' . implode(', ', array_keys($failed)) . ' (' . reset($failed) . '), so Apple Pay, Google Pay and Link don\'t show there. Cards do.' : '',
            $waiting ? 'Apple Pay doesn\'t show on ' . implode(', ', array_keys($waiting)) . ' yet (Stripe says: ' . reset($waiting) . '). Everything else does. Save here again later to check once more.' : '',
        ])) ?: null;
    }

    /** The owner's webhook to this site also needs the events of payments made on the order form: add the missing ones. */
    private function saveEvents(array $urls): ?string
    {
        if (trim($this->setting('webhook_secret')) === '') {
            return null; // no webhook: payments are confirmed when the buyer's browser comes back
        }
        $r = $this->call('GET', '/webhook_endpoints?limit=100');
        $done = false;
        foreach ($r['status'] === 200 ? (array) ($r['json']['data'] ?? []) : [] as $w) {
            if (!is_array($w) || !in_array($w['url'] ?? '', $urls, true) || !$this->isId((string) ($w['id'] ?? ''), 'we_')) {
                continue;
            }
            $on = (array) ($w['enabled_events'] ?? []);
            $done = in_array('*', $on, true) || !array_diff(self::FORM_EVENTS, $on)
                || $this->call('POST', '/webhook_endpoints/' . $w['id'], ['enabled_events' => array_values(array_unique([...$on, ...self::FORM_EVENTS]))])['status'] === 200 || $done;
        }
        return $done ? null : 'Check that your webhook in Stripe also sends ' . implode(', ', self::FORM_EVENTS) . ': Venturi couldn\'t add them itself.';
    }

    /** A payment on the order form: a PaymentIntent, which form.js finishes in the buyer's browser. */
    private function startForm(array $payment): array
    {
        $currency = strtoupper((string) $payment['currency']);
        $buyer = (array) $payment['customer'];
        $who = array_filter(['name' => mb_substr(trim((string) ($buyer['name'] ?? '')), 0, 250), 'phone' => mb_substr(trim((string) ($buyer['phone'] ?? '')), 0, 20)], 'strlen');
        // Everything form.js tells Stripe's fields (amount, currency, ways off, card kept or not) must be the same here.
        $body = [
            'amount' => $this->toStripe((int) $payment['amount_minor'], $currency),
            'currency' => strtolower($currency),
            'automatic_payment_methods' => ['enabled' => 'true'],
            'description' => $this->about($payment),
            'metadata' => $this->meta($payment) + ['venturi_form' => '1'],
        ];
        if ($types = $this->typesOff()) {
            $body['excluded_payment_method_types'] = $types;
        }
        $a = (array) ($buyer['address'] ?? []);
        if (trim((string) ($a['line1'] ?? '')) !== '' && isset($who['name'])) {
            $body['shipping'] = $who + ['address' => array_filter(['line1' => (string) $a['line1'], 'line2' => (string) ($a['line2'] ?? ''), 'city' => (string) ($a['city'] ?? ''),
                'state' => (string) ($a['state'] ?? ''), 'postal_code' => (string) ($a['postcode'] ?? ''), 'country' => (string) ($a['country'] ?? '')], 'strlen')];
        }
        if (!in_array('card', $this->switchedOff('ways'), true)) {
            $keep = !empty($payment['save_method']);
            $body['payment_method_options'] = ['card' => ['setup_future_usage' => $keep ? 'off_session' : 'none']];
            if ($keep) {
                // One-click upsells or renewals follow: the card is kept on a Stripe customer, as Checkout does.
                $email = trim((string) ($buyer['email'] ?? ''));
                $r = $this->call('POST', '/customers', $who + ($email !== '' ? ['email' => $email] : []) + ['metadata' => $this->meta($payment)]);
                if ($r['status'] !== 200 || !$this->isId((string) ($r['json']['id'] ?? ''), 'cus_')) {
                    throw new \RuntimeException('Stripe did not make a customer to keep the card for: ' . $this->error($r));
                }
                $body['customer'] = (string) $r['json']['id'];
            }
        }
        $r = $this->call('POST', '/payment_intents', $body);
        $id = (string) ($r['json']['id'] ?? '');
        $secret = (string) ($r['json']['client_secret'] ?? '');
        if ($r['status'] !== 200 || !$this->isId($id, 'pi_') || $secret === '') {
            throw new \RuntimeException('Stripe did not create a PaymentIntent: ' . $this->error($r));
        }
        return ['browser' => ['secret' => $secret, 'return_url' => $payment['return_url']], 'reference' => $id];
    }

    // ---- Taking a payment --------------------------------------------------------------------------

    public function start(array $payment): array
    {
        if (!empty($payment['on_page'])) {
            return $this->startForm($payment);
        }
        $currency = strtoupper((string) $payment['currency']);
        $meta = $this->meta($payment);
        $name = trim((string) $payment['description']) !== '' ? (string) $payment['description'] : 'Order ' . $payment['order'];
        $body = [
            'mode' => 'payment',
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower($currency),
                    'unit_amount' => $this->toStripe((int) $payment['amount_minor'], $currency),
                    'product_data' => ['name' => mb_substr($name, 0, 250)],
                ],
                'quantity' => 1,
            ]],
            'success_url' => $payment['return_url'],
            'cancel_url' => $payment['cancel_url'],
            'client_reference_id' => $payment['payment_id'],
            'metadata' => $meta,
            'payment_intent_data' => ['description' => $this->about($payment), 'metadata' => $meta],
            'locale' => $this->locale((string) ($payment['locale'] ?? '')),
        ];
        $email = trim((string) ($payment['customer']['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 800) {
            $body['customer_email'] = $email;
        }
        // Ways turned off in Studio.
        $off = $this->switchedOff('ways');
        if ($types = $this->typesOff()) {
            $body['excluded_payment_method_types'] = $types;
        }
        if (in_array('link', $off, true)) {
            $body['wallet_options'] = ['link' => ['display' => 'never']];
        }
        if (($pmc = $this->walletConfig()) !== null) {
            $body['payment_method_configuration'] = $pmc;
        }
        if (!empty($payment['save_method'])) {
            // One-click upsells follow: keep the card on a Stripe customer for off-session charges.
            // Saving only cards (not every way, as payment_intent_data would) keeps FPX, GrabPay and
            // the others on offer: those buyers pay the upsell on Checkout instead.
            $body['customer_creation'] = 'always';
            if (!in_array('card', $off, true)) {
                $body['payment_method_options'] = ['card' => ['setup_future_usage' => 'off_session']];
            }
        }
        $r = $this->call('POST', '/checkout/sessions', $body);
        $url = (string) ($r['json']['url'] ?? '');
        if ($r['status'] !== 200 || !str_starts_with($url, 'https://') || empty($r['json']['id'])) {
            throw new \RuntimeException('Stripe did not create a Checkout Session: ' . $this->error($r));
        }
        return ['url' => $url, 'reference' => (string) $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            $event = $this->verifiedEvent($request);
            if ($event === null) {
                return null;
            }
            // Snapshot events carry the object in data.object; thin events ("v1.") only name it.
            $type = preg_replace('/^v1\./', '', (string) ($event['type'] ?? ''));
            $object = (array) ($event['data']['object'] ?? []);
            $id = (string) ($object['id'] ?? $event['related_object']['id'] ?? '');
            // The event is signed, but its copy may be stale: the payment is read as it is now.
            if (in_array($type, self::FORM_EVENTS, true) && $this->isId($id, 'pi_')) {
                // Checkout's payments send these too: its own events confirm those.
                $form = !$object || ($object['metadata']['venturi_form'] ?? '') === '1';
                return $form && ($intent = $this->intent($id)) ? $this->formResult($intent, false) : null;
            }
            if (!str_starts_with((string) $type, 'checkout.session.') || !$this->isId($id, 'cs_')) {
                return null;
            }
            $session = $this->session($id);
            return $session ? $this->result($session, (string) $type) : null;
        }
        // The buyer came back: ask Stripe about what start() made. Never the query fields.
        $ref = (string) ($request['reference'] ?? '');
        if ($this->isId($ref, 'pi_')) {
            $intent = $this->intent($ref);
            return $intent ? $this->formResult($intent, true) : null;
        }
        if (!$this->isId($ref, 'cs_')) {
            return null;
        }
        $session = $this->session($ref);
        return $session ? $this->result($session, '') : null;
    }

    public function chargeSaved(array $payment, string $savedMethod): array
    {
        if (!preg_match('/^(cus_[A-Za-z0-9_]+)\|(pm_[A-Za-z0-9_]+)$/', $savedMethod, $m)) {
            return ['status' => 'failed', 'reference' => null];
        }
        $currency = strtoupper((string) $payment['currency']);
        $amount = $this->toStripe((int) $payment['amount_minor'], $currency);
        // The same payment never charges twice, even if this request is sent again.
        $key = 'vt-pi-' . substr(hash('sha256', $this->marker() . '|' . $payment['payment_id'] . '|' . $savedMethod . '|' . $amount . '|' . $currency), 0, 48);
        $r = $this->call('POST', '/payment_intents', [
            'amount' => $amount,
            'currency' => strtolower($currency),
            'automatic_payment_methods' => ['enabled' => 'true'],
            'customer' => $m[1],
            'payment_method' => $m[2],
            'return_url' => $payment['return_url'],
            'off_session' => 'true',
            'confirm' => 'true',
            'description' => $this->about($payment),
            'metadata' => $this->meta($payment),
        ], $key);
        $pi = $r['json'] ?? [];
        if ($r['status'] === 200 && ($pi['object'] ?? '') === 'payment_intent') {
            $ref = (string) ($pi['id'] ?? '');
            if (($pi['status'] ?? '') === 'succeeded' && (int) ($pi['amount_received'] ?? -1) === $amount
                && strtoupper((string) ($pi['currency'] ?? '')) === $currency) {
                return ['status' => 'paid', 'reference' => $ref];
            }
            if (($pi['status'] ?? '') === 'processing') {
                $this->log("one-click charge $ref for {$payment['payment_id']} is still processing at Stripe: check it in the Dashboard before charging again.");
            }
            return ['status' => 'failed', 'reference' => $ref ?: null];
        }
        $error = is_array($pi['error'] ?? null) ? $pi['error'] : [];
        if ($r['status'] === 402) {
            // Declined, or the bank wants the buyer to authenticate (authentication_required). An
            // off-session charge has no page for that, so the buyer pays the upsell on Checkout instead.
            $this->log('one-click charge for ' . $payment['payment_id'] . ' not taken: ' . ($error['code'] ?? 'declined'), 'info');
            return ['status' => 'failed', 'reference' => isset($error['payment_intent']['id']) ? (string) $error['payment_intent']['id'] : null];
        }
        throw new \RuntimeException('Stripe did not charge the saved card: ' . $this->error($r));
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $ref = (string) ($payment['reference'] ?? '');
        $intent = '';
        if ($this->isId($ref, 'pi_')) {
            $intent = $ref; // paid on the order form, or a one-click charge
        } elseif ($this->isId($ref, 'cs_')) {
            $session = $this->session($ref, false);
            $pi = $session['payment_intent'] ?? null;
            $intent = (string) (is_array($pi) ? ($pi['id'] ?? '') : ($pi ?? ''));
        }
        if (!$this->isId($intent, 'pi_')) {
            return ['status' => 'failed', 'reference' => null, 'error' => 'No Stripe payment was found for it.'];
        }
        $currency = strtoupper((string) $payment['currency']);
        $amount = $this->toStripe($amountMinor, $currency);
        $key = 'vt-re-' . substr(hash('sha256', $this->marker() . '|' . $payment['payment_id'] . '|' . $intent . '|' . $amount), 0, 48);
        $r = $this->call('POST', '/refunds', [
            'payment_intent' => $intent,
            'amount' => $amount,
            'metadata' => ['venturi_payment_id' => (string) $payment['payment_id']],
        ], $key);
        if ($r['status'] !== 200 || ($r['json']['object'] ?? '') !== 'refund') {
            return ['status' => 'failed', 'reference' => null, 'error' => $this->error($r)];
        }
        $status = match ((string) ($r['json']['status'] ?? '')) {
            'succeeded' => 'refunded',
            'pending', 'requires_action' => 'pending',
            default => 'failed',
        };
        return ['status' => $status, 'reference' => (string) ($r['json']['id'] ?? '')];
    }

    // ---- Pieces ----------------------------------------------------------------------------------

    /** A call to Stripe's API: form-encoded, with the secret key and the pinned API version. */
    private function call(string $method, string $path, ?array $form = null, ?string $idempotencyKey = null): array
    {
        $headers = ['Authorization: Bearer ' . trim($this->setting('secret_key')), 'Stripe-Version: ' . self::VERSION];
        if ($form !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }
        return $this->http($method, self::API . $path, $headers, $form);
    }

    /** A Checkout Session as Stripe has it now (null when Stripe doesn't know it). */
    private function session(string $id, bool $expand = true): ?array
    {
        $query = $expand ? '?' . http_build_query(['expand' => ['payment_intent.payment_method']]) : '';
        $r = $this->call('GET', '/checkout/sessions/' . rawurlencode($id) . $query);
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || ($r['json']['object'] ?? '') !== 'checkout.session') {
            throw new \RuntimeException('Stripe did not return Checkout Session ' . $id . ': ' . $this->error($r));
        }
        return $r['json'];
    }

    /** A PaymentIntent as Stripe has it now (null when Stripe doesn't know it). */
    private function intent(string $id): ?array
    {
        $r = $this->call('GET', '/payment_intents/' . rawurlencode($id) . '?' . http_build_query(['expand' => ['payment_method']]));
        if ($r['status'] === 404) {
            return null;
        }
        if ($r['status'] !== 200 || ($r['json']['object'] ?? '') !== 'payment_intent') {
            throw new \RuntimeException('Stripe did not return PaymentIntent ' . $id . ': ' . $this->error($r));
        }
        return $r['json'];
    }

    /** What a PaymentIntent made for the order form proves, or null when it isn't one of this site's. $back: the buyer came back from it. */
    private function formResult(array $pi, bool $back): ?array
    {
        $meta = is_array($pi['metadata'] ?? null) ? $pi['metadata'] : [];
        $paymentId = (string) ($meta['venturi_payment_id'] ?? '');
        if ($paymentId === '' || ($meta['venturi_form'] ?? '') !== '1' || !$this->same($this->marker(), (string) ($meta['venturi_site'] ?? ''))) {
            return null;
        }
        $currency = strtoupper((string) ($pi['currency'] ?? ''));
        $status = match ((string) ($pi['status'] ?? '')) {
            'succeeded' => 'paid',
            'canceled' => 'cancelled',
            // Declined, or the bank's page was left without paying. The buyer can try again, and then it may still be paid.
            'requires_payment_method' => $back || !empty($pi['last_payment_error']) ? 'failed' : 'pending',
            default => 'pending',
        };
        $out = [
            'payment_id' => $paymentId,
            'status' => $status,
            'amount_minor' => $this->fromStripe((int) ($pi[$status === 'paid' ? 'amount_received' : 'amount'] ?? -1), $currency) ?? -1,
            'currency' => $currency,
            'reference' => (string) ($pi['id'] ?? ''),
        ];
        if ($status === 'paid' && ($saved = $this->savedMethod($pi['customer'] ?? null, $pi['payment_method'] ?? null)) !== null) {
            $out['saved_method'] = $saved;
        }
        return $out;
    }

    /** What a Checkout Session proves, or null when it isn't one of this site's payments. */
    private function result(array $s, string $eventType): ?array
    {
        $meta = is_array($s['metadata'] ?? null) ? $s['metadata'] : [];
        $paymentId = (string) ($meta['venturi_payment_id'] ?? '');
        // Another site (or app) on the same Stripe account gets the same webhooks: skip its sessions.
        if ($paymentId === '' || ($s['mode'] ?? '') !== 'payment' || !$this->same($this->marker(), (string) ($meta['venturi_site'] ?? ''))) {
            return null;
        }
        $currency = strtoupper((string) ($s['currency'] ?? ''));
        $status = match (true) {
            ($s['payment_status'] ?? '') === 'paid' && ($s['status'] ?? '') === 'complete' => 'paid',
            ($s['status'] ?? '') === 'expired' => 'cancelled',
            $eventType === 'checkout.session.async_payment_failed' => 'failed',
            default => 'pending',
        };
        $out = [
            'payment_id' => $paymentId,
            'status' => $status,
            // -1 (an amount no payment has) when it can't be written in this currency's units: Venturi then holds it for review.
            'amount_minor' => $this->fromStripe((int) ($s['amount_total'] ?? -1), $currency) ?? -1,
            'currency' => $currency,
            'reference' => (string) ($s['id'] ?? ''),
        ];
        $pm = is_array($s['payment_intent'] ?? null) ? ($s['payment_intent']['payment_method'] ?? null) : null;
        if ($status === 'paid' && ($saved = $this->savedMethod($s['customer'] ?? null, $pm)) !== null) {
            $out['saved_method'] = $saved;
        }
        return $out;
    }

    /** "cus_...|pm_..." when the card was saved on a customer for later (off-session) charges. */
    private function savedMethod(mixed $customer, mixed $pm): ?string
    {
        $customer = is_array($customer) ? (string) ($customer['id'] ?? '') : (string) ($customer ?? '');
        // Only a card attached to that customer: cards answer at once, so a charge is paid or not, never "processing".
        if (!$this->isId($customer, 'cus_') || !is_array($pm) || ($pm['type'] ?? '') !== 'card' || !$this->isId((string) ($pm['id'] ?? ''), 'pm_')) {
            return null;
        }
        $owner = $pm['customer'] ?? null;
        $owner = is_array($owner) ? (string) ($owner['id'] ?? '') : (string) ($owner ?? '');
        return $owner === $customer ? $customer . '|' . $pm['id'] : null;
    }

    /**
     * The event in a webhook, only when its Stripe-Signature header is valid: HMAC-SHA256 of
     * "timestamp.body" with the endpoint's signing secret, matching any v1 entry, signed within the
     * tolerance. Other schemes (v0) and debug entries are ignored, as Stripe's docs require.
     */
    private function verifiedEvent(array $request): ?array
    {
        $secret = trim($this->setting('webhook_secret'));
        $header = (string) ($request['headers']['stripe-signature'] ?? '');
        if ($secret === '' || $header === '') {
            return null;
        }
        $t = '';
        $v1 = [];
        foreach (explode(',', $header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) {
                continue;
            }
            if ($kv[0] === 't') {
                $t = $kv[1];
            } elseif ($kv[0] === 'v1') {
                $v1[] = $kv[1];
            }
        }
        if (!ctype_digit($t) || !$v1 || abs(time() - (int) $t) > self::TOLERANCE) {
            return null;
        }
        $body = (string) $request['body'];
        $expected = hash_hmac('sha256', $t . '.' . $body, $secret);
        $ok = false;
        foreach ($v1 as $sig) {
            $ok = $this->same($expected, $sig) || $ok;
        }
        if (!$ok) {
            return null;
        }
        $event = json_decode($body, true);
        return is_array($event) ? $event : null;
    }

    /** How a payment reads in the Stripe Dashboard: "Order 1042: Glow Serum". */
    private function about(array $payment): string
    {
        $what = trim((string) $payment['description']);
        return mb_substr('Order ' . $payment['order'] . ($what !== '' ? ': ' . $what : ''), 0, 500);
    }

    /** The payment method types turned off in Studio. Stripe ignores one that doesn't apply (not on, other currency). */
    private function typesOff(): array
    {
        return array_values(array_diff($this->switchedOff('ways'), self::WALLETS));
    }

    /** What every Stripe object made for a payment carries, so webhooks find their payment. */
    private function meta(array $payment): array
    {
        return ['venturi_payment_id' => (string) $payment['payment_id'], 'venturi_order' => (string) $payment['order'], 'venturi_site' => $this->marker()];
    }

    /** The Venturi payment method configuration, while Apple Pay or Google Pay is off and it was made for this key. */
    private function walletConfig(): ?string
    {
        if (!array_intersect(['apple_pay', 'google_pay'], $this->switchedOff('ways'))) {
            return null;
        }
        [$mark, $id] = array_pad(explode('|', $this->kept('pmc'), 2), 2, '');
        return $mark === $this->keyMark() && $this->isId($id, 'pmc_') ? $id : null;
    }

    /** Which secret key something was made with, without keeping the key itself. */
    private function keyMark(): string
    {
        return substr(hash('sha256', 'pmc|' . trim($this->setting('secret_key'))), 0, 16);
    }

    /** A short code only this site makes (from its own secret), to tell its sessions from other sites'. */
    private function marker(): string
    {
        return substr($this->sign('site-marker'), 0, 24);
    }

    private function isId(string $id, string $prefix): bool
    {
        return str_starts_with($id, $prefix) && preg_match('/^[A-Za-z0-9_]{4,255}$/', $id) === 1;
    }

    private function locale(string $locale): string
    {
        $locale = str_replace('_', '-', trim($locale));
        foreach ([$locale, strtolower(explode('-', $locale)[0])] as $try) {
            if (in_array($try, self::LOCALES, true)) {
                return $try;
            }
        }
        return 'auto';
    }

    private function error(array $r): string
    {
        $e = $r['json']['error'] ?? null;
        $msg = is_array($e) ? trim(($e['code'] ?? '') . ' ' . ($e['message'] ?? '')) : '';
        return 'HTTP ' . $r['status'] . ($msg !== '' ? ', ' . mb_substr($msg, 0, 300) : '');
    }

    // ---- Amounts ---------------------------------------------------------------------------------

    /** Decimals of Venturi's minor units for a currency ('0.00' => 2, '0' => 0, '0.000' => 3). */
    private function venturiDecimals(string $currency): int
    {
        $zero = $this->major(0, $currency);
        $dot = strpos($zero, '.');
        return $dot === false ? 0 : strlen($zero) - $dot - 1;
    }

    /** Decimals of the amount Stripe's API expects for a currency. */
    private function stripeDecimals(string $currency): int
    {
        if (in_array($currency, self::ZERO_DECIMAL, true)) {
            return 0;
        }
        return in_array($currency, self::THREE_DECIMAL, true) ? 3 : 2;
    }

    /** Venturi minor units to Stripe's amount. Throws when Stripe can't take the amount exactly. */
    private function toStripe(int $minor, string $currency): int
    {
        $currency = strtoupper($currency);
        $shift = $this->stripeDecimals($currency) - $this->venturiDecimals($currency);
        if ($shift >= 0) {
            $amount = $minor * 10 ** $shift;
        } else {
            $f = 10 ** -$shift;
            if ($minor % $f !== 0) {
                throw new \RuntimeException("Stripe takes $currency in whole units only, and this amount has a fraction.");
            }
            $amount = intdiv($minor, $f);
        }
        if (in_array($currency, self::WHOLE_IN_CENTS, true) && $amount % 100 !== 0) {
            throw new \RuntimeException("Stripe can't charge fractions of $currency.");
        }
        return $amount;
    }

    /** Stripe's amount to Venturi minor units; null when it can't be written exactly. */
    private function fromStripe(int $amount, string $currency): ?int
    {
        if ($amount < 0) {
            return null;
        }
        $shift = $this->stripeDecimals($currency) - $this->venturiDecimals($currency);
        if ($shift <= 0) {
            return $amount * 10 ** -$shift;
        }
        $f = 10 ** $shift;
        return $amount % $f === 0 ? intdiv($amount, $f) : null;
    }
}
