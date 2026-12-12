<?php

namespace App\Domains\ServiceRequests\Season;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;

/**
 * Settings of the seizoensherinneringen (ADR 0102): the reminders with their date and text. On/off is the module
 * `seizoensherinneringen` (Beheer > Modules), like in the old app the switch was part of the setting.
 */
final class SeasonReminderSettings
{
    public const string SETTING = 'seasonReminders';

    public const string MODULE = 'seizoensherinneringen';

    public const int MAX_ITEMS = 6;

    /** After the date the mail still goes out this long (the server was down, for instance). */
    public const int MAIL_WINDOW_DAYS = 21;

    /** And this long the reminder stands in Mijn portaal. */
    public const int PORTAL_DAYS = 60;

    public const array DEFAULT_ITEMS = [
        [
            'key' => 'voorjaar', 'title' => 'Beregening weer opstarten', 'month' => 3, 'day' => 15,
            'text' => 'Het voorjaar komt eraan. Tijd om de beregening weer aan te zetten: wij controleren de leidingen, sproeiers en de besturing, zodat alles werkt voordat het droog wordt.',
        ],
        [
            'key' => 'najaar', 'title' => 'Beregening winterklaar maken', 'month' => 10, 'day' => 1,
            'text' => 'De eerste nachtvorst komt eraan. Laat de beregening op tijd winterklaar maken: wij blazen de leidingen leeg, zodat er niets kapotvriest.',
        ],
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return list<array{key: string, title: string, month: int, day: int, text: string}>
     */
    public function items(): array
    {
        return self::clean($this->settings->array(self::SETTING)['items'] ?? null);
    }

    /**
     * @param  list<array<array-key, mixed>>  $items
     * @return list<array{key: string, title: string, month: int, day: int, text: string}>
     */
    public function save(array $items): array
    {
        $clean = self::clean($items);
        $this->settings->set(self::SETTING, ['items' => $clean]);

        return $clean;
    }

    /**
     * Cleans the reminders like the old app: a key of letters, digits and dashes, a title, a valid day of the month,
     * at most six; without any valid one the two defaults.
     *
     * @return list<array{key: string, title: string, month: int, day: int, text: string}>
     */
    public static function clean(mixed $raw): array
    {
        $items = [];
        foreach (array_slice(is_array($raw) ? array_values($raw) : [], 0, self::MAX_ITEMS) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $key = is_string($item['key'] ?? null) ? $item['key'] : '';
            $title = trim(str_replace(["\r", "\n"], ' ', mb_substr(is_string($item['title'] ?? null) ? $item['title'] : '', 0, 100)));
            if (preg_match('/^[a-z0-9-]{1,30}$/', $key) !== 1 || $title === '' || isset($items[$key])) {
                continue;
            }
            $month = min(12, max(1, is_numeric($item['month'] ?? null) ? (int) $item['month'] : 1));
            $day = min(self::daysInMonth($month), max(1, is_numeric($item['day'] ?? null) ? (int) $item['day'] : 1));
            $text = trim(str_replace("\r", '', mb_substr(is_string($item['text'] ?? null) ? $item['text'] : '', 0, 1000)));
            $items[$key] = ['key' => $key, 'title' => $title, 'month' => $month, 'day' => $day, 'text' => $text];
        }

        return $items === [] ? self::DEFAULT_ITEMS : array_values($items);
    }

    /**
     * The reminders whose date lies in the last `days` days (this year or, early in January, last year).
     *
     * @param  list<array{key: string, title: string, month: int, day: int, text: string}>  $items
     * @return list<array{item: array{key: string, title: string, month: int, day: int, text: string}, year: int, date: string}>
     */
    public static function active(array $items, CarbonImmutable $today, int $days): array
    {
        $today = $today->startOfDay();
        $out = [];
        foreach ($items as $item) {
            foreach ([$today->year, $today->year - 1] as $year) {
                $start = CarbonImmutable::create($year, $item['month'], $item['day'], 0, 0, 0, $today->getTimezone());
                if ($start !== null && $today->greaterThanOrEqualTo($start) && $today->lessThan($start->addDays($days))) {
                    $out[] = ['item' => $item, 'year' => $year, 'date' => $start->toDateString()];
                    break;
                }
            }
        }

        return $out;
    }

    private static function daysInMonth(int $month): int
    {
        return [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][$month - 1];
    }
}
