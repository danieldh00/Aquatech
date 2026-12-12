<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\Visma\VismaLogbook;
use Illuminate\Http\JsonResponse;

/**
 * The log of the connection, newest first, with a cursor for the next page; `errors=1` shows only failures.
 */
final class VismaLogController
{
    public function __invoke(VismaLogRequest $request, VismaLogbook $log): JsonResponse
    {
        $before = $request->filled('before') ? $request->string('before')->toString() : null;

        return (new JsonResponse($log->page($before, $request->string('errors')->toString() === '1')))->header('Cache-Control', 'no-store');
    }
}
