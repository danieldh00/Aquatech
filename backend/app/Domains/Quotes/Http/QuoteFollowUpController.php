<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailAccount;
use App\Domains\Quotes\FollowUp\QuoteFollowUpSettings;
use App\Domains\Quotes\QuoteLink;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The settings of the quote follow-up with what they wait for: the module, a mail account and the public address
 * (ADR 0133). Switching on and off is the module "Automatische opvolging", saved together with the days.
 */
final class QuoteFollowUpController
{
    public function __construct(
        private readonly QuoteFollowUpSettings $settings,
        private readonly Modules $modules,
        private readonly MailAccount $mail,
        private readonly QuoteLink $link,
    ) {}

    public function show(): JsonResponse
    {
        return new JsonResponse($this->payload($this->settings->get()));
    }

    public function update(QuoteFollowUpRequest $request, AuditLog $audit): JsonResponse
    {
        $saved = $this->settings->save($request->safe()->only(['after_days', 'max_reminders']));
        $this->modules->update([QuoteFollowUpSettings::MODULE => $request->boolean('enabled')]);
        $user = $request->user();
        $audit->record('offerte_opvolging_gewijzigd', $user instanceof User ? $user->id : null, ['aan' => $request->boolean('enabled')]);

        return new JsonResponse($this->payload($saved));
    }

    /**
     * @param  array{after_days: int, max_reminders: int}  $settings
     * @return array<string, mixed>
     */
    private function payload(array $settings): array
    {
        return [
            ...$settings,
            'enabled' => $this->modules->isOn(QuoteFollowUpSettings::MODULE),
            'quotes_on' => $this->modules->isOn('offertes'),
            'mail_ready' => $this->mail->source() !== 'none',
            'address_ready' => $this->link->base() !== '',
        ];
    }
}
