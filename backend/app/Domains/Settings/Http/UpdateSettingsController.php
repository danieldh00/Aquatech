<?php

namespace App\Domains\Settings\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\Microsoft\MicrosoftLogin;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Saves changed general settings in one transaction and answers with the new overview. The audit log names the
 * changed keys, never a value (so never a secret); only whether the second step is left to Microsoft is written down (ADR 0183).
 */
final class UpdateSettingsController
{
    public function __invoke(UpdateSettingsRequest $request, Settings $settings, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $values = $request->values();
        // The end date belongs to the old secret: a new one without its own date has none.
        foreach (['mailGraphSecret', 'microsoftLoginSecret'] as $secret) {
            if (array_key_exists($secret, $values) && ! array_key_exists($secret.'Until', $values)) {
                $values[$secret.'Until'] = '';
            }
        }
        // Leaving the second step to Microsoft was decided for one tenant: another tenant starts without it, unless ticked in the same save (ADR 0183).
        $tenant = $values['microsoftLoginTenantId'] ?? null;
        if (is_string($tenant) && (new MicrosoftLogin)->isOtherTenant($tenant) && ! array_key_exists('microsoftLoginTrustMfa', $values)) {
            $values['microsoftLoginTrustMfa'] = false;
        }

        DB::transaction(function () use ($values, $settings): void {
            foreach ($values as $key => $value) {
                $settings->set($key, $value);
            }
        });
        if ($values !== []) {
            $audit->record('settings.updated', $actor->id, ['keys' => implode(',', array_keys($values))]
                + (array_key_exists('microsoftLoginTrustMfa', $values) ? ['left_to_microsoft' => $values['microsoftLoginTrustMfa'] === true] : []));
        }

        return new JsonResponse(['data' => $settings->view()]);
    }
}
