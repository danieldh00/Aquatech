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
    private const array EDITABLE = ['AccountMail', 'OrderConfirmationMail', 'OrderPaymentReminderMail', 'ShipmentMail', 'ReturnStatusMail', 'StockAlertMail'];

    /** Mails that are not editable here, with the reason. Move one to EDITABLE when it gets a template. */
    private const array EXCEPTIONS = [
        'AppointmentAnsweredMail' => 'notice to the company, text built in code',
        'AppointmentMail' => 'customer text built in code (planning)',
        'BusinessDecisionMail' => 'own text setting of the business approval',
        'BusinessRequestMail' => 'notice to the company, text built in code',
        'ContactMail' => 'notice to the company',
        'DrawingSubmittedMail' => 'notice to the company',
        'InvoiceMail' => 'text edited in the invoice settings',
        'LatePaymentMail' => 'text built in code (refund wording per reason)',
        'MonitoringMail' => 'technical notice to the administrator',
        'NewsMail' => 'text is the news message itself',
        'OrderNoticeMail' => 'notice to the company',
        'PaymentReminderMail' => 'text edited in the invoice settings',
        'PurchaseOrderMail' => 'text built in code (supplier order)',
        'QuoteDecisionMail' => 'text built in code, answer to a quote',
        'QuoteMail' => 'text edited in the quote settings',
        'QuoteRequestMail' => 'notice to the company',
        'RenderedMail' => 'wrapper of an already rendered mail',
        'SeasonReminderMail' => 'text edited in the season reminder settings',
        'SecurityChangeMail' => 'security notice, fixed text',
        'ServiceRequestMail' => 'notice to the company',
        'SetPasswordMail' => 'text built in code (employee invitation)',
        'ShipmentProofMail' => 'text built in code (proof of delivery)',
        'SupplierTrackingMail' => 'text built in code',
        'TestMail' => 'test mail of the mail connection',
        'TransportOrderMail' => 'text built in code (supplier order)',
    ];

    public function test_every_mail_is_editable_or_an_exception(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3).'/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && preg_match('/\bextends\s+Mailable\b/', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = $file->getBasename('.php');
            }
        }
        $known = [...self::EDITABLE, ...array_keys(self::EXCEPTIONS)];
        $this->assertSame([], array_values(array_diff($found, $known)), 'A new mail must be made editable (MailTemplateCatalog + MailTexts::resolve) or get a reason in EXCEPTIONS.');
        $this->assertSame([], array_values(array_diff($known, $found)), 'A mail on the lists no longer exists: remove it.');
    }
}
