<?php

namespace App\Domains\Website\Statistics;

use App\Domains\Website\Transfer\WebsiteImport;
use App\Domains\Website\WebsiteAddress;
use Illuminate\Support\Arr;

/** The figures of the website that this Hub counts itself, in the form in which the separate website sent them (ADR 0195, 0196). */
final readonly class VisitFigures
{
    public function __construct(private Kpis $kpis, private DayFigures $totals) {}

    /** Whether this Hub shows the website, and so counts its visitors. */
    public static function areHere(): bool
    {
        return WebsiteAddress::hosts() !== [] && WebsiteImport::isDone();
    }

    /** @return array<int, array<string, mixed>> per period */
    public function report(): array
    {
        $periods = [];
        foreach (array_keys(Kpis::PERIODS) as $days) {
            $report = $this->kpis->report($days);
            $before = $report['before'];
            $clicks = $this->totals->report(ContactClick::class, ContactWay::cases(), $days);
            $periods[$days] = [
                'from' => $report['from'],
                'until' => $report['until'],
                'since' => $report['since'],
                'bars' => $report['bars'],
                'pages' => $report['pages'],
                'sources' => $report['sources'],
                'now' => $report['since'] === null ? ['requests' => $report['now']['requests'], 'visits' => null, 'views' => null] : Arr::only($report['now'], ['requests', 'visits', 'views']),
                // Aanvragen per visit, 0 to 1, over the days that visits were counted.
                'rate' => $report['now']['rate'],
                // Null is "not counted then", which is something else than zero.
                'before' => [
                    'requests' => $before['hasRequests'] ? $before['requests'] : null,
                    'visits' => $before['hasVisits'] ? $before['visits'] : null,
                    'views' => $before['hasVisits'] ? $before['views'] : null,
                ],
                'contact' => $clicks['now'],
                'clicks' => $clicks,
                'cookies' => $this->totals->report(CookieAnswer::class, CookieEvent::cases(), $days),
            ];
        }

        return $periods;
    }
}
