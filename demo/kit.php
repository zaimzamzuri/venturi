<?php
// The demo kit: what each demo store starts with (see app/Demo.php). An invented skincare brand, Glow Lab,
// with four flows: a launch with an upsell, a downsell and a split test; a one-page cash-on-delivery order
// form; a membership with members-only pages; and a free guide. Change anything here to demo your own shop.
//
// In the pages, "@serum" stands for the product of that key and "pic:serum" for the picture of that key.

declare(strict_types=1);

$b = static fn(string $t, array $d, string $tone = 'plain', array $more = []): array => ['t' => $t, 'id' => substr(md5($t . json_encode($d)), 0, 7), 'tone' => $tone, 'd' => $d] + $more;

$reviews = $b('testimonials', ['heading' => 'What buyers say', 'items' => [
    ['quote' => 'I was sceptical, but by week three my colleagues asked what I changed. The marks on my cheeks are much lighter.', 'name' => 'Aisyah R.', 'detail' => 'Shah Alam', 'photo' => '', 'stars' => '5'],
    ['quote' => 'It sinks in fast, no sticky feeling under my tudung all day. Ordered my second bottle before the first ran out.', 'name' => 'Nurul H.', 'detail' => 'Kota Bharu', 'photo' => '', 'stars' => '5'],
    ['quote' => 'Gentle enough for my sensitive skin. My face looks fresher in the morning, even after late nights with the baby.', 'name' => 'Mei Ling T.', 'detail' => 'Penang', 'photo' => '', 'stars' => '5'],
]], 'soft');

$faq = $b('faq', ['heading' => 'Questions', 'items' => [
    ['q' => 'When will I see a difference?', 'a' => 'Most buyers notice fresher, more even-looking skin in two weeks, and lighter-looking dark spots in four. Use it every morning and night.'],
    ['q' => 'Is it safe for sensitive skin?', 'a' => 'It\'s fragrance-free and alcohol-free. Try a drop behind your ear first if your skin reacts easily.'],
    ['q' => 'How long does delivery take?', 'a' => '2 to 4 working days in Peninsular Malaysia, 4 to 7 in Sabah and Sarawak. You get a tracking link when it ships.'],
    ['q' => 'How can I pay?', 'a' => 'Online banking (FPX), card, e-wallet, bank transfer or cash on delivery.'],
    ['q' => 'What if it doesn\'t work for me?', 'a' => 'Tell us within 30 days and we refund you in full, even if the bottle is empty.'],
]]);

$guarantee = $b('guarantee', ['heading' => 'Try it for 30 days', 'body' => 'If your skin doesn\'t look brighter, message us within 30 days for a full refund. Keep the bottle.', 'badge' => '30 days']);

