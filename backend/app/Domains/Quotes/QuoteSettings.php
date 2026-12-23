<?php

namespace App\Domains\Quotes;

use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Settings\Settings;

/**
 * The quote settings of the organisation (setting `quoting`, Offertes > Instellingen): numbering, validity, rates for
 * labour and call-out, markup, default texts and the mail. Money in cents, percentages in basis points. Defaults follow
 * the old app (hub/backend/src/verkoop/quotes.js, PROFILE_DEFAULTS). The company details live in `quoteProfile`
 * (InvoiceSettings::profile), shared with the invoices.
 *
 * The texts are per kind of quote (ADR 0172): `title`, `intro`, `terms` and the mail for Installatie, the same names with
 * `trade_` for Handel. Travel and the helpers belong to Installatie quotes.
 *
 * @phpstan-type QuotingSettings array{number_prefix: string, valid_days: int, hourly_rate_cents: int, hourly_cost_cents: int, min_margin_bp: int, markup_bp: int, vat_rate: int, call_out_cents: int, intro: string, terms: string, mail_subject: string, mail_text: string, title: string, trade_title: string, trade_intro: string, trade_terms: string, trade_mail_subject: string, trade_mail_text: string, terms_line: string, trade_terms_line: string, deposit_invoice: bool, departure_address: string, km_rate_cents: int|null, travel_rate_cents: int|null, day_hours_hundredths: int, installers_per_van: int, default_installers: int, travel_in_day: bool, helpers: list<array{key: string, name: string, cost_rate_cents: int, tempo_pct: int, days: int|null}>}
 */
final class QuoteSettings
{
    public const string DEFAULT_INTRO = 'Naar aanleiding van ons gesprek bieden wij u vrijblijvend de aanleg aan van een automatisch beregeningssysteem, volgens het ontwerp dat wij voor uw tuin hebben gemaakt.';

    public const string DEFAULT_TERMS = 'Alle bedragen zijn in euro\'s. Deze offerte is geldig tot de genoemde datum. Meerwerk voeren wij alleen in overleg uit, op basis van nacalculatie. Graafwerk gaat uit van een normaal bewerkbare grond zonder obstakels of kabels en leidingen in het tracé. Na akkoord plannen wij de werkzaamheden in overleg in.';

    public const string DEFAULT_TITLE = 'Offerte levering en installatie';

    public const string DEFAULT_TRADE_TITLE = 'Offerte levering';

    public const string DEFAULT_TRADE_INTRO = 'Naar aanleiding van uw aanvraag bieden wij u vrijblijvend de levering aan van de onderstaande artikelen.';

    public const string DEFAULT_TRADE_TERMS = 'Alle bedragen zijn in euro\'s. Deze offerte is geldig tot de genoemde datum. De levertijd geven wij door na uw akkoord. Wij bezorgen op het opgegeven adres; verzendkosten staan apart vermeld. Ongebruikte artikelen in de originele verpakking kunt u in overleg retourneren.';

    /** The line at the end of the quote PDF that points to the attached general terms (ADR 0175). */
    public const string DEFAULT_TERMS_LINE = 'Op deze offerte zijn de algemene voorwaarden van {bedrijf} van toepassing. Deze zijn bijgevoegd.';

    public const string ENGLISH_TERMS_LINE = 'The general terms and conditions of {bedrijf} apply to this quotation. They are attached.';

    public const string DEFAULT_DEPARTURE = 'Nunspeet';

    public const string DEFAULT_SUBJECT = 'Offerte {nummer} van {bedrijf}';

