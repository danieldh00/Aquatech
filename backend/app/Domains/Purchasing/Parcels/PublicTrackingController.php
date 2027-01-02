<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Settings\CompanyProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The page where a supplier enters tracking links, without sign-in (Melding: TAK-0650). The token travels only in the header
 * `X-Tracking-Token`. Any link that does not work gives the same 404. The answer holds our name and our order number,
 * nothing else: no customer, address, lines, prices, and not the links that were sent before.
 */
final class PublicTrackingController
{
    public function show(Request $request, CompanyProfile $profile): JsonResponse
    {
        return self::json(['number' => $this->order($request)->number, 'company' => $profile->get()['name']]);
    }

    public function store(Request $request, Parcels $parcels, SupplierTrackingNotice $notice): JsonResponse
    {
        // First the link, then the input: a wrong link never tells that the input was read.
        $order = $this->order($request);
        $added = $parcels->addFromSupplier($order, app(SupplierTrackingRequest::class)->parcels());
        if ($added < 0) {
            return new JsonResponse(['message' => 'This order already has the maximum number of parcels. Please contact us.', 'code' => 'too_many'], 409, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
        }
        if ($added > 0) {
            $notice->send($order, $added);
        }

        return self::json(['ok' => true]);
    }

    private function order(Request $request): PurchaseOrder
    {
        $token = $request->header('X-Tracking-Token');

        return (is_string($token) ? SupplierLinks::find($token) : null) ?? throw new NotFoundHttpException;
    }

    /** @param  array<string, mixed>  $data */
    private static function json(array $data): JsonResponse
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
