<?php
// Cash on delivery: nothing is charged online. The order is placed as "awaiting payment", the
// buyer pays the courier, and you mark the order paid in Studio > Orders once the money is in.

declare(strict_types=1);

namespace Pkg\Cod;

final class Gateway extends \Venturi\PaymentGateway
{
    public function fields(): array
    {
        return [
            ['key' => 'instructions', 'label' => 'What the buyer reads', 'type' => 'textarea',
                'default' => "Please have {total} ready in cash for the courier.\nWe will message you on {phone} before delivery.",
                'help' => 'On the thank-you page and in the order email. Can use {total} {order} {name} {phone}.'],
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
}
