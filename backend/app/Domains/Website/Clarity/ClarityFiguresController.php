<?php

namespace App\Domains\Website\Clarity;

use App\Domains\Website\Pages\LocationAddress;
use App\Domains\Website\Settings\WebsiteSettings;
use App\Domains\Website\Statistics\Kpis;
use App\Domains\Website\Statistics\PageView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

/** Where visitors get stuck, from the kept figures of Clarity. The recordings themselves are only at Clarity. */
final readonly class ClarityFiguresController
{
    public function __construct(private WebsiteSettings $settings, private ClarityApi $clarity, private ClarityUpdate $update) {}

    /** GET /api/website/figures/clarity?days=28 */
    public function __invoke(Request $request): JsonResponse
    {
        $days = $request->integer('days');
        $days = isset(Kpis::PERIODS[$days]) ? $days : Kpis::DEFAULT;
        // Clarity is always a day behind.
        $from = Date::now(PageView::ZONE)->subDays($days)->toDateString();
        $rows = ClarityDay::query()->where('day', '>=', $from)->groupBy('path')->select('path')->selectRaw(
            'sum(sessions)::int as sessions, sum(scroll) as scroll, sum(seconds)::int as seconds, sum(dead_clicks)::int as dead_clicks,
            sum(rage_clicks)::int as rage_clicks, sum(quick_backs)::int as quick_backs, sum(errors)::int as errors',
        )->orderBy('path')->get();
        $all = array_values($this->perPage($rows)->map(static fn (ClarityDay $row): array => [
            'path' => $row->path,
            'sessions' => $row->sessions,
            'scroll' => $row->sessions > 0 ? $row->scroll / $row->sessions / 100 : null,
            'seconds' => $row->sessions > 0 ? (int) round($row->seconds / $row->sessions) : null,
            'dead_clicks' => $row->dead_clicks,
            'rage_clicks' => $row->rage_clicks,
            'quick_backs' => $row->quick_backs,
            'errors' => $row->errors,
        ])->all());
        $since = ClarityDay::query()->min('day');
        $project = $this->settings->get(WebsiteSettings::CLARITY_ID);

        return new JsonResponse([
            'connected' => $this->clarity->isReady(),
            'error' => $this->update->error(),
            'url' => 'https://clarity.microsoft.com/projects'.($project === '' ? '' : "/view/{$project}/dashboard"),
            'since' => is_string($since) ? Date::parse($since)->format('d-m-Y') : null,
            'site' => array_values(array_filter($all, static fn (array $row): bool => $row['path'] === ClarityDay::SITE))[0] ?? null,
            'pages' => array_values(array_filter($all, static fn (array $row): bool => $row['path'] !== ClarityDay::SITE)),
        ]);
    }

    /**
     * A page keeps the figures of its address from before the change.
     *
     * @param  Collection<int, ClarityDay>  $rows
     * @return Collection<int, ClarityDay>
     */
    private function perPage(Collection $rows): Collection
    {
        $pages = [];
        foreach ($rows as $row) {
            $row->path = LocationAddress::current($row->path);
            $page = $pages[$row->path] ??= $row;
            if ($page !== $row) {
                foreach (['sessions', 'scroll', 'seconds', 'dead_clicks', 'rage_clicks', 'quick_backs', 'errors'] as $figure) {
                    $page->{$figure} += $row->{$figure};
                }
            }
        }

        return collect(array_values($pages))->sortBy([['sessions', 'desc'], ['path', 'asc']])->values();
    }
}