    public const string DEFAULT_MAIL = "Beste {klant},\n\nHierbij ontvangt u onze offerte {nummer}{titel}. U kunt de offerte online bekijken en digitaal accorderen via deze link:\n\n{link}\n\nDe offerte is geldig tot {geldig_tot}. De offerte zit ook als pdf in de bijlage.\n\nMet vriendelijke groet,\n{bedrijf}";

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return QuotingSettings
     */
    public function get(): array
    {
        return self::clean($this->settings->array('quoting'));
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return QuotingSettings
     */
    public function save(array $input): array
    {
        $clean = self::clean($input);
        $this->settings->set('quoting', $clean);

        return $clean;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return QuotingSettings
     */
    public static function clean(array $raw): array
    {
        $int = static fn (string $key, int $min, int $max, int $default): int => is_int($raw[$key] ?? null) ? max($min, min($max, $raw[$key])) : $default;
        $text = static fn (string $key, int $length, string $default): string => is_string($raw[$key] ?? null) ? mb_substr($raw[$key], 0, $length) : $default;
        $prefix = array_key_exists('number_prefix', $raw) ? (string) preg_replace('/[^0-9A-Za-z._\/-]/', '', $text('number_prefix', 12, '')) : 'OF-';
        $vat = $int('vat_rate', 0, 21, 21);
        $subject = trim(str_replace(["\r", "\n"], ' ', $text('mail_subject', 200, '')));
        $mail = trim($text('mail_text', 4000, ''));
        // Settings from before the mail of Handel existed: Handel uses the mail that was already set. Emptied later is the standard text.
        $tradeSubject = trim(str_replace(["\r", "\n"], ' ', $text('trade_mail_subject', 200, '')));
        $tradeSubject = $tradeSubject !== '' ? $tradeSubject : ($subject !== '' && ! array_key_exists('trade_mail_subject', $raw) ? $subject : self::DEFAULT_SUBJECT);
        $tradeMail = trim($text('trade_mail_text', 4000, ''));
        $tradeMail = $tradeMail !== '' ? $tradeMail : ($mail !== '' && ! array_key_exists('trade_mail_text', $raw) ? $mail : self::DEFAULT_MAIL);
        $title = trim($text('title', 80, ''));
        $tradeTitle = trim($text('trade_title', 80, ''));
        $departure = trim($text('departure_address', 200, ''));
        // Emptied (it arrives as null) = no line about the terms on the PDF.
        $termsLine = static fn (string $key): string => $text($key, 500, array_key_exists($key, $raw) ? '' : self::DEFAULT_TERMS_LINE);
        $optional = static fn (string $key, int $max): ?int => is_int($raw[$key] ?? null) ? max(0, min($max, $raw[$key])) : null;

        return [
            'number_prefix' => $prefix,
            'valid_days' => $int('valid_days', 1, 365, 30),
            'hourly_rate_cents' => $int('hourly_rate_cents', 0, 1000000, 5500),
            'hourly_cost_cents' => $int('hourly_cost_cents', 0, 1000000, 0),
            'min_margin_bp' => $int('min_margin_bp', 0, 9900, 0),
            'markup_bp' => $int('markup_bp', -10000, 100000, 0),
            'vat_rate' => in_array($vat, [0, 9, 21], true) ? $vat : 21,
            'call_out_cents' => $int('call_out_cents', 0, 10000000, 0),
            'intro' => $text('intro', 4000, self::DEFAULT_INTRO),
            'terms' => $text('terms', 6000, self::DEFAULT_TERMS),
            // Empty = the mail of Handel (texts() fills it in); the same text as Handel is no own text.
            'mail_subject' => $subject === $tradeSubject ? '' : $subject,
            'mail_text' => $mail === $tradeMail ? '' : $mail,
            'title' => $title !== '' ? $title : self::DEFAULT_TITLE,
            'trade_title' => $tradeTitle !== '' ? $tradeTitle : self::DEFAULT_TRADE_TITLE,
            'trade_intro' => $text('trade_intro', 4000, self::DEFAULT_TRADE_INTRO),
            'trade_terms' => $text('trade_terms', 6000, self::DEFAULT_TRADE_TERMS),
            'trade_mail_subject' => $tradeSubject,
            'trade_mail_text' => $tradeMail,
            'terms_line' => $termsLine('terms_line'),
            'trade_terms_line' => $termsLine('trade_terms_line'),
            'deposit_invoice' => ($raw['deposit_invoice'] ?? true) !== false,
            'departure_address' => $departure !== '' ? $departure : self::DEFAULT_DEPARTURE,
            'km_rate_cents' => $optional('km_rate_cents', 100_000),
            'travel_rate_cents' => $optional('travel_rate_cents', 1_000_000),
            'day_hours_hundredths' => $int('day_hours_hundredths', 100, 2400, 800),
            'installers_per_van' => $int('installers_per_van', 1, 9, 2),
            'default_installers' => $int('default_installers', 1, 20, 1),
            'travel_in_day' => ($raw['travel_in_day'] ?? false) === true,
            'helpers' => InstallationInput::helpers($raw['helpers'] ?? null),
        ];
    }

    /**
     * The document title, default texts and mail of a kind of quote.
     *
     * @param  QuotingSettings  $settings
     * @return array{title: string, intro: string, terms: string, mail_subject: string, mail_text: string, terms_line: string}
     */
    public static function texts(array $settings, string $kind): array
    {
        return $kind === Quote::INSTALLATION
            ? ['title' => $settings['title'], 'intro' => $settings['intro'], 'terms' => $settings['terms'], 'mail_subject' => $settings['mail_subject'] !== '' ? $settings['mail_subject'] : $settings['trade_mail_subject'], 'mail_text' => $settings['mail_text'] !== '' ? $settings['mail_text'] : $settings['trade_mail_text'], 'terms_line' => $settings['terms_line']]
            : ['title' => $settings['trade_title'], 'intro' => $settings['trade_intro'], 'terms' => $settings['trade_terms'], 'mail_subject' => $settings['trade_mail_subject'], 'mail_text' => $settings['trade_mail_text'], 'terms_line' => $settings['trade_terms_line']];
    }

    /**
     * The settings from the old company profile (`quoteProfile` with euros and percentages as decimals), for the
     * take-over at the first start.
     *
     * @param  array<array-key, mixed>  $profile
     * @param  array<array-key, mixed>  $depositSetting  the old setting `depositInvoice`
     * @return QuotingSettings
     */
    public static function fromOldProfile(array $profile, array $depositSetting): array
    {
        $cents = static fn (string $key): ?int => is_numeric($profile[$key] ?? null) ? (int) round((float) $profile[$key] * 100) : null;
        $raw = [
            'number_prefix' => is_string($profile['numberPrefix'] ?? null) ? $profile['numberPrefix'] : null,
            'valid_days' => is_numeric($profile['validDays'] ?? null) ? (int) $profile['validDays'] : null,
            'hourly_rate_cents' => $cents('hourlyRate'),
            'hourly_cost_cents' => $cents('hourlyCost'),
            'min_margin_bp' => $cents('minMarginPct'),
            'markup_bp' => $cents('markupPct'),
            'vat_rate' => is_numeric($profile['vatRate'] ?? null) ? (int) $profile['vatRate'] : null,
            'call_out_cents' => $cents('callOutFee'),
            'intro' => $profile['intro'] ?? null,
            'terms' => $profile['terms'] ?? null,
            'deposit_invoice' => ($depositSetting['enabled'] ?? true) !== false,
        ];

        return self::clean(array_filter($raw, static fn (mixed $value): bool => $value !== null));
    }

    /**
     * Fills {placeholders}; an unknown placeholder stays as it is.
     *
     * @param  array<string, string>  $values
     */
    public static function fill(string $template, array $values): string
    {
        return (string) preg_replace_callback('/\{([a-z_]+)\}/', static fn (array $match): string => $values[$match[1]] ?? $match[0], $template);
    }
}
