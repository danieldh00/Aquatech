<?php

namespace App\Domains\Stock\Http;

use App\Domains\Stock\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the movement log: article, kind, period (dates in Europe/Amsterdam, both inclusive) and the page.
 */
final class ListMovementsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'article' => ['nullable', 'uuid'],
            'kind' => ['nullable', 'string', Rule::in(StockMovement::KINDS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    /**
     * Narrows a movement query to the article, kind and period of this request (shared by the list and the export).
     *
     * @param  Builder<StockMovement>  $query
     * @return Builder<StockMovement>
     */
    public function filter(Builder $query): Builder
    {
        if ($this->article() !== '') {
            $query->where('article_id', $this->article());
        }
        if ($this->kind() !== '') {
            $query->where('kind', $this->kind());
        }
        $from = $this->from();
        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }
        $until = $this->until();
        if ($until !== null) {
            $query->where('created_at', '<', $until);
        }

        return $query;
    }

    public function article(): string
    {
        return $this->string('article')->toString();
    }

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    /** Start of the first day, in UTC. */
    public function from(): ?CarbonImmutable
    {
        $from = $this->string('from')->toString();

        return $from === '' ? null : CarbonImmutable::createFromFormat('Y-m-d', $from, 'Europe/Amsterdam')?->startOfDay()->utc();
    }

    /** Start of the day after the last day, in UTC. */
    public function until(): ?CarbonImmutable
    {
        $to = $this->string('to')->toString();

        return $to === '' ? null : CarbonImmutable::createFromFormat('Y-m-d', $to, 'Europe/Amsterdam')?->startOfDay()->addDay()->utc();
    }

    public function pageNumber(): int
    {
        return max(1, $this->integer('page', 1));
    }

    public function perPage(): int
    {
        return max(1, $this->integer('per_page', 50));
    }
}
