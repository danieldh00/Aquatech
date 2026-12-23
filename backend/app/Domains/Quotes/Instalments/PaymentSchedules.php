<?php

namespace App\Domains\Quotes\Instalments;

use App\Domains\Quotes\Quote;
use App\Domains\Settings\Settings;
use App\Support\Money;

/**
 * The payment schedules of the organisation (setting `paymentSchedules`, Beheer > Betaalschema's; ADR 0176): own payment
 * moments next to the built-in ones, schedules with their instalments, and the default schedule per kind of quote. There
 * is no default until someone picks one, so new quotes do not start asking money by themselves.
 *
 * @phpstan-type Event array{type: 'mail'|'notice'|'reminder', days: int}
 * @phpstan-type Row array{pct_bp: int, moment: string, due_on: string|null, description: string|null, events: list<Event>}
 * @phpstan-type Moment array{key: string, name: string, own: bool}
 * @phpstan-type Schedule array{key: string, name: string, rows: list<Row>}
 * @phpstan-type ScheduleSettings array{moments: list<Moment>, schedules: list<Schedule>, defaults: array{handel: string|null, installatie: string|null}, material_days: int}
 * @phpstan-type Plan array{schedule: string|null, method: string, rows: list<Row>}
 */
final class PaymentSchedules
{
    public const string SETTING = 'paymentSchedules';

    public const string ACCEPTED = 'akkoord';

    public const string BEFORE_MATERIAL = 'voor_materiaal';

    public const string START = 'start_werk';

    public const string HALFWAY = 'halverwege';

    public const string DELIVERY = 'oplevering';

    public const string ON_DATE = 'datum';

    public const array MOMENTS = [
        self::ACCEPTED => 'Bij akkoord', self::BEFORE_MATERIAL => 'Vóór levering materiaal', self::START => 'Bij start van het werk',
        self::HALFWAY => 'Halverwege het werk', self::DELIVERY => 'Na oplevering', self::ON_DATE => 'Op datum',
    ];

    /** The payment request is mailed without a check. */
    public const string MAIL = 'mail';

    /** An internal reminder, days before the moment. */
    public const string NOTICE = 'notice';

    /** A payment reminder to the customer, days after the due date. */
    public const string REMINDER = 'reminder';

    public const array EVENTS = [self::MAIL, self::NOTICE, self::REMINDER];

    public const string TRANSFER = 'overschrijving';

    public const string ONLINE = 'online';

    public const array METHODS = [self::TRANSFER, self::ONLINE];

    public const int MAX_ROWS = 12;

    public const int MAX_SCHEDULES = 30;

    public const int MAX_MOMENTS = 30;

    public const int MAX_DAYS = 90;

    private const int DEFAULT_MATERIAL_DAYS = 7;

