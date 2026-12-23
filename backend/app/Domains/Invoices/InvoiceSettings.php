<?php

namespace App\Domains\Invoices;

use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Settings;

/**
 * The invoice settings of the organisation (setting `invoicing`, Facturen > Instellingen) and the company details on
 * the documents (setting `quoteProfile`, shared with Offertes as in the old app; keys in camelCase there). Stored values are completed with the defaults; unknown fields fall away.
 * Defaults follow the old app (hub/frontend/facturen/invoice-core.js).
 *
 * @phpstan-type Category array{name: string, account: string}
 * @phpstan-type InvoicingSettings array{prefix: string, payment_days: int, payment_text: string, footer: string, auto_send: bool, mail_subject: string, mail_text: string, installation_mail_subject: string, installation_mail_text: string, web_orders: bool, web_orders_finalize: bool, supplement_pay_link_from_cents: int|null, web_credit_on_approval: bool, debtor_start: int, draft_on_done: bool, categories: array<string, Category>}
 * @phpstan-type CompanyProfile array{company_name: string, address: string, email: string, phone: string, website: string, kvk: string, vat_number: string, iban: string, bic: string}
 */
final class InvoiceSettings
{
    public const string DEFAULT_PAYMENT_TEXT = 'Wij verzoeken u het totaalbedrag binnen {dagen} dagen over te maken op {iban} onder vermelding van factuurnummer {nummer}.';

    public const string ENGLISH_PAYMENT_TEXT = 'Please transfer the total amount within {dagen} days to {iban}, quoting invoice number {nummer}.';

    public const string DEFAULT_SUBJECT = '{soort} {nummer} van {bedrijf}';

    public const string DEFAULT_MAIL = "Beste {klant},\n\nIn de bijlage vindt u {soort_klein} {nummer} van {datum} voor {bedrag} incl. btw.\n\n{betaling}\n\nMet vriendelijke groet,\n{bedrijf}";

    /** Known names and ledger accounts of the chart of accounts of Visma eAccounting; the rest is filled in by the owner. */
    private const array KNOWN = ['arbeid:21' => ['name' => 'Omzet diensten hoog tarief', 'account' => '8140']];

    /** First debtor number of the organisation (as in the old app: 1000); the number is the highest plus one, but at least this. */
    public const int DEFAULT_DEBTOR_START = 1000;

    public const int MAX_DEBTOR_START = 99999999;

    private const array RATE_NAMES = [21 => 'hoog (21%)', 9 => 'laag (9%)', 0 => '0%'];

    public const array PROFILE_FIELDS = [
        'company_name' => 200, 'address' => 400, 'email' => 200, 'phone' => 40, 'website' => 200, 'kvk' => 20, 'vat_number' => 30,
        'iban' => 40, 'bic' => 20,
    ];

