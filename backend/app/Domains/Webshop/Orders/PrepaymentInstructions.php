<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Webshop\PaymentOptions;

/**
 * How a prepaid sales order is paid (Melding: TAK-0371): what is due, the bank account of its kind of sale (the
 * same one as on the invoice) and whether the customer can pay it online in the shop. For the mail and for the order page of the customer.
 *
 * @phpstan-type Instructions array{amount_cents: int, transfer: string, online: bool}
 */
final class PrepaymentInstructions
{
    public function __construct(private readonly OrderAmountDue $due, private readonly InvoiceSettings $invoices, private readonly PaymentGateway $gateway, private readonly PaymentOptions $options) {}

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
