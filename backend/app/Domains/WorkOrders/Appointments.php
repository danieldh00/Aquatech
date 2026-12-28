<?php

namespace App\Domains\WorkOrders;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The appointment with the customer of a work order (ADR 0081): the link without an account (only the SHA-256 of the
 * token is searchable, the token itself is kept encrypted so staff can copy the link again), its state and the answer of
 * the customer. An answer only counts for the moment (date, times, days) it was given for: moving the work order asks the
 * customer again. Same rules as the old app (workorders.js: appointmentOf, share, byToken, respond).
 */
final class Appointments
{
    /** Path of the public page under the address of the app; the token follows in the fragment (`#t=`), never in a query. */
    public const string PAGE = '/app/afspraak';

    public const string CONFIRMED = 'bevestigd';

    public const string OTHER_MOMENT = 'ander_moment';

    public const array ANSWERS = [self::CONFIRMED, self::OTHER_MOMENT];

    /** A link expires 180 days after sharing, or 90 days after the planned date when that is later (as the old app). */
    private const int DAYS_AFTER_SHARING = 180;

    private const int DAYS_AFTER_DATE = 90;

    /** Answers kept per work order. */
    private const int MAX_LOG = 50;

    public function __construct(private readonly Settings $settings) {}

    /**
     * The moment of a work order: what an answer of the customer is about.
     *
     * @return array{date: string, startTime: string, endTime: string, days: int}
     */
    public static function moment(WorkOrder $workOrder): array
    {
        return [
            'date' => $workOrder->planned_date?->toDateString() ?? '',
            'startTime' => $workOrder->start_time ?? '',
            'endTime' => $workOrder->end_time ?? '',
            'days' => max(1, min(20, $workOrder->days)),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $moment
     */
    public static function momentKey(array $moment): string
    {
        $part = static fn (string $key): string => is_scalar($moment[$key] ?? null) ? (string) $moment[$key] : '';

        return implode('|', [$part('date'), $part('startTime'), $part('endTime'), $part('days')]);
    }

    /**
     * State of the appointment: geen (no date), niet_gedeeld, wacht, bevestigd or ander_moment, with the last answer.
     *
     * @return array{state: string, response: array{answer: string, name: string, at: string, reason: string, moment: array<array-key, mixed>, current: bool}|null}
     */
    public static function stateOf(WorkOrder $workOrder): array
    {
        $log = self::log($workOrder);
        $last = $log === [] ? null : $log[count($log) - 1];
        $moment = self::moment($workOrder);
        $lastMoment = is_array($last['moment'] ?? null) ? $last['moment'] : [];
        $current = $last !== null && self::momentKey($lastMoment) === self::momentKey($moment);
        $answer = is_string($last['answer'] ?? null) ? $last['answer'] : '';
        $state = match (true) {
            $moment['date'] === '' => 'geen',
            $current && in_array($answer, self::ANSWERS, true) => $answer,
            $workOrder->share_hash !== null => 'wacht',
            default => 'niet_gedeeld',
        };
        $response = $last === null ? null : [
            'answer' => $answer,
            'name' => is_string($last['name'] ?? null) ? $last['name'] : '',
            'at' => is_string($last['at'] ?? null) ? $last['at'] : '',
            'reason' => is_string($last['reason'] ?? null) ? $last['reason'] : '',
            'moment' => $lastMoment,
            'current' => $current,
        ];

        return ['state' => $state, 'response' => $response];
    }

    /**
     * The link for staff: whether it is active, the whole address (token decrypted) and when it was shared, seen and sent.
     *
     * @return array{active: bool, url: string|null, shared_at: string|null, viewed_at: string|null, sent_at: string|null, sent_to: string|null}
     */
    public function shareOf(WorkOrder $workOrder): array
    {
        $url = null;
        if ($workOrder->share_hash !== null && $workOrder->share_token !== null) {
            try {
                $base = $this->base();
                $url = $base === null ? null : $base.self::PAGE.'#t='.Crypt::decryptString($workOrder->share_token);
            } catch (Throwable) {
                // A token from the old app without its key: the link works for the customer, staff make a new one.
                $url = null;
            }
        }

        return [
            'active' => $workOrder->share_hash !== null,
            'url' => $url,
            'shared_at' => $workOrder->shared_at?->toIso8601String(),
            'viewed_at' => $workOrder->viewed_at?->toIso8601String(),
            'sent_at' => $workOrder->sent_at?->toIso8601String(),
            'sent_to' => $workOrder->sent_to,
        ];
    }

    /** Whether the customer can still answer: open or planned (not done, cancelled or busy). */
    public static function open(WorkOrder $workOrder): bool
    {
        return in_array($workOrder->status, [WorkOrder::OPEN, WorkOrder::PLANNED], true);
    }

    /** The address of the app (Beheer > Instellingen, appPublicUrl) without a trailing slash; null when not set. */
    public function base(): ?string
    {
        $base = rtrim(trim($this->settings->string('appPublicUrl')), '/');

        return $base === '' ? null : $base;
    }

    /**
     * Makes the link (an existing link stays: the customer may have it already).
     *
     * @throws WorkOrderRefused
     */
    public function share(WorkOrder $workOrder): WorkOrder
    {
        if ($this->base() === null) {
            throw WorkOrderRefused::because('public_url_missing');
        }

        return DB::transaction(function () use ($workOrder): WorkOrder {
            $locked = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($workOrder->id)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($locked === null) {
                throw WorkOrderRefused::because('not_found');
            }
            if ($locked->share_hash === null && ! self::open($locked)) {
                throw WorkOrderRefused::because('closed');
            }
            if ($locked->share_hash === null) {
                $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
                $locked->forceFill([
                    'share_hash' => hash('sha256', $token), 'share_token' => Crypt::encryptString($token),
                    'shared_at' => CarbonImmutable::now(), 'viewed_at' => null,
                ])->save();
            }

            return $locked;
        });
    }

    /** Withdraws the link: the customer gets "not available" from now on. */
    public function unshare(WorkOrder $workOrder): WorkOrder
    {
        $workOrder->forceFill(['share_hash' => null, 'share_token' => null, 'shared_at' => null])->save();

        return $workOrder;
    }

    public function markSent(WorkOrder $workOrder, string $to): void
    {
        $workOrder->forceFill(['sent_at' => CarbonImmutable::now(), 'sent_to' => mb_substr($to, 0, 400), 'mail_error' => null])->save();
    }

    /**
     * The work order of a link token, or null (unknown, withdrawn, deleted, archived or expired). The token is the only
     * secret: it is looked up by its hash only.
     */
    public function byToken(string $token): ?WorkOrder
    {
        if (preg_match('/^[A-Za-z0-9_-]{20,64}$/', $token) !== 1) {
            return null;
        }
        $workOrder = WorkOrder::query()->select(WorkOrder::COLUMNS)->where('share_hash', hash('sha256', $token))
            ->whereNull('deleted_at')->whereNull('archived_at')->first();
        if ($workOrder === null || self::expired($workOrder)) {
            return null;
        }

        return $workOrder;
    }

    public static function expired(WorkOrder $workOrder, ?CarbonImmutable $now = null): bool
    {
        $limits = [];
        if ($workOrder->shared_at !== null) {
            $limits[] = $workOrder->shared_at->addDays(self::DAYS_AFTER_SHARING);
        }
        if ($workOrder->planned_date !== null) {
            $limits[] = $workOrder->planned_date->endOfDay()->addDays(self::DAYS_AFTER_DATE);
        }
        if ($limits === []) {
            return false;
        }

        return ($now ?? CarbonImmutable::now())->greaterThan(max($limits));
    }

    /** Remembers the first time the customer opened the link. */
    public function markViewed(WorkOrder $workOrder): void
    {
        if ($workOrder->viewed_at === null) {
            WorkOrder::query()->whereKey($workOrder->id)->whereNull('viewed_at')->update(['viewed_at' => CarbonImmutable::now()]);
        }
    }

    /**
     * What the customer sees: the appointment, never the plan of the work, the staff or the material.
     *
     * @return array<string, mixed>
     */
    public static function publicView(WorkOrder $workOrder): array
    {
        $date = $workOrder->planned_date?->toDateString();

        return [
            'number' => $workOrder->number,
            'status' => $workOrder->status,
            'title' => $workOrder->title,
            'customer' => $workOrder->customer['name'] ?? '',
            'address' => $workOrder->customer['address'] ?? '',
            'planned_date' => $date,
            'start_time' => $workOrder->start_time,
            'end_time' => $workOrder->end_time,
            'days' => $workOrder->days,
            'dates' => $date === null ? [] : WorkOrderData::workDays($date, $workOrder->days),
            'quote_number' => $workOrder->quote_number,
            'appointment' => self::stateOf($workOrder),
            'today' => self::today(),
        ];
    }

    /**
     * The answer of the customer: confirm, or ask another moment (with a reason). Only for a planned work order that is
     * not done and not in the past, and once per moment. `$shown` is the moment the customer had on the screen (as
     * moment()): when the planner moved the work in the meantime nothing is saved. Null for the portal, which is closed to
     * customers (TAK-0170).
     *
     * @param  array{via: string, user_id?: string|null, ip?: string, user_agent?: string}  $who
     * @param  array{date: string, startTime: string, endTime: string, days: int}|null  $shown
     *
     * @throws WorkOrderRefused
     */
    public function respond(WorkOrder $workOrder, string $answer, string $name, string $reason, array $who, ?array $shown = null): WorkOrder
    {
        $name = mb_substr(trim($name), 0, 120);
        $reason = mb_substr(trim($reason), 0, 1000);
        if (! in_array($answer, self::ANSWERS, true)) {
            throw WorkOrderRefused::because('invalid_answer', 'Kies bevestigen of een ander moment.');
        }
        if (mb_strlen($name) < 2) {
            throw WorkOrderRefused::because('invalid_answer', 'Vul uw naam in.');
        }
        if ($answer === self::OTHER_MOMENT && mb_strlen($reason) < 3) {
            throw WorkOrderRefused::because('invalid_answer', 'Laat weten welk moment u beter uitkomt.');
        }

        return DB::transaction(function () use ($workOrder, $answer, $name, $reason, $who, $shown): WorkOrder {
            $latest = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($workOrder->id)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($latest === null) {
                throw WorkOrderRefused::because('not_found');
            }
            $moment = self::moment($latest);
            if ($shown !== null && self::momentKey($shown) !== self::momentKey($moment)) {
                throw WorkOrderRefused::because('moment_changed');
            }
            if ($moment['date'] === '' || ! self::open($latest)) {
                throw WorkOrderRefused::because('closed', $latest->status === WorkOrder::CANCELLED ? 'Deze afspraak is geannuleerd.' : null);
            }
            if ($moment['date'] < self::today()) {
                throw WorkOrderRefused::because('past');
            }
            if ((self::stateOf($latest)['response']['current'] ?? false) === true) {
                throw WorkOrderRefused::because('answered');
            }
            $log = array_slice(self::log($latest), -(self::MAX_LOG - 1));
            $log[] = [
                'answer' => $answer, 'name' => $name, 'reason' => $answer === self::OTHER_MOMENT ? $reason : '',
                'at' => CarbonImmutable::now()->toIso8601String(), 'moment' => $moment, 'via' => $who['via'], 'userId' => $who['user_id'] ?? null,
                'ip' => mb_substr($who['ip'] ?? '', 0, 64), 'userAgent' => mb_substr($who['user_agent'] ?? '', 0, 300),
            ];
            $latest->appointment = $log;
            $latest->save();

            return $latest;
        });
    }

    /** Today in the Netherlands (planned dates are local dates). */
    public static function today(): string
    {
        return CarbonImmutable::now('Europe/Amsterdam')->toDateString();
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function log(WorkOrder $workOrder): array
    {
        $raw = $workOrder->getAttributes()['appointment'] ?? null;
        $log = is_string($raw) ? json_decode($raw, true) : $workOrder->appointment;
        if (! is_array($log)) {
            return [];
        }

        return array_values(array_filter($log, is_array(...)));
    }
}
