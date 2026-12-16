<?php

namespace App\Domains\Stock;

use App\Domains\Articles\ArticlePackaging;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The warehouse locations in walking-route order (Melding: TAK-0049). The article and the packaging keep the code as
 * text, so renaming moves them along and deleting is refused while a code is in use.
 */
final class WarehouseLocations
{
    /**
     * @return list<array{id: string, code: string, position: int, in_use: int}>
     */
    public function list(): array
    {
        $usage = [];
        foreach (StockLevel::query()->where('location', '<>', '')->selectRaw('lower(location) as code, count(*) as total')->groupByRaw('lower(location)')->get() as $row) {
            $usage[(string) $row->getAttribute('code')] = (int) $row->getAttribute('total');
        }
        foreach (ArticlePackaging::query()->where('location', '<>', '')->selectRaw('lower(location) as code, count(*) as total')->groupByRaw('lower(location)')->get() as $row) {
            $code = (string) $row->getAttribute('code');
            $usage[$code] = ($usage[$code] ?? 0) + (int) $row->getAttribute('total');
        }

        $rows = [];
        foreach (WarehouseLocation::query()->orderBy('position')->orderBy('code')->get() as $location) {
            $rows[] = ['id' => $location->id, 'code' => $location->code, 'position' => $location->position, 'in_use' => $usage[mb_strtolower($location->code)] ?? 0];
        }

        return $rows;
    }

    /**
     * Lower-case code => place in the route, for sorting a picking list. Codes outside the list are not in it.
     *
     * @return array<string, int>
     */
    public function routeOrder(): array
    {
        $order = [];
        foreach (WarehouseLocation::query()->orderBy('position')->orderBy('code')->get(['code']) as $index => $location) {
            $order[mb_strtolower($location->code)] = $index;
        }

        return $order;
    }

    /** Adds a code at the end of the route. */
    public function create(string $code): WarehouseLocation
    {
        $this->assertFree($code, null);
        $next = WarehouseLocation::query()->max('position');
        $location = new WarehouseLocation;
        $location->forceFill(['code' => $code, 'position' => is_numeric($next) ? (int) $next + 1 : 0])->save();

        return $location;
    }

    /** Renames a code; articles and packagings on it move along. */
    public function rename(WarehouseLocation $location, string $code): void
    {
        $this->assertFree($code, $location->id);
        $old = $location->code;
        DB::transaction(function () use ($location, $code, $old): void {
            StockLevel::query()->whereRaw('lower(location) = ?', [mb_strtolower($old)])->update(['location' => $code]);
            ArticlePackaging::query()->whereRaw('lower(location) = ?', [mb_strtolower($old)])->update(['location' => $code]);
            $location->forceFill(['code' => $code])->save();
        });
    }

    /** Deletes a code that no article or packaging uses; otherwise 422 with the number in use. */
    public function delete(WarehouseLocation $location): void
    {
        $inUse = StockLevel::query()->whereRaw('lower(location) = ?', [mb_strtolower($location->code)])->count()
            + ArticlePackaging::query()->whereRaw('lower(location) = ?', [mb_strtolower($location->code)])->count();
        if ($inUse > 0) {
            throw ValidationException::withMessages(['code' => ["Locatie {$location->code} is in gebruik bij {$inUse} artikel(en) of verpakking(en). Verplaats die eerst."]]);
        }
        $location->delete();
    }

    /**
     * Puts the codes in the given order; ids that are not given keep their order after the given ones.
     *
     * @param  list<string>  $ids
     */
    public function reorder(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            $known = WarehouseLocation::query()->orderBy('position')->orderBy('code')->pluck('id')->all();
            $order = array_values(array_unique([...array_filter($ids, static fn (string $id): bool => in_array($id, $known, true)), ...$known]));
            foreach ($order as $position => $id) {
                WarehouseLocation::query()->whereKey($id)->update(['position' => $position, 'updated_at' => now()]);
            }
        });
    }

    private function assertFree(string $code, ?string $ignoreId): void
    {
        $taken = WarehouseLocation::query()->whereRaw('lower(code) = ?', [mb_strtolower($code)])
            ->when($ignoreId !== null, static fn ($query) => $query->whereKeyNot($ignoreId))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['code' => ["Locatie {$code} bestaat al."]]);
        }
    }
}
