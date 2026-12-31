<?php

namespace App\Domains\SiteFigures\Http;

use App\Domains\SiteFigures\SiteFigure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The figures a site sends (ADR 0195). Only the fields named here are kept. As strict as the schema of the screen: a report it cannot
 * read is refused, so the last good one stays.
 */
final class ReceiveFiguresRequest extends FormRequest
{
    /** Days of a period, as the site counts them. */
    public const array PERIODS = [7, 28, 91, 364];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $count = ['required', 'integer:strict', 'between:0,1000000000'];
        // Null is "not counted"; leaving it out is a mistake.
        $maybe = ['present', 'nullable', 'integer:strict', 'between:0,1000000000'];
        $day = ['required', 'string', 'max:10'];
        $rules = ['visits' => ['required', 'array:'.implode(',', self::PERIODS)], 'search' => ['nullable', 'array:from,until,now,before,queries,pages']];
        foreach (self::PERIODS as $days) {
            $period = 'visits.'.$days;
            $rules += [
                $period => ['required', 'array:from,until,since,now,before,bars,pages,sources,contact'],
                $period.'.from' => $day,
                $period.'.until' => $day,
                $period.'.since' => ['present', 'nullable', 'string', 'max:10'],
                $period.'.bars' => ['present', 'list', 'max:60'],
                $period.'.bars.*' => ['array:from,until,requests,visits'],
                $period.'.bars.*.from' => $day,
                $period.'.bars.*.until' => $day,
                $period.'.bars.*.requests' => $maybe,
                $period.'.bars.*.visits' => $maybe,
                $period.'.pages' => ['present', 'list', 'max:20'],
                $period.'.pages.*' => ['array:path,views,visits'],
                // One slash: with two it would be the address of another site.
                $period.'.pages.*.path' => ['required', 'string', 'max:300', 'regex:#^/(?![/\\\\])[^\x00-\x20]*$#'],
                $period.'.pages.*.views' => $count,
                $period.'.pages.*.visits' => $count,
                $period.'.sources' => ['present', 'list', 'max:20'],
                $period.'.sources.*' => ['array:label,visits,requests'],
                $period.'.sources.*.label' => ['required', 'string', 'max:60'],
                $period.'.sources.*.visits' => $count,
                $period.'.sources.*.requests' => $count,
                $period.'.contact' => ['required', 'array:phone,whatsapp'],
                $period.'.contact.phone' => $count,
                $period.'.contact.whatsapp' => $count,
            ];
            $rules[$period.'.before'] = ['present', 'nullable', 'array:requests,visits,views'];
            foreach ($this->input($period.'.before') === null ? ['now'] : ['now', 'before'] as $part) {
                $rules += [
                    "{$period}.{$part}" => ['required', 'array:requests,visits,views'],
                    "{$period}.{$part}.requests" => $maybe,
                    "{$period}.{$part}.visits" => $maybe,
                    "{$period}.{$part}.views" => $maybe,
                ];
            }
        }
        if ($this->input('search') === null) {
            return $rules;
        }
        $rules += ['search.from' => ['required', 'string', 'max:10'], 'search.until' => ['required', 'string', 'max:10']];
        foreach (['now', 'before'] as $part) {
            $rules += ["search.{$part}" => ['required', 'array:clicks,impressions,position'], ...self::found("search.{$part}")];
        }
        foreach (['queries', 'pages'] as $list) {
            $rules += [
                "search.{$list}" => ['present', 'list', 'max:50'], "search.{$list}.*" => ['array:name,clicks,impressions,position'],
                "search.{$list}.*.name" => ['required', 'string', 'max:300'], ...self::found("search.{$list}.*"),
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function found(string $row): array
    {
        return [
            $row.'.clicks' => ['required', 'integer:strict', 'between:0,1000000000'], $row.'.impressions' => ['required', 'integer:strict', 'between:0,1000000000'],
            $row.'.position' => ['required', 'numeric:strict', 'between:0,1000'],
        ];
    }

    /**
     * @return array<string, array<array-key, mixed>> per kind
     */
    public function figures(): array
    {
        $input = $this->validated();
        $kinds = [];
        foreach ([SiteFigure::VISITS => $input['visits'] ?? null, SiteFigure::SEARCH => $input['search'] ?? null] as $kind => $figures) {
            if (is_array($figures)) {
                $kinds[$kind] = $figures;
            }
        }

        return $kinds;
    }
}
