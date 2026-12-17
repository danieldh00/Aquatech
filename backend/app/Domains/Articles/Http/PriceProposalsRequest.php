<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\PriceProposals;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Overnemen or Negeren of price proposals (Melding: TAK-0165): one article from its screen, or a selection from the list
 * "Prijzen na te kijken".
 */
final class PriceProposalsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.PriceProposals::MAX_IDS],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        /** @var list<string> $ids */
        $ids = array_values($this->array('ids'));

        return $ids;
    }
}
