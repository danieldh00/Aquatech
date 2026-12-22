<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\PersonData\PersonDataService;
use App\Models\User;
use Illuminate\Http\Response;

/**
 * The access export of a webshop guest without customer card, found by e-mail address (AVG, Melding: TAK-0334): the
 * orders, deliveries, stock alerts and invoices of that address in one Excel file. Administrators only.
 */
final class GuestPrivacyExportController
{
    public function __invoke(GuestPrivacyRequest $request, PersonDataService $personData, AuditLog $audit): Response
    {
        AdminOnly::orForbidden($request);
        /** @var User $actor */
        $actor = $request->user();

        $file = $personData->exportGuest($request->email());
        $audit->record('klanten.guest_exported', $actor->id, ['email_hash' => hash('sha256', $request->email())]);

        return new Response($file, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="inzage-gast-'.now()->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