$sales = static fn(string $eyebrow, string $heading) => ['blocks' => [
    $b('countdown', ['label' => 'Launch price ends in', 'mode' => 'visitor', 'minutes' => 20, 'until' => '', 'sticky' => true], 'dark'),
    $b('hero', ['eyebrow' => $eyebrow, 'heading' => $heading,
        'text' => 'Glow Serum is a light vitamin C and niacinamide serum made for humid days. Two drops morning and night, and dull, uneven skin starts to look brighter.',
        'button' => 'Get the launch price', 'to' => 'next', 'note' => 'Free delivery over RM 100 · 30-day money-back guarantee', 'image' => 'pic:serum', 'layout' => 'split']),
    $b('features', ['heading' => 'What changes when you use it', 'style' => 'checks', 'items' => [
        ['title' => 'Brighter-looking skin in 2 weeks', 'text' => 'Vitamin C works on dullness, so your face looks rested even when you\'re not.'],
        ['title' => 'Dark spots look lighter in 4 weeks', 'text' => 'Niacinamide evens out the marks old pimples left behind.'],
        ['title' => 'Light, never sticky', 'text' => 'A water-light texture that sinks in in seconds, made for Malaysian weather.'],
        ['title' => 'Gentle every day', 'text' => 'No fragrance, no alcohol, and a pH your skin is comfortable with.'],
    ]], 'soft'),
    $b('media', ['image' => 'pic:serum', 'heading' => 'Why most brightening serums disappoint',
        'body' => "Vitamin C breaks down in heat and light, so many serums are weak by the time they reach you.\n\nGlow Serum comes in an amber bottle with a dropper that keeps air out, and every batch is made fresh in small runs. What you put on your face on day 30 is as strong as on day one.",
        'button' => '', 'to' => '', 'side' => 'right']),
    $reviews,
    $b('offer', ['product' => '@serum', 'heading' => 'Launch price', 'body' => "- One 30 ml bottle: about 6 weeks of use\n- A free how-to card with your routine\n- Free delivery on orders over RM 100", 'button' => 'Yes, I want it', 'to' => 'next', 'note' => 'Pay by FPX, card, e-wallet or cash on delivery']),
    $guarantee,
    $faq,
    $b('cta', ['heading' => 'Ready for brighter skin?', 'text' => 'Order today and get it in 2 to 4 days.', 'button' => 'Get Glow Serum', 'to' => 'next', 'note' => ''], 'accent'),
], 'meta' => ['title' => 'Glow Serum · Brighter skin in 4 weeks', 'description' => 'A light vitamin C serum made for humid days. Brighter-looking skin in 2 weeks, or your money back.', 'image' => 'pic:serum', 'noindex' => false, 'css' => '', 'head' => '', 'end' => '']];

