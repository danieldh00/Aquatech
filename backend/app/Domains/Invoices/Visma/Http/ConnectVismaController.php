<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\Visma\VismaConnector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Start of connecting: the address of the sign-in page of Visma; the browser goes there and comes back on the
 * return page of the SPA.
 */
final class ConnectVismaController
{
    public function __invoke(Request $request, VismaConnector $connector): JsonResponse
    {
        return new JsonResponse(['url' => $connector->authorizeUrl(Origin::user($request))]);
    }
}