    /** Field names in the stored setting `quoteProfile` where they differ from the API. */
    private const array STORED_KEYS = ['company_name' => 'companyName', 'vat_number' => 'vatNumber'];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return InvoicingSettings
     */
    public function get(): array
    {
        return self::clean($this->settings->array('invoicing'));
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    public function save(array $input): void
    {
        $this->settings->set('invoicing', self::clean($input));
    }

    /**
     * @param  string|null  $kind  handel or installatie: the company block of that kind on top (ADR 0175)
     * @return CompanyProfile
     */
    public function profile(?string $kind = null): array
    {
        $stored = $this->settings->array('quoteProfile');
        $profile = [];
        foreach (array_keys(self::PROFILE_FIELDS) as $field) {
            $profile[$field] = $stored[self::STORED_KEYS[$field] ?? $field] ?? null;
        }

        $own = (new DocumentLayout($this->settings))->company($kind);
        foreach (['company_name' => 'name', 'address' => 'address', 'email' => 'email', 'phone' => 'phone', 'website' => 'website'] as $field => $name) {
            $profile[$field] = $own[$name] ?? $profile[$field];
        }
        if (isset($own['iban']) && self::plainIban($own['iban']) !== self::plainIban($profile['iban'])) {
            // The BIC belongs to the general account; the payment QR works without it.
            $profile['iban'] = $own['iban'];
            $profile['bic'] = null;
        }

        return self::cleanProfile($profile);
    }

    /**
     * The name on the bank account of a kind of sale: the brand of the kind only with an account of its own, else the
     * general company name, because the bank of the customer compares it.
     */
    public function payee(string $kind): string
    {
        $general = $this->profile();
        $own = $this->profile($kind);

        return self::plainIban($own['iban']) === self::plainIban($general['iban']) && $general['company_name'] !== '' ? $general['company_name'] : $own['company_name'];
    }

    /**
     * The kinds of sale whose customers know where to pay: with an IBAN of their own or the general one.
     *
     * @return list<string>
     */
    public function kindsWithIban(): array
    {
        return array_values(array_filter(DocumentLayout::KINDS, fn (string $kind): bool => $this->profile($kind)['iban'] !== ''));
    }

    private static function plainIban(mixed $iban): string
    {
        return is_string($iban) ? strtoupper((string) preg_replace('/\s+/', '', $iban)) : '';
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    public function saveProfile(array $input): void
    {
        // Merge: the old app keeps more in this setting (hourly cost, minimum margin) that must stay.
        $stored = $this->settings->array('quoteProfile');
        foreach (self::cleanProfile($input) as $field => $value) {
            $stored[self::STORED_KEYS[$field] ?? $field] = $value;
        }
        $this->settings->set('quoteProfile', $stored);
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return InvoicingSettings
     */
    public static function clean(array $raw): array
    {
        $rawCategories = is_array($raw['categories'] ?? null) ? $raw['categories'] : [];
        $categories = [];
        foreach (array_keys(InvoiceMath::GROUPS) as $group) {
            foreach (InvoiceMath::VAT_RATES as $rate) {
                $key = InvoiceMath::key($group, $rate);
                $category = is_array($rawCategories[$key] ?? null) ? $rawCategories[$key] : [];
                $name = trim(self::text($category['name'] ?? null, 80));
                $account = array_key_exists('account', $category)
                    ? (string) preg_replace('/[^0-9A-Za-z.-]/', '', self::text($category['account'], 20))
                    : (self::KNOWN[$key]['account'] ?? '');
                $categories[$key] = ['name' => $name !== '' ? $name : self::defaultName($group, $rate), 'account' => $account];
            }
        }
        $prefix = array_key_exists('prefix', $raw) ? (string) preg_replace('/[^0-9A-Za-z._\/-]/', '', self::text($raw['prefix'], 12)) : 'F';
        $days = $raw['payment_days'] ?? 14;
        $line = static fn (string $key): string => trim(str_replace(["\r", "\n"], ' ', self::text($raw[$key] ?? null, 200)));
        $subject = $line('mail_subject') ?: self::DEFAULT_SUBJECT;
        $mail = trim(self::text($raw['mail_text'] ?? null, 4000)) ?: self::DEFAULT_MAIL;
        $installationSubject = $line('installation_mail_subject');
        $installationMail = trim(self::text($raw['installation_mail_text'] ?? null, 4000));
        $paymentText = $raw['payment_text'] ?? null;
        $start = $raw['debtor_start'] ?? null;

        return [
            'prefix' => $prefix,
            'payment_days' => is_int($days) ? max(0, min(365, $days)) : 14,
            'payment_text' => is_string($paymentText) ? self::text($paymentText, 1000) : self::DEFAULT_PAYMENT_TEXT,
            'footer' => self::text($raw['footer'] ?? null, 1000),
            'auto_send' => ($raw['auto_send'] ?? false) === true,
            'mail_subject' => $subject,
            'mail_text' => $mail,
            // Empty = the Handel text above; the same text is no own text.
            'installation_mail_subject' => $installationSubject === $subject ? '' : $installationSubject,
            'installation_mail_text' => $installationMail === $mail ? '' : $installationMail,
            'web_orders' => ($raw['web_orders'] ?? true) !== false,
            'web_orders_finalize' => ($raw['web_orders_finalize'] ?? true) !== false,
            'supplement_pay_link_from_cents' => is_int($raw['supplement_pay_link_from_cents'] ?? null) && $raw['supplement_pay_link_from_cents'] > 0 ? min($raw['supplement_pay_link_from_cents'], 100_000_000) : null,
            'web_credit_on_approval' => ($raw['web_credit_on_approval'] ?? false) === true,
            'debtor_start' => is_int($start) ? max(1, min(self::MAX_DEBTOR_START, $start)) : self::DEFAULT_DEBTOR_START,
            'draft_on_done' => ($raw['draft_on_done'] ?? true) !== false,
            'categories' => $categories,
        ];
    }

    /**
     * The subject and text of the invoice mail for a kind of sale (Melding: TAK-0406).
     *
     * @param  InvoicingSettings  $settings
     * @return array{subject: string, text: string}
     */
    public static function mail(array $settings, string $kind): array
    {
        $own = $kind === DocumentLayout::INSTALLATION ? ['subject' => $settings['installation_mail_subject'], 'text' => $settings['installation_mail_text']] : ['subject' => '', 'text' => ''];

        return ['subject' => $own['subject'] !== '' ? $own['subject'] : $settings['mail_subject'], 'text' => $own['text'] !== '' ? $own['text'] : $settings['mail_text']];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return CompanyProfile
     */
    public static function cleanProfile(array $raw): array
    {
        $profile = [];
        foreach (self::PROFILE_FIELDS as $field => $length) {
            $profile[$field] = trim(self::text($raw[$field] ?? null, $length));
        }

        /** @var CompanyProfile $profile */
        return $profile;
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

    private static function defaultName(string $group, int $rate): string
    {
        return self::KNOWN[InvoiceMath::key($group, $rate)]['name'] ?? 'Omzet '.mb_strtolower(InvoiceMath::GROUPS[$group]).' '.self::RATE_NAMES[$rate];
    }

    private static function text(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr($value, 0, $length) : '';
    }
}
