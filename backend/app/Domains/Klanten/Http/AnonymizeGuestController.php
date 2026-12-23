<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\KlantenText;
use App\Domains\Klanten\PersonData\PersonDataService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Erases a webshop guest without customer card on request (AVG, Melding: TAK-0334): the orders of that e-mail address
 * and what hangs on them are anonymised, final invoices stay (fiscal retention). Cannot be undone, so: only an
 * administrator, with the password again and the address typed, never while an order is still open.
 */
final class AnonymizeGuestController
{
    public function __invoke(GuestPrivacyRequest $request, PersonDataService $personData, AuditLog $audit): JsonResponse
    {
        AdminOnly::orForbidden($request);
        /** @var User $actor */
        $actor = $request->user();
        $hash = hash('sha256', $request->email());

        if (! Hash::check($request->string('password')->toString(), $actor->password)) {
            $audit->record('klanten.guest_erase_refused', $actor->id, ['email_hash' => $hash, 'reason' => 'password']);
            throw ValidationException::withMessages(['password' => [KlantenText::get('erase_password_wrong')]]);
        }
        $blockers = $personData->guestBlockers($request->email());
        if ($blockers !== []) {
            throw ValidationException::withMessages(['email' => $blockers]);
        }

        $counts = $personData->anonymizeGuest($request->email());
        if (($counts['web_orders'] ?? 0) === 0 && ($counts['invoices'] ?? 0) === 0 && ($counts['kept_invoices'] ?? 0) === 0 && ($counts['shop_stock_alerts'] ?? 0) === 0 && ($counts['work_orders'] ?? 0) === 0) {
            throw ValidationException::withMessages(['email' => [KlantenText::get('erase_guest_nothing')]]);
        }
        $audit->record('klanten.guest_erased', $actor->id, ['email_hash' => $hash, ...$counts]);

        return new JsonResponse(['counts' => $counts]);
    }
}