return [
    'store' => [
        'name' => 'Glow Lab', 'currency' => 'MYR', 'locale' => 'en', 'country' => 'MY', 'timezone' => 'Asia/Kuala_Lumpur',
        'email' => 'hello@glowlab.example', 'phone' => '+60 12-345 6789',
        'theme' => ['accent' => '#e85d2a', 'font' => 'archivo', 'radius' => 16, 'bg' => '#fffaf6', 'dark' => false],
        'settings' => ['coupons' => true],
    ],
    // Files in demo/pictures: NAME-960.webp and NAME-480.webp.
    'pictures' => ['serum' => 'glow-serum', 'mask' => 'glow-mask', 'travel' => 'glow-travel', 'club' => 'glow-club', 'guide' => 'glow-guide'],
    'products' => [
        'serum' => ['name' => 'Glow Serum 30 ml', 'kind' => 'physical', 'price_minor' => 4990, 'compare_minor' => 6900, 'sku' => 'GS-30', 'image' => 'pic:serum', 'weight_g' => 120,
            'description' => 'Vitamin C and niacinamide serum, 30 ml.'],
        'mask' => ['name' => 'Overnight Glow Mask', 'kind' => 'physical', 'price_minor' => 2900, 'compare_minor' => 4500, 'sku' => 'GM-50', 'image' => 'pic:mask', 'weight_g' => 160,
            'description' => 'A sleeping mask that keeps the serum working all night, 50 ml.'],
        'travel' => ['name' => 'Glow Serum travel size 10 ml', 'kind' => 'physical', 'price_minor' => 1900, 'sku' => 'GS-10', 'image' => 'pic:travel', 'weight_g' => 50,
            'description' => 'The same serum in a 10 ml bottle for your handbag.'],
        'gift' => ['name' => 'Gift box and card', 'kind' => 'physical', 'price_minor' => 500, 'sku' => 'GIFT', 'image' => '', 'weight_g' => 80,
            'description' => 'Wrapped in a gift box, with a card in your words.'],
        'club' => ['name' => 'Glow Club', 'kind' => 'service', 'price_minor' => 1900, 'sku' => 'CLUB', 'image' => 'pic:club',
            'billing' => 'repeat', 'every_n' => 1, 'every_unit' => 'month', 'payments' => 0, 'trial_days' => 7,
            'description' => 'A short video every week, a routine for your skin type, and members\' prices.'],
    ],
    'coupons' => [
        ['code' => 'GLOW10', 'kind' => 'percent', 'value' => 10, 'min_minor' => 0],
        ['code' => 'FREESHIP', 'kind' => 'shipping', 'value' => 0, 'min_minor' => 5000],
    ],
    'flows' => [
        'launch' => ['name' => 'Glow Serum launch', 'template' => 'upsell', 'product' => 'serum', 'steps' => [
            'sales' => ['slug' => 'glow-serum', 'doc' => $sales('For skin that looks tired', 'Brighter skin in **4 weeks**, or your money back'),
                // A split test: the same page with another headline. Studio says which sells more, and how sure it is.
                'b' => $sales('Made for humid Malaysian days', 'Dark spots look lighter in **4 weeks**, guaranteed')],
            'checkout' => ['slug' => 'glow-serum-order', 'settings' => ['products' => ['@serum'], 'bump' => '@gift', 'phone' => 'required', 'email' => 'required', 'address' => 'auto', 'coupons' => true],
                'doc' => ['blocks' => [
                    $b('text', ['heading' => 'Almost done', 'body' => 'Fill in your details and pick how to pay. It takes a minute.', 'align' => 'center']),
                    $b('checkout', ['heading' => '', 'button' => 'Complete my order', 'note' => 'Your details are safe with us. We never share them.'], 'plain', ['anchor' => 'order']),
                    $guarantee,
                ], 'meta' => ['title' => 'Your order', 'noindex' => true]]],
            'upsell' => ['slug' => 'glow-serum-offer', 'settings' => ['product' => '@mask'],
                'doc' => ['blocks' => [
                    $b('countdown', ['label' => 'This price is only on this page', 'mode' => 'visitor', 'minutes' => 10], 'dark'),
                    $b('hero', ['eyebrow' => 'Wait: your order isn\'t finished', 'heading' => 'Add the **Overnight Glow Mask** for RM 29',
                        'text' => 'The serum brightens by day; the mask keeps it working while you sleep. Together, buyers see results about a week sooner. Usually RM 45.', 'image' => 'pic:mask', 'layout' => 'split']),
                    $b('accept', ['yes' => 'Yes, add it to my order', 'no' => 'No thanks, I\'ll skip this', 'note' => 'One click. Nothing to type again.']),
                ], 'meta' => ['noindex' => true]]],
            'downsell' => ['slug' => 'glow-serum-travel', 'settings' => ['product' => '@travel'],
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'Fair enough. One last thing', 'heading' => 'How about the **travel size** for RM 19?',
                        'text' => 'The same serum in a 10 ml bottle for your handbag, the gym or your next trip back to kampung.', 'image' => 'pic:travel', 'layout' => 'split']),
                    $b('accept', ['yes' => 'Yes, add the travel size', 'no' => 'No thanks', 'note' => '']),
                ], 'meta' => ['noindex' => true]]],
            'thankyou' => ['slug' => 'glow-serum-thanks',
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'Thank you', 'heading' => 'Your order is confirmed', 'text' => 'We sent the details to your email too. Your Glow Serum ships within one working day.', 'layout' => 'center']),
                    $b('receipt', ['heading' => 'Your order', 'text' => '']),
                    $b('features', ['heading' => 'Get the most from it', 'style' => 'checks', 'items' => [
                        ['title' => 'Morning and night', 'text' => 'Two drops on clean skin, before your moisturiser.'],
                        ['title' => 'Sunscreen in the day', 'text' => 'Brighter skin stays brighter when you protect it.'],
                        ['title' => 'Give it 4 weeks', 'text' => 'Take a photo today and compare.'],
                    ]], 'soft'),
                ], 'meta' => ['noindex' => true]]],
        ]],
        'cod' => ['name' => 'Glow Serum COD order form', 'template' => 'cod', 'product' => 'serum', 'steps' => [
            'checkout' => ['slug' => 'order-glow-serum', 'settings' => ['products' => ['@serum', '@travel'], 'bump' => '@mask', 'phone' => 'required', 'email' => 'optional', 'address' => 'auto', 'coupons' => false, 'methods' => ['cod', 'bank-transfer']],
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'Pay when it arrives', 'heading' => 'Glow Serum, **cash on delivery**', 'text' => 'Order now, pay the rider when it reaches your door. 2 to 4 working days.', 'image' => 'pic:serum', 'layout' => 'split']),
                    $b('features', ['heading' => 'Why buyers choose it', 'style' => 'cards', 'items' => [
                        ['title' => 'Brighter in 2 weeks', 'text' => 'Vitamin C for skin that looks tired.'],
                        ['title' => 'Light and fresh', 'text' => 'Never sticky, even on hot days.'],
                        ['title' => 'Money back', 'text' => '30 days to change your mind.'],
                    ]]),
                    $reviews,
                    $b('checkout', ['heading' => 'Order now, pay on delivery', 'button' => 'Send my order', 'note' => 'We call or WhatsApp you to confirm before we ship.'], 'plain', ['anchor' => 'order']),
                ], 'meta' => ['title' => 'Glow Serum · Cash on delivery', 'image' => 'pic:serum', 'noindex' => false]]],
            'thankyou' => ['slug' => 'order-glow-serum-thanks',
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'Order received', 'heading' => 'Thank you! We\'ll confirm by WhatsApp', 'text' => 'Keep your phone near you: we message you before we ship, so nobody sends a parcel you didn\'t order.', 'layout' => 'center']),
                    $b('receipt', ['heading' => 'Your order', 'text' => '']),
                ], 'meta' => ['noindex' => true]]],
        ]],
        'club' => ['name' => 'Glow Club membership', 'template' => 'sales', 'product' => 'club', 'steps' => [
            'sales' => ['slug' => 'glow-club', 'doc' => ['blocks' => [
                $b('hero', ['eyebrow' => 'Glow Club', 'heading' => 'Your skin routine, **one short video a week**', 'text' => 'Join Glow Club for RM 19 a month: a 5-minute video every week, a routine for your skin type, and members\' prices on every product. Your first 7 days are free.',
                    'button' => 'Start my 7 free days', 'to' => 'next', 'note' => 'Cancel any time from your own page, in one click', 'image' => 'pic:club', 'layout' => 'split']),
                $b('features', ['heading' => 'What members get', 'style' => 'checks', 'items' => [
                    ['title' => 'A new video every week', 'text' => 'Five minutes, one habit. Week 1 opens the day you join.'],
                    ['title' => 'A routine for your skin', 'text' => 'Oily, dry, sensitive or in between.'],
                    ['title' => 'Members\' prices', 'text' => '15% off every Glow Lab product.'],
                ]], 'soft'),
                $b('offer', ['product' => '@club', 'heading' => 'Join Glow Club', 'body' => "- 7 days free, then RM 19 a month\n- Pay by card, or by FPX with a link each month\n- Cancel any time", 'button' => 'Start my free days', 'to' => 'next', 'note' => '']),
            ], 'meta' => ['title' => 'Glow Club · A skin routine that sticks', 'image' => 'pic:club', 'noindex' => false]]],
            'checkout' => ['slug' => 'glow-club-join', 'settings' => ['products' => ['@club'], 'phone' => 'optional', 'email' => 'required', 'address' => 'off', 'coupons' => false],
                'doc' => ['blocks' => [
                    $b('text', ['heading' => 'Start your 7 free days', 'body' => 'Nothing to pay today. We remind you before your first payment.', 'align' => 'center']),
                    $b('checkout', ['heading' => '', 'button' => 'Start my free days', 'note' => ''], 'plain', ['anchor' => 'order']),
                ], 'meta' => ['noindex' => true]]],
            'thankyou' => ['slug' => 'glow-club-welcome',
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'Welcome to Glow Club', 'heading' => 'You\'re in. Week 1 is open now', 'text' => 'Open it from the link below, or any time from the email we sent you. No password needed.', 'layout' => 'center']),
                    $b('receipt', ['heading' => 'Your membership', 'text' => '']),
                ], 'meta' => ['noindex' => true]]],
        ], 'add' => [
            ['kind' => 'page', 'name' => 'Week 1: your morning routine', 'slug' => 'club-week-1', 'settings' => ['members' => ['@club'], 'drip_days' => 0],
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'Glow Club · Week 1', 'heading' => 'Your **3-minute** morning routine', 'text' => 'Three steps, in this order. Do them every morning this week, and take a photo on day 1.', 'image' => 'pic:club', 'layout' => 'split']),
                    $b('features', ['heading' => 'The steps', 'style' => 'cards', 'items' => [
                        ['title' => '1. Rinse, don\'t scrub', 'text' => 'Lukewarm water and a gentle cleanser. Pat dry.'],
                        ['title' => '2. Two drops of serum', 'text' => 'Press them in with your palms; don\'t rub.'],
                        ['title' => '3. Sunscreen, always', 'text' => 'Even indoors near a window. SPF 30 or more.'],
                    ]]),
                    $b('text', ['heading' => 'Next week', 'body' => 'Week 2 opens 7 days after you joined: your night routine.', 'align' => 'left'], 'soft'),
                ], 'meta' => ['title' => 'Glow Club · Week 1']]],
            ['kind' => 'page', 'name' => 'Week 2: your night routine', 'slug' => 'club-week-2', 'settings' => ['members' => ['@club'], 'drip_days' => 7],
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'Glow Club · Week 2', 'heading' => 'Your night routine', 'text' => 'Skin repairs while you sleep. Help it with these four steps.', 'layout' => 'center']),
                    $b('features', ['heading' => 'The steps', 'style' => 'checks', 'items' => [
                        ['title' => 'Take everything off', 'text' => 'Sunscreen and make-up first, then cleanse.'],
                        ['title' => 'Serum, two drops', 'text' => 'The same as the morning.'],
                        ['title' => 'Seal it in', 'text' => 'A thin layer of Overnight Glow Mask, two or three nights a week.'],
                        ['title' => 'Clean pillowcase', 'text' => 'Change it twice a week. It matters more than you\'d think.'],
                    ]]),
                ], 'meta' => ['title' => 'Glow Club · Week 2']]],
        ]],
        'lead' => ['name' => 'Free 7-day routine guide', 'template' => 'lead', 'product' => null, 'steps' => [
            'optin' => ['slug' => 'free-routine-guide', 'settings' => ['phone' => 'optional', 'tags' => 'guide'],
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'Free guide', 'heading' => 'The **7-day** routine for brighter skin', 'text' => 'A one-page plan for every morning and night of the week, with what to use and what to skip. Sent to your email.', 'image' => 'pic:guide', 'layout' => 'split']),
                    $b('optin', ['heading' => 'Where should we send it?', 'text' => '', 'button' => 'Send me the guide', 'note' => 'One email a week at most. Leave whenever you like.'], 'soft'),
                ], 'meta' => ['title' => 'Free guide · The 7-day routine for brighter skin', 'image' => 'pic:guide', 'noindex' => false]]],
            'thankyou' => ['slug' => 'free-routine-guide-sent',
                'doc' => ['blocks' => [
                    $b('hero', ['eyebrow' => 'On its way', 'heading' => 'Check your email', 'text' => 'Your guide is in your inbox. If it isn\'t there in 5 minutes, look in Promotions or Spam.', 'layout' => 'center']),
                ], 'meta' => ['noindex' => true]]],
        ]],
    ],
];
