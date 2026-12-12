<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PriceListImport;
use Illuminate\Http\JsonResponse;

/**
 * The fields of a price list, for the column choice on the screen.
 */
final class PriceListFieldsController
{
    public function __invoke(): JsonResponse
    {
        $fields = [];
        foreach (PriceListImport::FIELDS as $key => $field) {
            $fields[] = ['key' => $key, 'label' => $field['label']];
        }

        return new JsonResponse(['fields' => $fields, 'max_rows' => PriceListImport::MAX_ROWS]);
    }
}
