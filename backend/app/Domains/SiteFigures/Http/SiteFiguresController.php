<?php

namespace App\Domains\SiteFigures\Http;

use App\Domains\Inquiries\Inquiry;
use App\Domains\SiteFigures\SiteFigure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The figures of the website Aquatechservice (ADR 0195, Melding: TAK-0628). The site sends them with the token it has for
 * its aanvragen; staff only read. When the site sends no figures of Google, the last ones stay.
 */
final class SiteFiguresController
{
    public function store(ReceiveFiguresRequest $request, string $site): JsonResponse
    {
        DB::transaction(static function () use ($request, $site): void {
            foreach ($request->figures() as $kind => $figures) {
                $row = SiteFigure::query()->where('site', $site)->where('kind', $kind)->lockForUpdate()->first() ?? new SiteFigure;
                // The same figures again count too: the screen says when they were last sent.
                $row->forceFill(['site' => $site, 'kind' => $kind, 'figures' => $figures, 'updated_at' => now()])->save();
            }
        });

        return new JsonResponse(['ok' => true], 200, ['Cache-Control' => 'no-store']);
    }

    public function show(): JsonResponse
    {
        $rows = SiteFigure::query()->where('site', Inquiry::SERVICE)->get()->keyBy('kind');
        $of = static fn (string $kind): ?array => ($row = $rows->get($kind)) === null ? null : ['sent_at' => $row->updated_at?->toIso8601String(), 'figures' => $row->figures];

        return new JsonResponse(['visits' => $of(SiteFigure::VISITS), 'search' => $of(SiteFigure::SEARCH)], 200, ['Cache-Control' => 'no-store']);
    }
}
