<?php

namespace App\Domains\Invoices\Reminders;

use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Settings;

/**
 * The payment reminder settings (setting `paymentReminders`, Facturen > Instellingen; ADR 0053). Switching them on and
 * off is the module "Betalingsherinneringen". Per step whether it is on, after how many days past the due date it
 * goes, and its subject and text; the days rise strictly with at least a week in between, and after `stop_after_days`
 * nothing is mailed automatically. Defaults and texts follow the old app (payment-reminders.js, mail-layout.js).
 *
 * @phpstan-type Step array{key: string, title: string, enabled: bool, days: int, subject: string, text: string, installation_subject: string, installation_text: string}
 * @phpstan-type ReminderSettings array{stop_after_days: int, steps: list<Step>}
 */
final class PaymentReminderSettings
{
    public const string SETTING = 'paymentReminders';

    public const string MODULE = 'betalingsherinneringen';

    public const int MIN_STEP_GAP_DAYS = 7;

    public const int MAX_STOP_DAYS = 365;

    private const int DEFAULT_STOP_DAYS = 90;

    /** The steps in order: key, title, default days past the due date and the Dutch text. */
    public const array STEPS = [
        'herinnering' => [
            'title' => 'Betalingsherinnering', 'days' => 7, 'enabled' => true,
            'subject' => 'Herinnering: factuur {nummer} staat nog open',
            'text' => "Beste {klant},\n\nVolgens onze administratie hebben wij voor factuur {nummer} van {datum} ({bedrag}) nog geen betaling ontvangen. De vervaldatum was {vervaldatum}.\n\nWilt u het bedrag overmaken op {iban} onder vermelding van {nummer}? De factuur zit nogmaals als PDF in de bijlage.\n\nHeeft u al betaald? Dan kunt u deze mail als niet verzonden beschouwen.\n\nMet vriendelijke groet,\n{bedrijf}",
            'subject_en' => 'Reminder: invoice {nummer} is still unpaid',
            'text_en' => "Dear {klant},\n\nAccording to our records we have not yet received payment for invoice {nummer} dated {datum} ({bedrag}). The due date was {vervaldatum}.\n\nPlease transfer the amount to {iban}, quoting {nummer}. The invoice is attached again as a PDF.\n\nIf you have already paid, please disregard this email.\n\nKind regards,\n{bedrijf}",
        ],
        'aanmaning' => [
            'title' => 'Aanmaning', 'days' => 21, 'enabled' => true,
            'subject' => 'Aanmaning: factuur {nummer} is nog niet betaald',
            'text' => "Beste {klant},\n\nOndanks onze eerdere herinnering hebben wij voor factuur {nummer} van {datum} ({bedrag}) nog geen betaling ontvangen. De vervaldatum was {vervaldatum}, de factuur is nu {dagen_te_laat} dagen over de tijd.\n\nWij verzoeken u het bedrag binnen 7 dagen over te maken op {iban} onder vermelding van {nummer}. De factuur zit nogmaals als PDF in de bijlage.\n\nHeeft u al betaald, of is er een reden waarom u niet kunt betalen? Neem dan contact met ons op door op deze mail te antwoorden.\n\nMet vriendelijke groet,\n{bedrijf}",
            'subject_en' => 'Payment notice: invoice {nummer} is still unpaid',
            'text_en' => "Dear {klant},\n\nDespite our earlier reminder we have not yet received payment for invoice {nummer} dated {datum} ({bedrag}). The due date was {vervaldatum}; the invoice is now {dagen_te_laat} days overdue.\n\nPlease transfer the amount within 7 days to {iban}, quoting {nummer}. The invoice is attached again as a PDF.\n\nIf you have already paid, or if there is a reason you cannot pay, please reply to this email.\n\nKind regards,\n{bedrijf}",
        ],
        'laatste_aanmaning' => [
            'title' => 'Laatste aanmaning', 'days' => 35, 'enabled' => false,
            'subject' => 'Laatste aanmaning: factuur {nummer}',
            'text' => "Beste {klant},\n\nFactuur {nummer} van {datum} ({bedrag}) is nog steeds niet betaald; de vervaldatum was {vervaldatum} ({dagen_te_laat} dagen geleden). Dit is onze laatste aanmaning.\n\nWij verzoeken u het bedrag per direct over te maken op {iban} onder vermelding van {nummer}. De factuur zit nogmaals als PDF in de bijlage. Blijft de betaling uit, dan kunnen wij verdere stappen nemen.\n\nHeeft u al betaald, of wilt u een regeling treffen? Neem dan direct contact met ons op door op deze mail te antwoorden.\n\nMet vriendelijke groet,\n{bedrijf}",
            'subject_en' => 'Final notice: invoice {nummer}',
            'text_en' => "Dear {klant},\n\nInvoice {nummer} dated {datum} ({bedrag}) is still unpaid; the due date was {vervaldatum} ({dagen_te_laat} days ago). This is our final notice.\n\nPlease transfer the amount immediately to {iban}, quoting {nummer}. The invoice is attached again as a PDF. If payment is not received, we may take further steps.\n\nIf you have already paid, or would like to arrange a payment plan, please reply to this email right away.\n\nKind regards,\n{bedrijf}",
        ],
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return ReminderSettings
     */
    public function get(): array
    {
        return self::clean($this->settings->array(self::SETTING));
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return ReminderSettings
     */
    public function save(array $input): array
    {
        $clean = self::clean($input);
        $this->settings->set(self::SETTING, $clean);

        return $clean;
    }

    public static function title(string $key): string
    {
        return self::STEPS[$key]['title'] ?? $key;
    }

    /**
     * Steps in fixed order, the days strictly rising (at least a week apart) and the stop above the last step. An
     * empty text falls back to the default.
     *
     * @param  array<array-key, mixed>  $raw
     * @return ReminderSettings
     */
    public static function clean(array $raw): array
    {
        $rawSteps = is_array($raw['steps'] ?? null) ? $raw['steps'] : [];
        $byKey = [];
        foreach ($rawSteps as $step) {
            if (is_array($step) && is_string($step['key'] ?? null)) {
                $byKey[$step['key']] = $step;
            }
        }
        $previous = 0;
        $steps = [];
        foreach (self::STEPS as $key => $default) {
            $source = $byKey[$key] ?? [];
            $asked = is_int($source['days'] ?? null) ? $source['days'] : 0;
            $days = min(self::MAX_STOP_DAYS - 1, max($previous + self::MIN_STEP_GAP_DAYS, $asked > 0 ? $asked : $default['days']));
            $previous = $days;
            $line = static fn (string $field): string => trim(str_replace(["\r", "\n"], ' ', self::text($source[$field] ?? null, 200)));
            $body = static fn (string $field): string => trim(str_replace("\r", '', self::text($source[$field] ?? null, 4000)));
            $subject = $line('subject') ?: $default['subject'];
            $text = $body('text') ?: $default['text'];
            $steps[] = [
                'key' => $key,
                'title' => $default['title'],
                'enabled' => array_key_exists('enabled', $source) ? $source['enabled'] === true : $default['enabled'],
                'days' => $days,
                'subject' => $subject,
                'text' => $text,
                // Empty = the Handel text above; the same text is no own text (Melding: TAK-0406).
                'installation_subject' => $line('installation_subject') === $subject ? '' : $line('installation_subject'),
                'installation_text' => $body('installation_text') === $text ? '' : $body('installation_text'),
            ];
        }
        $asked = is_int($raw['stop_after_days'] ?? null) ? $raw['stop_after_days'] : 0;
        $stop = min(self::MAX_STOP_DAYS, max($previous + 1, $asked > 0 ? $asked : max(self::DEFAULT_STOP_DAYS, $previous + 1)));

        return ['stop_after_days' => $stop, 'steps' => $steps];
    }

    /**
     * The subject and text of a step for a kind of sale.
     *
     * @param  Step  $step
     * @return array{subject: string, text: string}
     */
    public static function mail(array $step, string $kind): array
    {
        $own = $kind === DocumentLayout::INSTALLATION;

        return [
            'subject' => $own && $step['installation_subject'] !== '' ? $step['installation_subject'] : $step['subject'],
            'text' => $own && $step['installation_text'] !== '' ? $step['installation_text'] : $step['text'],
        ];
    }

    private static function text(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr($value, 0, $length) : '';
    }
}
