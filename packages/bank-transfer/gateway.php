<?php
// Bank transfer: the buyer sends the money to your account using the order number as the
// reference. The order waits as "awaiting payment" until you mark it paid in Studio > Orders.

declare(strict_types=1);

namespace Pkg\BankTransfer;

final class Gateway extends \Venturi\PaymentGateway
{
    public function fields(): array
    {
        return [
            ['key' => 'bank', 'label' => 'Bank', 'type' => 'text', 'placeholder' => 'Maybank', 'required' => true],
            ['key' => 'account_name', 'label' => 'Account name', 'type' => 'text', 'placeholder' => 'Glow Lab Sdn Bhd', 'required' => true],
            ['key' => 'account_number', 'label' => 'Account number (or IBAN)', 'type' => 'text', 'placeholder' => '5123 4567 8901', 'required' => true],
            ['key' => 'instructions', 'label' => 'What the buyer reads', 'type' => 'textarea',
                'default' => "Transfer {total} to:\n{bank}\n{account_name}\n{account_number}\n\nUse {order} as the reference, then reply to the order email with your receipt.",
                'help' => 'On the thank-you page and in the order email. Can use {total} {order} {name} {bank} {account_name} {account_number}.'],
        ];
    }

    public function start(array $payment): array
    {
        throw new \LogicException('A bank transfer takes no online payment.');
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
            '{bank}' => $this->setting('bank'),
            '{account_name}' => $this->setting('account_name'),
            '{account_number}' => $this->setting('account_number'),
        ]);
    }
}
