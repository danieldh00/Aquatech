<?php

namespace Tests\Unit\Mail;

use PHPUnit\Framework\TestCase;

/**
 * Guard: every mail class of the app is either editable in Beheer > Mail-opmaak (its text class asks
 * `MailTexts::resolve` and has a line in `MailTemplateCatalog`) or on the list of exceptions with a reason. A new mail
 * that is on neither list fails here, so a future mail cannot be forgotten.
 */
final class MailTemplateCoverageTest extends TestCase
{
    /** Mails whose text is editable. */
    private const array EDITABLE = ['AccountMail', 'BusinessDecisionMail', 'OrderConfirmationMail', 'OrderPaymentReminderMail', 'OrderCancelledMail', 'ShipmentMail', 'ReturnStatusMail', 'StockAlertMail', 'AppointmentMail', 'PurchaseOrderMail', 'QuoteDecisionMail'];

    /** Mails that are not editable here, with the reason. Move one to EDITABLE when it gets a template. */
    private const array EXCEPTIONS = [
        'AppInviteMail' => 'fixed install steps for the mobile app (iPhone/Android), Melding: TAK-0036',
        'AppointmentAnsweredMail' => 'notice to the company, text built in code',
        'BusinessRequestMail' => 'notice to the company, text built in code',
        'ConfirmationMail' => 'text edited in the settings of the website',
        'ContactMail' => 'notice to the company',
        'DrawingSubmittedMail' => 'notice to the company',
        'InvoiceMail' => 'text edited in the invoice settings',
        'LatePaymentMail' => 'text built in code (refund wording per reason)',
        'MonitoringMail' => 'technical notice to the administrator',
        'NewsMail' => 'text is the news message itself',
        'OrderNoticeMail' => 'notice to the company',
        'PaymentReminderMail' => 'text edited in the invoice settings',
        'QuoteMail' => 'text edited in the quote settings',
        'QuoteRequestMail' => 'notice to the company',
        'RecipientsChangedMail' => 'security notice, fixed text',
        'RenderedMail' => 'wrapper of an already rendered mail',
        'SalesShipmentMail' => 'text built in code (delivery moments, TAK-0034)',
        'SeasonReminderMail' => 'text edited in the season reminder settings',
        'SecurityChangeMail' => 'security notice, fixed text',
        'ServiceRequestMail' => 'notice to the company',
        'SetPasswordMail' => 'text built in code (employee invitation)',
        'ShipmentProofMail' => 'text built in code (proof of delivery)',
        'SupplierTrackingNoticeMail' => 'notice to the company',
        'TestMail' => 'test mail of the mail connection',
        'TransportOrderMail' => 'text built in code (supplier order)',
        'WrongCodesMail' => 'security notice, fixed text',
    ];

    public function test_every_mail_is_editable_or_an_exception(): void
    {
        /** @var list<string> $found */
        $found = [];
        foreach ((array) glob(dirname(__DIR__, 3).'/app/Domains/*/{,*/,*/*/}*.php', GLOB_BRACE) as $path) {
            if (is_string($path) && preg_match('/\bextends\s+Mailable\b/', (string) file_get_contents($path)) === 1) {
                $found[] = basename($path, '.php');
            }
        }
        /** @var list<string> $known */
        $known = [...self::EDITABLE, ...array_map('strval', array_keys(self::EXCEPTIONS))];
        $this->assertSame([], array_values(array_diff($found, $known)), 'A new mail must be made editable (MailTemplateCatalog + MailTexts::resolve) or get a reason in EXCEPTIONS.');
        $this->assertSame([], array_values(array_diff($known, $found)), 'A mail on the lists no longer exists: remove it.');
    }
}
