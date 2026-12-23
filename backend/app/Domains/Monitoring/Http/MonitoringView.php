<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Mail\MailAccount;
use App\Domains\Monitoring\Monitor;
use App\Domains\Monitoring\MonitorIncident;
use App\Domains\Monitoring\MonitoringHosts;
use App\Domains\Monitoring\MonitoringSettings;
use Carbon\CarbonImmutable;

/**
 * The answer of Beheer > Systeem > Bewaking (ADR 0116): settings, the state per check, the open incidents and the
 * newest history. Webhook and heartbeat addresses go back to the beheerder who set them (they are not secrets in this
 * app, but they never go into the audit log).
 */
final class MonitoringView
{
    /** The scheduler runs the round every 5 minutes; older than this the scheduler is probably down. */
    public const int ROUND_STALE_MINUTES = 15;

    public const int HISTORY_PAGE = 50;

    /**
     * @return array<string, mixed>
     */
    public static function overview(MonitoringSettings $settings, Monitor $monitor, MailAccount $mail): array
    {
        $state = $settings->state();
        $open = MonitorIncident::query()->where('state', MonitorIncident::OPEN)
            ->orderByRaw("CASE WHEN severity = 'fout' THEN 0 ELSE 1 END")->orderByDesc('last_at')
            ->limit(200)->get(MonitorIncident::COLUMNS);
        $counts = ['fout' => 0, 'waarschuwing' => 0];
        foreach ($open as $incident) {
            $counts[$incident->severity === 'fout' ? 'fout' : 'waarschuwing']++;
        }
        $lastRound = $state['last_round_at'];

        return [
            'config' => $settings->config(),
            'mail_configured' => $mail->credentials()->complete(),
            'webhook_hosts' => MonitoringHosts::WEBHOOK,
            'heartbeat_hosts' => MonitoringHosts::HEARTBEAT,
            'last_round_at' => $lastRound,
            'round_stale' => $lastRound === '' || CarbonImmutable::parse($lastRound)->addMinutes(self::ROUND_STALE_MINUTES)->isPast(),
            'heartbeat' => $state['heartbeat'],
            'open' => $counts,
            'checks' => $monitor->checkStates(),
            'open_incidents' => array_values($open->map(fn (MonitorIncident $incident): array => $incident->toView())->all()),
            'history' => self::page(null, null, self::HISTORY_PAGE),
        ];
    }

    /**
     * A page of the history, newest first; `before` is the `next` of the previous page: the moment and id of its last
     * row, because several incidents can share one moment.
     *
     * @param  array{at: CarbonImmutable, id: string}|null  $before
     * @return array{incidents: list<array<string, mixed>>, next: string|null}
     */
    public static function page(?string $state, ?array $before, int $limit): array
    {
        $query = MonitorIncident::query()->orderByDesc('last_at')->orderByDesc('id')->limit($limit);
        if ($state !== null) {
            $query->where('state', $state);
        }
        if ($before !== null) {
            $query->whereRaw('(last_at, id) < (?, ?::uuid)', [$before['at'], $before['id']]);
        }
        $rows = $query->get(MonitorIncident::COLUMNS);
        $incidents = array_values($rows->map(fn (MonitorIncident $incident): array => $incident->toView())->all());
        $last = $rows->last();

        return ['incidents' => $incidents, 'next' => $rows->count() === $limit && $last !== null ? $last->last_at->utc()->format('Y-m-d\TH:i:s\Z').'_'.$last->id : null];
    }
}
