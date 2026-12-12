<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\Dpd\DpdClient;
use App\Domains\Orderpick\Dpd\DpdError;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/admin/dpd/test: logs in at DPD with the stored details and says which depot the account has.
 */
final class TestDpdController
{
    public function __invoke(DpdClient $dpd): JsonResponse
    {
        try {
            $result = $dpd->check();
        } catch (DpdError $error) {
            return new JsonResponse(['message' => $error->getMessage(), 'code' => 'dpd_failed'], 422);
        }

        return new JsonResponse(['ok' => true, 'depot' => $result['depot'], 'test' => $result['test']]);
    }
}
