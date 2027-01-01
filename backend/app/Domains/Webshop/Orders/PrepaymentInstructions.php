<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Pdf\EpcQr;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Quotes\Quote;
use App\Domains\Webshop\PaymentOptions;

/**
 * How an order that is paid up front is paid (Melding: TAK-0371, and TAK-0660 for the shop): what is due, the bank account of its kind of sale (the
 * same one as on the invoice) and whether the customer can pay it online in the shop. For the mail and for the order page of the customer.
 *
 * @phpstan-type Instructions array{amount_cents: int, transfer: string, online: bool}
 */
final class PrepaymentInstructions
{
    public function __construct(private readonly OrderAmountDue $due, private readonly InvoiceSettings $invoices, private readonly PaymentGateway $gateway, private readonly PaymentOptions $options) {}

    /**
     * Whether the shop can offer a bank transfer: only with an IBAN and an account holder to show (Melding: TAK-0660). A
     * shop order has no quote, so it is always Handel.
     */
    public function transferReady(): bool
    {
        return $this->invoices->profile(Quote::TRADE)['iban'] !== '' && $this->invoices->payee(Quote::TRADE) !== '';
    }

    /**
     * The payment code that a banking app scans, as on the invoice: the width in modules and the dark ones as one SVG
     * path. Null when there is nothing to transfer now.
     *
     * @return array{size: int, path: string}|null
     */
    public function qr(WebOrder $order): ?array
    {
        if ($order->status !== WebOrder::NEW || $order->pay_status === WebOrder::PAY_PAID || $this->due->depositOpen($order)) {
            return null;
        }
        $kind = DocumentKind::find('web_orders', $order->id);
        $profile = $this->invoices->profile($kind);
        $payload = EpcQr::payload($this->invoices->payee($kind), $profile['iban'], $profile['bic'], $this->due->cents($order), $order->number);
        if ($payload === null) {
            return null;
        }
        $matrix = EpcQr::matrix($payload);
        $path = '';
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                $path .= $dark ? "M{$x} {$y}h1v1h-1z" : '';
            }
        }

        return ['size' => count($matrix), 'path' => $path];
    }

    /**
     * @return Instructions `transfer` is empty while no bank account is filled in and no deposit is open; online needs a shop account.
     */
    public function of(WebOrder $order): array
    {
        $kind = DocumentKind::find('web_orders', $order->id);
        $iban = $this->invoices->profile($kind)['iban'];
        $payee = $this->invoices->payee($kind);
        $cents = $this->due->cents($order);

        if ($cents <= 0) {
            return ['amount_cents' => 0, 'transfer' => 'De aanbetaling op de offerte dekt deze bestelling: je betaalt niets extra.', 'online' => false];
        }

        // No payment for the order counts before the deposit is paid (OrderPayments), so that one is asked first
        // (Melding: TAK-0444).
        $depositFirst = $this->due->depositOpen($order);

        $transfer = $iban === '' ? '' : 'Maak '.OrderConfirmationText::euro($cents).' over naar '.$iban.($payee === '' ? '' : ' ten name van '.$payee).', onder vermelding van '.$order->number.'.';
        if ($depositFirst) {
            $transfer = 'Betaal eerst de factuur van de aanbetaling op de offerte. Daarna betaal je deze bestelling. '.($transfer === '' ? 'We sturen je daarvoor de betaalgegevens.' : $transfer);
        }

        return [
            'amount_cents' => $cents,
            'transfer' => $transfer,
            'online' => ! $depositFirst && $order->customer_id !== null && $this->options->onlineOn() && $this->gateway->available(),
        ];
    }
}
