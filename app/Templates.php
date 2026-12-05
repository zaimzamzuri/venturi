<?php
// Starting pages for each kind of step. The words are a guide: each one says what belongs there,
// so a new page reads well before it's edited, and shows what to change.

declare(strict_types=1);

namespace Venturi;

final class Templates
{
    public static function doc(string $kind, string $template, array $store, ?array $product): array
    {
        $name = $product['name'] ?? 'your product';
        $pid = $product['id'] ?? null;
        $img = $product['image'] ?? '';
        $b = fn(string $t, array $d, string $tone = 'plain', string $anchor = '') => array_filter(['t' => $t, 'id' => Blocks::newId(), 'tone' => $tone, 'anchor' => $anchor, 'd' => $d], fn($v) => $v !== '');
        $toOrder = $template === 'cod' ? '#order' : 'next';

        $blocks = match ($kind) {
            'sales', 'landing' => [
                $b('countdown', ['label' => 'Launch price ends in', 'mode' => 'visitor', 'minutes' => 20, 'sticky' => true], 'dark'),
                $b('hero', ['eyebrow' => 'For people who want [the result]', 'heading' => 'The headline: the **one result** your buyer wants most',
                    'text' => "One or two lines on how $name gets them there, faster or easier than anything they've tried.",
                    'button' => 'Get it now', 'to' => $toOrder, 'note' => 'Ships in 2 days · 30-day money-back guarantee', 'image' => $img, 'layout' => $img ? 'split' : 'center']),
                $b('features', ['heading' => 'What changes when you have it', 'style' => 'checks', 'items' => [
                    ['title' => 'The first benefit, in their words', 'text' => 'What they can do or feel that they couldn\'t before.'],
                    ['title' => 'The second benefit', 'text' => 'Keep each one short and concrete.'],
                    ['title' => 'The third benefit', 'text' => 'Three to five points is plenty.'],
                ]], 'soft'),
                $b('media', ['heading' => 'Why it works', 'body' => "Tell the short story: the problem, what usually fails, and what makes $name different.\n\nA picture of it in use helps more than any words.", 'image' => $img, 'side' => 'right']),
                $b('testimonials', ['heading' => 'What buyers say', 'items' => [
                    ['quote' => 'Paste a real review here. Real names and details make it believable.', 'name' => 'Buyer name', 'detail' => 'City', 'stars' => '5'],
                    ['quote' => 'A second review, about a different benefit.', 'name' => 'Buyer name', 'detail' => 'City', 'stars' => '5'],
                ]], 'soft'),
                $b('offer', ['product' => $pid, 'heading' => '', 'body' => "- What's in the box\n- The bonus they also get\n- Free delivery", 'button' => 'Yes, I want it', 'to' => $toOrder, 'note' => 'Secure checkout']),
                $b('guarantee', ['heading' => 'Try it for 30 days', 'body' => 'If it isn\'t right for you, send it back for a full refund. No questions.', 'badge' => '30 days']),
                $b('faq', ['heading' => 'Questions', 'items' => [
                    ['q' => 'How long does delivery take?', 'a' => 'Say how long, and where you ship to.'],
                    ['q' => 'How do I pay?', 'a' => 'List the ways to pay you turned on.'],
                    ['q' => 'What if it doesn\'t work for me?', 'a' => 'Explain your guarantee.'],
                ]]),
                $b('cta', ['heading' => 'Ready?', 'button' => 'Get it now', 'to' => $toOrder], 'accent'),
            ],
            'checkout' => $template === 'cod' ? [
                $b('hero', ['eyebrow' => 'Limited stock', 'heading' => "Get **$name** delivered to your door", 'text' => 'Pay when it arrives. Order in 30 seconds below.',
                    'button' => 'Order now', 'to' => '#order', 'image' => $img, 'layout' => $img ? 'split' : 'center']),
                $b('features', ['heading' => '', 'style' => 'checks', 'items' => [
                    ['title' => 'Pay when it arrives', 'text' => ''], ['title' => 'Delivered in 2–4 days', 'text' => ''], ['title' => 'Easy returns', 'text' => '']]], 'soft'),
                $b('testimonials', ['heading' => 'Buyers love it', 'items' => [['quote' => 'Paste a real review here.', 'name' => 'Buyer name', 'detail' => 'City', 'stars' => '5']]]),
                $b('checkout', ['heading' => 'Your order', 'button' => '', 'note' => ''], 'soft', 'order'),
            ] : [
                $b('text', ['heading' => 'Almost done', 'body' => 'Fill in your details and pick how to pay.', 'align' => 'center']),
                $b('checkout', ['heading' => '', 'button' => '', 'note' => ''], 'plain', 'order'),
                $b('guarantee', ['heading' => 'Covered by our guarantee', 'body' => 'Not happy? Tell us within 30 days for a full refund.', 'badge' => '30 days'], 'soft'),
            ],
            'upsell' => [
                $b('countdown', ['label' => 'This offer is only on this page', 'mode' => 'visitor', 'minutes' => 10], 'dark'),
                $b('hero', ['eyebrow' => 'Wait: your order isn\'t finished', 'heading' => 'Add **the thing that makes it even better**',
                    'text' => 'Say why it goes with what they just bought, and why this price is only here, only now.', 'layout' => 'center']),
                $b('accept', ['yes' => 'Yes, add it to my order', 'no' => 'No thanks, I\'ll skip this', 'note' => 'One click. Nothing to type again.']),
            ],
            'downsell' => [
                $b('hero', ['eyebrow' => 'Not for you? Fair enough.', 'heading' => 'How about **a smaller version**, for less?', 'text' => 'A lighter, cheaper option for people who said no to the first offer.', 'layout' => 'center']),
                $b('accept', ['yes' => 'Yes, add this instead', 'no' => 'No thanks', 'note' => '']),
            ],
            'optin' => $template === 'webinar' ? [
                $b('hero', ['eyebrow' => 'Free live class · Thursday 8 pm', 'heading' => 'The class title: **the result** they\'ll get in an hour', 'text' => 'Who it\'s for, and what they\'ll leave with.', 'layout' => 'center']),
                $b('features', ['heading' => 'In this class', 'style' => 'checks', 'items' => [['title' => 'The first thing they\'ll learn', 'text' => ''], ['title' => 'The second thing', 'text' => ''], ['title' => 'The third thing', 'text' => '']]], 'soft'),
                $b('optin', ['heading' => 'Save your seat', 'text' => '', 'button' => 'Save my seat', 'note' => 'The link comes to your email.'], 'plain', 'join'),
            ] : [
                $b('hero', ['eyebrow' => 'Free guide', 'heading' => 'The guide that shows **how to get [the result]**', 'text' => 'What they\'ll learn in five minutes of reading.', 'image' => $img, 'layout' => $img ? 'split' : 'center']),
                $b('optin', ['heading' => 'Where should we send it?', 'text' => '', 'button' => 'Send me the guide', 'note' => 'No spam. Leave any time.'], 'soft', 'join'),
            ],
            'thankyou' => [
                $b('hero', ['eyebrow' => 'Thank you', 'heading' => $template === 'lead' || $template === 'webinar' ? 'You\'re in. Check your inbox.' : 'Your order is confirmed', 'text' => $template === 'lead' || $template === 'webinar' ? 'We just sent you an email. If it isn\'t there in a minute, look in Promotions or Spam.' : 'We sent the details to your email too.', 'layout' => 'center']),
                ...($template === 'lead' || $template === 'webinar' ? [] : [$b('receipt', ['heading' => 'Your order', 'text' => ''])]),
                $b('cta', ['heading' => 'Questions?', 'text' => 'Reply to the email, or reach us on WhatsApp.', 'button' => ''], 'soft'),
            ],
            default => [
                $b('hero', ['heading' => 'A new page', 'text' => 'Add blocks from the left: headlines, pictures, reviews, buttons.', 'layout' => 'center']),
            ],
        };
        // The chat sales page: the page opens as a chat (full screen on phones); the page below stays
        // one tap away, and is what search engines read.
        if ($template === 'chat' && ($kind === 'sales' || $kind === 'landing')) {
            $blocks = array_values(array_filter($blocks, fn($x) => $x['t'] !== 'countdown'));
            array_unshift($blocks, $b('chat', ['layout' => 'full', 'messages' => [
                ['text' => Lang::t('Hi! I can tell you all about {product}. Ask me anything, or tap a question below.', $store), 'image' => ''],
                ['text' => 'In short: **the one result your buyer wants most**, faster or easier than anything they\'ve tried.', 'image' => ''],
            ], 'product' => $pid, 'button' => Lang::t('Order now', $store), 'to' => $toOrder, 'rules' => Chat::starter($store)]));
        }
        return ['blocks' => array_values($blocks), 'meta' => ['title' => '', 'description' => '', 'image' => $img, 'noindex' => $kind !== 'sales' && $kind !== 'landing' && $kind !== 'optin']];
    }
}
