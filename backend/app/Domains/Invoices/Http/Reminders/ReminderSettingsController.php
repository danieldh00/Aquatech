<?php

namespace App\Domains\Invoices\Http\Reminders;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Reminders\PaymentReminderSettings;
use App\Domains\Mail\MailAccount;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The payment reminder settings with what they wait for: the module, mail settings and an IBAN (ADR 0053).
 */
final class ReminderSettingsController
{
    public function __construct(
        private readonly PaymentReminderSettings $settings,
        private readonly Modules $modules,
        private readonly MailAccount $mail,
        private readonly InvoiceSettings $invoiceSettings,
    ) {}

    public function show(): JsonResponse
    {
        return new JsonResponse($this->payload($this->settings->get()));
    }

    public function update(ReminderSettingsRequest $request, AuditLog $audit): JsonResponse
    {
        $saved = $this->settings->save($request->validated());
        $user = $request->user();
        $audit->record('betalingsherinneringen_gewijzigd', $user instanceof User ? $user->id : null);

        return new JsonResponse($this->payload($saved));
    }

    /**
     * @param  array{stop_after_days: int, steps: list<array{key: string, title: string, enabled: bool, days: int, subject: string, text: string, installation_subject: string, installation_text: string}>}  $settings
     * @return array<string, mixed>
     */
    private function payload(array $settings): array
    {
        return [
            ...$settings,
            'module_on' => $this->modules->isOn(PaymentReminderSettings::MODULE),
            'mail_ready' => $this->mail->source() !== 'none',
            'iban_ready' => count($this->invoiceSettings->kindsWithIban()) === count(DocumentLayout::KINDS),
            'placeholders' => ['klant', 'nummer', 'datum', 'vervaldatum', 'bedrag', 'iban', 'dagen_te_laat', 'betaallink', 'bedrijf'],
        ];
    }
}