    private const array STARTING = [
        ['key' => 'installatie-40-25-35', 'name' => 'Installatie 40-25-35', 'rows' => [
            ['pct_bp' => 4000, 'moment' => self::ACCEPTED, 'events' => [['type' => self::MAIL, 'days' => 0], ['type' => self::REMINDER, 'days' => 7]]],
            ['pct_bp' => 2500, 'moment' => self::START, 'events' => [['type' => self::NOTICE, 'days' => 7], ['type' => self::REMINDER, 'days' => 7]]],
            ['pct_bp' => 3500, 'moment' => self::DELIVERY, 'events' => [['type' => self::REMINDER, 'days' => 14]]],
        ]],
        ['key' => 'aanbetaling-30', 'name' => 'Aanbetaling 30%', 'rows' => [
            ['pct_bp' => 3000, 'moment' => self::ACCEPTED, 'events' => [['type' => self::MAIL, 'days' => 0], ['type' => self::REMINDER, 'days' => 7]]],
            ['pct_bp' => 7000, 'moment' => self::DELIVERY, 'events' => [['type' => self::REMINDER, 'days' => 14]]],
        ]],
        ['key' => 'volledig-vooraf', 'name' => 'Volledig vooraf', 'rows' => [
            ['pct_bp' => 10000, 'moment' => self::ACCEPTED, 'events' => [['type' => self::MAIL, 'days' => 0], ['type' => self::REMINDER, 'days' => 7]]],
        ]],
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return ScheduleSettings
     */
    public function get(): array
    {
        return self::clean($this->settings->array(self::SETTING));
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return ScheduleSettings
     */
    public function save(array $input): array
    {
        $clean = self::clean($input);
        $this->settings->set(self::SETTING, [...$clean, 'moments' => array_values(array_filter($clean['moments'], static fn (array $moment): bool => $moment['own']))]);

        return $clean;
    }

    /**
     * The default plan of a kind of quote; null when there is none.
     *
     * @return Plan|null
     */
    public function defaultFor(string $kind): ?array
    {
        $settings = $this->get();
        $key = $settings['defaults'][$kind === Quote::INSTALLATION ? Quote::INSTALLATION : Quote::TRADE];
        foreach ($settings['schedules'] as $schedule) {
            if ($schedule['key'] === $key) {
                return ['schedule' => $schedule['name'], 'method' => self::TRANSFER, 'rows' => $schedule['rows']];
            }
        }

        return null;
    }

    /** The name of a moment; an own one that was removed keeps the name the quote stored. */
    public function momentName(string $key): ?string
    {
        foreach ($this->get()['moments'] as $moment) {
            if ($moment['key'] === $key) {
                return $moment['name'];
            }
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return ScheduleSettings
     */
    public static function clean(array $raw): array
    {
        $moments = [];
        foreach (self::MOMENTS as $key => $name) {
            $moments[$key] = ['key' => $key, 'name' => $name, 'own' => false];
        }
        foreach (array_slice(self::rowsOf($raw['moments'] ?? null), 0, self::MAX_MOMENTS + count(self::MOMENTS)) as $moment) {
            $key = self::key($moment['key'] ?? null);
            $name = self::text($moment['name'] ?? null, 80);
            if ($key !== null && $name !== null && ! isset($moments[$key])) {
                $moments[$key] = ['key' => $key, 'name' => $name, 'own' => true];
            }
        }
        $schedules = [];
        foreach (array_slice(array_key_exists('schedules', $raw) ? self::rowsOf($raw['schedules']) : self::STARTING, 0, self::MAX_SCHEDULES) as $schedule) {
            $key = self::key($schedule['key'] ?? null);
            $name = self::text($schedule['name'] ?? null, 80);
            // A moment that no longer exists leaves the schedule incomplete: it goes with it.
            $rows = array_values(array_filter(self::rows($schedule['rows'] ?? null), static fn (array $row): bool => isset($moments[$row['moment']])));
            if ($key !== null && $name !== null && ! isset($schedules[$key]) && self::sum($rows) === Money::WHOLE_BP) {
                $schedules[$key] = ['key' => $key, 'name' => $name, 'rows' => $rows];
            }
        }
        $defaults = is_array($raw['defaults'] ?? null) ? $raw['defaults'] : [];
        $default = static function (string $kind) use ($defaults, $schedules): ?string {
            $key = $defaults[$kind] ?? null;

            return is_string($key) && isset($schedules[$key]) ? $key : null;
        };

        return [
            'moments' => array_values($moments),
            'schedules' => array_values($schedules),
            'defaults' => ['handel' => $default(Quote::TRADE), 'installatie' => $default(Quote::INSTALLATION)],
            'material_days' => is_int($raw['material_days'] ?? null) ? max(0, min(self::MAX_DAYS, $raw['material_days'])) : self::DEFAULT_MATERIAL_DAYS,
        ];
    }

    /**
     * Instalments cut to size; every event at most once, and only where it can happen.
     *
     * @return list<Row>
     */
    public static function rows(mixed $raw): array
    {
        $rows = [];
        foreach (array_slice(self::rowsOf($raw), 0, self::MAX_ROWS) as $row) {
            $moment = self::key($row['moment'] ?? null);
            if ($moment === null || ! is_int($row['pct_bp'] ?? null)) {
                continue;
            }
            $events = [];
            foreach (self::rowsOf($row['events'] ?? null) as $event) {
                $type = $event['type'] ?? null;
                if (! in_array($type, self::EVENTS, true) || isset($events[$type]) || ! self::allows($moment, $type)) {
                    continue;
                }
                $days = is_int($event['days'] ?? null) ? $event['days'] : 0;
                $events[$type] = ['type' => $type, 'days' => $type === self::MAIL ? 0 : max(1, min(self::MAX_DAYS, $days))];
            }
            $dueOn = $row['due_on'] ?? null;
            $rows[] = [
                'pct_bp' => max(0, min(Money::WHOLE_BP, $row['pct_bp'])), 'moment' => $moment,
                'due_on' => $moment === self::ON_DATE && is_string($dueOn) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueOn) === 1 ? $dueOn : null,
                'description' => self::text($row['description'] ?? null, 120), 'events' => array_values($events),
            ];
        }

        return $rows;
    }

    /**
     * Whether an event can happen at a moment. The invoice after delivery is the final one and is always checked first; an
     * acceptance and an own moment have no date ahead to warn for.
     */
    public static function allows(string $moment, string $event): bool
    {
        return match ($event) {
            self::MAIL => $moment !== self::DELIVERY,
            self::NOTICE => $moment !== self::ACCEPTED && isset(self::MOMENTS[$moment]),
            default => true,
        };
    }

    /**
     * @param  list<Row>  $rows
     */
    public static function sum(array $rows): int
    {
        return array_sum(array_column($rows, 'pct_bp'));
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function rowsOf(mixed $raw): array
    {
        return is_array($raw) ? array_values(array_filter($raw, is_array(...))) : [];
    }

    private static function key(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-z0-9_-]{1,40}$/', $value) === 1 ? $value : null;
    }

    private static function text(mixed $value, int $length): ?string
    {
        $text = is_string($value) ? trim(mb_substr($value, 0, $length)) : '';

        return $text === '' ? null : $text;
    }
}
