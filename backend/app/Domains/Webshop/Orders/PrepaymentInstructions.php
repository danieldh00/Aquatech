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
     * @return Instructions `transfer` is empty while no bank account is filled in; online needs a shop account.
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

        return [
            'amount_cents' => $cents,
            'transfer' => $iban === '' ? '' : 'Maak '.OrderConfirmationText::euro($cents).' over naar '.$iban.($payee === '' ? '' : ' ten name van '.$payee).', onder vermelding van '.$order->number.'.',
            'online' => $order->customer_id !== null && $this->options->onlineOn() && $this->gateway->available(),
        ];
    }
}
