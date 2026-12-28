<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Visma\VismaError;
use App\Domains\Invoices\Visma\VismaLogbook;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use Illuminate\Http\JsonResponse;

/**
 * Saves the app registration. The tokens belong to the old registration: another app, environment or secret only
 * after disconnecting. From sandbox to production everything that points to the test administration goes, and back to
 * sandbox is refused once the real administration knows invoices or customers. The log names the changed fields, never a value or the secret.
 */
final class UpdateVismaAppController
{
    public function __invoke(VismaAppRequest $request, VismaSettings $settings, VismaSync $sync, InvoiceSettings $invoicing, VismaLogbook $log, AuditLog $audit): JsonResponse
    {
        $input = $request->validated();
        $current = $settings->app();
        $next = VismaSettings::cleanApp($input);
        $secret = is_string($input['client_secret'] ?? null) ? trim($input['client_secret']) : '';
        $clear = ($input['clear_secret'] ?? false) === true;
        $changesApp = $next['client_id'] !== $current['client_id'] || $next['environment'] !== $current['environment'] || $secret !== '' || $clear;
        if ($changesApp && $settings->connected()) {
            throw new VismaError('disconnect_first', 'Verbreek eerst de verbinding met Visma voordat je de app-gegevens wijzigt; verbind daarna opnieuw.', 409);
        }
        $changed = array_keys(array_filter($next, static fn (string $value, string $field): bool => $value !== $current[$field], ARRAY_FILTER_USE_BOTH));
        if ($secret !== '') {
            $changed[] = 'client_secret';
        } elseif ($clear) {
            $changed[] = 'client_secret (gewist)';
        }
        $forgotten = $sync->changeApp($current['environment'], $next['environment'], static function () use ($settings, $next, $secret, $clear): void {
            $settings->saveApp($next);
            if ($secret !== '' || $clear) {
                $settings->setClientSecret($secret);
            }
        });
        if ($forgotten) {
            $log->record('instelling', true, 'Testadministratie losgelaten: koppelingen van facturen en klanten, gekozen artikelen en betalingstermijn gewist', '', '', Origin::of($request));
        }
        if ($changed !== []) {
            $log->record('instelling', true, 'App-gegevens bij Visma gewijzigd: '.implode(', ', $changed), '', '', Origin::of($request));
            $audit->record('visma_app_gewijzigd', Origin::user($request)->id, ['fields' => implode(', ', $changed)]);
        }

        return new JsonResponse(VismaView::payload($sync, $settings, $invoicing));
    }
}
