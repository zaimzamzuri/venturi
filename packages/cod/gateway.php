<?php
// Cash on delivery: nothing is charged online. The order is placed as "awaiting payment", the
// buyer pays the courier, and you mark the order paid in Studio > Orders once the money is in.
//
// Protection against parcels nobody takes: buyers can be asked to confirm before you send (a
// WhatsApp message or the order email, with a link: Confirm or Cancel), orders nobody confirmed can
// be cancelled after a few days, and numbers with parcels sent back before can be turned away.

declare(strict_types=1);

namespace Pkg\Cod;

use Venturi\Orders;

final class Gateway extends \Venturi\PaymentGateway
{
    public function fields(): array
    {
        return [
            ['key' => 'instructions', 'label' => 'What the buyer reads', 'type' => 'textarea',
                'default' => "Please have {total} ready in cash for the courier.\nWe will message you on {phone} before delivery.",
                'help' => 'On the thank-you page and in the order email. Can use {total} {order} {name} {phone}.'],
            ['key' => 'confirm', 'label' => 'Ask buyers to confirm before you send', 'type' => 'toggle', 'default' => '0',
                'help' => 'New orders wait in Orders › To confirm. Each has a WhatsApp button with a message and a link: the buyer taps Confirm or Cancel. Fake orders and wrong numbers never confirm, so you don\'t pay to ship them.'],
            ['key' => 'confirm_email', 'label' => 'Ask in the order email too', 'type' => 'toggle', 'default' => '1',
                'help' => 'A Confirm button in the email buyers get when they order (when they gave an email and confirming is on).'],
            ['key' => 'cancel_after', 'label' => 'Orders nobody confirmed', 'type' => 'select', 'default' => '0',
                'options' => ['0' => 'Keep them', '2' => 'Cancel after 2 days', '3' => 'Cancel after 3 days', '7' => 'Cancel after 7 days'],
                'help' => 'Cancelled orders put their items back in stock. Only when confirming is on, and never once an order is marked sent.'],
            ['key' => 'refuse_after', 'label' => 'Numbers with parcels sent back', 'type' => 'select', 'default' => '0',
                'options' => ['0' => 'Warn me on the order', '1' => 'Turn away after 1', '2' => 'Turn away after 2', '3' => 'Turn away after 3'],
                'help' => 'Counts orders marked Returned, and cash-on-delivery orders cancelled before they were paid, in all your stores. Turned away, the buyer is asked to pick another way to pay.'],
            ['key' => 'blocked', 'label' => 'Numbers to turn away', 'type' => 'textarea', 'placeholder' => "+60 12 345 6789\n013-456 7890",
                'help' => 'One per line, with or without the country code. They can still pay another way.'],
        ];
    }

    public function start(array $payment): array
    {
        throw new \LogicException('Cash on delivery takes no online payment.');
    }

    public function confirm(array $request): ?array
    {
        return null;
    }

    public function instructions(array $order): string
    {
        return strtr($this->setting('instructions'), [
            '{total}' => $this->price((int) $order['total_minor'], (string) $order['currency']),
            '{order}' => '#' . $order['number'],
            '{name}' => (string) $order['name'],
            '{phone}' => (string) $order['phone'],
        ]);
    }

    /** A number on the list, or with as many parcels sent back as the setting allows. */
    public function turnsAway(array $buyer): bool
    {
        $phone = (string) ($buyer['phone'] ?? '');
        $key = Orders::phoneKey($phone);
        if ($key === '') {
            return false;
        }
        // Last 9 digits compared: "+60 12-345 6789" and "012 345 6789" are the same number.
        foreach (preg_split('/\R/', $this->setting('blocked')) ?: [] as $line) {
            if (Orders::phoneKey($line) === $key) {
                return true;
            }
        }
        $limit = (int) $this->setting('refuse_after');
        if ($limit < 1) {
            return false;
        }
        $h = Orders::history(Orders::phone($phone));
        return $h['returned'] + $h['refused'] >= $limit;
    }

    /** True when buyers are asked to confirm before their order is sent. */
    public function asksToConfirm(): bool
    {
        return $this->setting('confirm') === '1';
    }

    public function asksInEmail(): bool
    {
        return $this->asksToConfirm() && $this->setting('confirm_email') === '1';
    }

    /** Days after which orders nobody confirmed are cancelled (0: never). */
    public function cancelAfter(): int
    {
        return $this->asksToConfirm() ? (int) $this->setting('cancel_after') : 0;
    }
}
