<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The access export of a customer (AVG): everything the app knows of the person in one Excel file. Administrators only.
 */
final class PrivacyExportController
{
    public function __invoke(Request $request, Customer $customer, PersonDataService $personData, AuditLog $audit): Response
    {
        AdminOnly::orForbidden($request);
        /** @var User $actor */
        $actor = $request->user();

        $file = $personData->export($customer);
        $audit->record('klanten.customer_exported', $actor->id, ['target' => $customer->id]);

        return new Response($file, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="inzage-'.substr($customer->id, 0, 8).'-'.now()->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
