<?php

namespace App\Domains\CustomerNotes\Http;

use App\Domains\CustomerNotes\CustomerNote;
use App\Domains\CustomerNotes\CustomerNotes;
use App\Domains\Klanten\Customer;
use App\Models\User;
use App\Support\Http\Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customer notes (Melding: TAK-0343). Writing (the mobile app) needs the right `pwa.klanten`; reading and handling
 * (customer card, Klanten > Notities) need `klanten`. All routes need the module part `pwa-klantnotities`.
 */
final class CustomerNotesController
{
    public function __construct(private readonly CustomerNotes $notes) {}

    /** GET /api/customers/{customer}/notes */
    public function forCustomer(Customer $customer): JsonResponse
    {
        return new JsonResponse(['notes' => $this->notes->forCustomer($customer)], 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/customers/{customer}/notes; with an `Idempotency-Key` a repeated save returns the first note. */
    public function store(CustomerNoteRequest $request, Customer $customer): JsonResponse
    {
        abort_if($customer->anonymized_at !== null, 404);
        $actor = $this->actor($request);
        $kind = $request->string('kind')->toString();
        $body = $request->string('body')->toString();
        $forInput = $request->input('for_user_id');
        $forUserId = is_string($forInput) && $forInput !== '' ? $forInput : null;
        $fingerprint = hash('sha256', implode('|', [$customer->id, $kind, $body, $forUserId ?? '']));

        return Idempotency::once($request, 'customer-notes.store', $actor->id, $fingerprint, fn (): JsonResponse => new JsonResponse(
            CustomerNotes::describe($this->notes->add($actor, $customer, $kind, $body, $forUserId)),
            201,
        ));
    }

    /** GET /api/customer-notes?filter=mine|open|handled: the inbox with the counters. */
    public function inbox(Request $request): JsonResponse
    {
        $filter = $request->query('filter');
        $actor = $this->actor($request);

        return new JsonResponse([
            'notes' => $this->notes->inbox($actor, is_string($filter) && in_array($filter, CustomerNotes::FILTERS, true) ? $filter : 'mine'),
            'counts' => $this->notes->counts($actor),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /api/customer-notes/counts: the counters of the menu. */
    public function counts(Request $request): JsonResponse
    {
        return new JsonResponse($this->notes->counts($this->actor($request)), 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /api/customer-notes/colleagues: who a note can be for (mobile app form). */
    public function colleagues(): JsonResponse
    {
        return new JsonResponse($this->notes->colleagues(), 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/customer-notes/{note}/handle */
    public function handle(Request $request, CustomerNote $note): JsonResponse
    {
        return new JsonResponse(CustomerNotes::describe($this->notes->handle($note, $this->actor($request))));
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
