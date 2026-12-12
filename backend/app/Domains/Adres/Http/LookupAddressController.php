<?php

namespace App\Domains\Adres\Http;

use App\Domains\Adres\AddressLookup;
use App\Domains\Adres\AddressUnavailable;
use Illuminate\Http\JsonResponse;

/**
 * Finds the address of a postcode and house number for the address fields in the forms. Reads only; for every signed-in
 * user. Answer: `found` and, when found, the address in parts and as the two-line text to store.
 */
final class LookupAddressController
{
    public function __invoke(LookupAddressRequest $request, AddressLookup $lookup): JsonResponse
    {
        try {
            $address = $lookup->find(
                $request->string('postcode')->toString(),
                $request->string('house_number')->toString(),
                $request->string('suffix')->toString(),
            );
        } catch (AddressUnavailable) {
            return new JsonResponse(['message' => __('adres.lookup_unavailable')], 503);
        }

        return (new JsonResponse($address === null ? ['found' => false, 'message' => __('adres.lookup_not_found')] : ['found' => true, ...$address->toArray()]))
            ->header('Cache-Control', 'no-store');
    }
}
