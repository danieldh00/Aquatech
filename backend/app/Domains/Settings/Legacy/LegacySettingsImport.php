<?php

namespace App\Domains\Settings\Legacy;

use App\Domains\Articles\Category;
use App\Domains\Articles\DeliveryRules;
use App\Domains\Articles\Labels\LabelTemplates;
use App\Domains\Backups\DriveSettings;
use App\Domains\Dashboard\KpiSettings;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Mail\LegacyMailImport;
use App\Domains\Mail\MailLayout;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Orderpick\Dpd\DpdSettings;
use App\Domains\Quotes\QuoteTemplates;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\Modules;
use App\Domains\Settings\PublicUrl;
use App\Domains\Settings\Settings;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingType;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Settings\Theme;
use App\Domains\Webshop\CategoryDiscount;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\PaymentOptions;
use App\Domains\Webshop\SeoSettings;
use App\Domains\Webshop\ShippingSettings;
use App\Support\Legacy\LegacySchema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes every setting of the old app over (ADR 0085). All old values go into the archive `legacySettings` (secrets
 * decrypted with the old master key and encrypted again with the key of this app); the settings that exist here
 * (LegacySettingsMap, status `overgenomen`) are also written to their own setting, but only when that setting is
 * not set here yet: what the owner changed in this app always wins. A value that does not fit the rules of this
 * app is left out and reported, never forced in.
 */
final class LegacySettingsImport
{
    public const string TAKEN = 'overgenomen';

    public const string ALREADY_SET = 'al ingesteld';

    public const string INVALID = 'ongeldig';

    public const string ABSENT = 'niet ingesteld in de oude app';

    public const string NO_KEY = 'geheim niet gelezen (geen hoofdsleutel)';

    /** @var array<string, mixed> old key => decoded value (secrets in plain text) */
    private array $old = [];

    /** @var array<string, string> old key => outcome */
    private array $outcomes = [];

    private bool $dryRun = false;

    public function __construct(private readonly Settings $settings) {}

    /**
     * Reads the old settings and, unless dry-run, stores the archive and the settings that exist here.
     * `secrets` counts the secrets found, opened and unreadable; `missing_key` is true when there were secrets but
     * no master key (the next start tries again).
     *
     * @return array{outcomes: array<string, string>, secrets_found: int, secrets_opened: int, secrets_unreadable: int, missing_key: bool, archived: int}
     */
    public function run(LegacySchema $legacy, string $tenantId, ?string $masterKey, bool $dryRun): array
    {
        $this->dryRun = $dryRun;
        $this->old = [];
        $this->outcomes = [];
        $values = [];
        $secrets = [];
        $found = 0;
        $opened = 0;
        $unreadable = 0;

        foreach ($legacy->table('settings')->where('tenant_id', $tenantId)->orderBy('key')->get(['key', 'value']) as $row) {
            $key = is_string($row->key) ? $row->key : '';
            if ($key === '' || ! is_string($row->value)) {
                continue;
            }
            $decoded = json_decode($row->value, true);
            $sealed = is_array($decoded) && count($decoded) === 1 && is_string($decoded['enc'] ?? null) ? $decoded['enc'] : null;
            if ($sealed === null) {
                $values[$key] = $decoded;
                $this->old[$key] = $decoded;

                continue;
            }
            $found++;
            if ($masterKey === null) {
                $this->outcomes[$key] = self::NO_KEY;

                continue;
            }
            $plain = LegacyMailImport::open($sealed, $masterKey, $tenantId.':'.$key);
            if ($plain === null) {
                $unreadable++;
                $this->outcomes[$key] = self::INVALID;

                continue;
            }
            $opened++;
            $secrets[$key] = Crypt::encryptString($plain);
            $this->old[$key] = $plain;
        }

        if (! $dryRun) {
            $this->settings->set(ParkedSettings::KEY, ['at' => now()->toIso8601String(), 'values' => $values, 'secrets' => $secrets]);
        }

        foreach (LegacySettingsMap::SAME_KEY as $key) {
            $this->sameKey($key);
        }
        $this->publicUrl('appPublicUrl', $this->field('appPublicUrl', 'url'), 'appPublicUrl');
        $this->publicUrl('shopPayment', $this->field('shopPayment', 'publicUrl'), 'shopPublicUrl');
        $this->quoteRequestMin();
        $this->paymentOptions();
        $this->modules();
        $this->companyProfile();
        $this->invoicing();
        $this->documentLayout();
        $this->quoteTemplates();
        $this->mailLayout();
        $this->theme();
        $this->dpd();
        $this->captcha();
        $this->deliveryRules();
        $this->labelTemplates();
        $this->backups();
        foreach ((new MonitoringSettings($this->settings))->takeOver($this->old, $this->dryRun) as $key => $outcome) {
            $this->outcomes[$key] = $outcome;
        }
        $this->dashboardKpis();
        $this->categoryDiscounts();
        $this->shipping();
        $this->seo();

        foreach (LegacySettingsMap::MAP as $key => $entry) {
            if (isset($this->outcomes[$key])) {
                continue;
            }
            $this->outcomes[$key] = match ($entry['status']) {
                LegacySettingsMap::TAKEN_OVER => array_key_exists($key, $this->old) ? self::TAKEN : self::ABSENT,
                default => array_key_exists($key, $this->old) ? $entry['status'] : self::ABSENT,
            };
        }
        ksort($this->outcomes);

        return [
            'outcomes' => $this->outcomes,
            'secrets_found' => $found,
            'secrets_opened' => $opened,
            'secrets_unreadable' => $unreadable,
            'missing_key' => $found > 0 && $masterKey === null,
            'archived' => count($values) + count($secrets),
        ];
    }

    /** A setting with the same name and a simple type here: checked against the definition of this app. */
    private function sameKey(string $key): void
    {
        if (! array_key_exists($key, $this->old)) {
            return;
        }
        $definition = SettingsRegistry::definition($key);
        $value = $this->old[$key];
        $valid = match ($definition->type) {
            SettingType::Bool => is_bool($value),
            SettingType::Int => is_int($value) && $value >= (int) $definition->min && $value <= (int) $definition->max,
            SettingType::Choice => is_string($value) && array_key_exists($value, $definition->options),
            SettingType::Secret => is_string($value) && mb_strlen(trim($value)) >= (int) $definition->min && mb_strlen(trim($value)) <= (int) $definition->max,
            default => false,
        };
        $this->write($key, $key, $valid ? $value : null);
    }

    /** A public address (`appPublicUrl` was an object with `url`; the shop address sat in `shopPayment`). */
    private function publicUrl(string $oldKey, mixed $value, string $newKey): void
    {
        if (! array_key_exists($oldKey, $this->old) || ! is_string($value) || trim($value) === '') {
            return;
        }
        $this->write($oldKey, $newKey, PublicUrl::normalise($value));
    }

    /**
     * The module switches: from the old setting `modules` and from the old settings that were a switch themselves
     * (LegacySettingsMap::MODULE_SETTINGS). Only switches the old app had stored; the rest keeps its default here.
     */
    private function modules(): void
    {
        $wanted = [];
        $flags = $this->old['modules'] ?? null;
        foreach (array_keys(ModuleRegistry::all()) as $module) {
            if (isset(LegacySettingsMap::MODULE_SETTINGS[$module])) {
                [$oldKey, $field] = LegacySettingsMap::MODULE_SETTINGS[$module];
                $value = $field === null ? ($this->old[$oldKey] ?? null) : $this->field($oldKey, $field);
            } else {
                $value = is_array($flags) ? ($flags[$module] ?? null) : null;
            }
            if (is_bool($value)) {
                $wanted[$module] = $value;
            }
        }
        if ($wanted === []) {
            return;
        }
        if ($this->settings->isStored('modules')) {
            $this->outcomes['modules'] = self::ALREADY_SET;

            return;
        }
        if (! $this->dryRun) {
            (new Modules($this->settings))->update($wanted);
        }
        foreach (LegacySettingsMap::MODULE_SETTINGS as [$oldKey]) {
            if (array_key_exists($oldKey, $this->old)) {
                $this->outcomes[$oldKey] = self::TAKEN;
            }
        }
        $this->outcomes['modules'] = self::TAKEN;
    }

    /** The KPIs of the dashboard (Beheer > Modules): a key this app does not know falls away, a new one comes last. */
    private function dashboardKpis(): void
    {
        $old = $this->old['dashboardKpis'] ?? null;
        if (! array_key_exists('dashboardKpis', $this->old)) {
            return;
        }
        $this->write('dashboardKpis', KpiSettings::KEY, is_array($old) ? KpiSettings::sanitize($old) : null);
    }

    /** The company details: same fields as in the old app (Offertes and Facturen read them). */
    private function companyProfile(): void
    {
        $profile = $this->old['quoteProfile'] ?? null;
        $this->write('quoteProfile', 'quoteProfile', is_array($profile) ? $profile : null);
    }

    /** Facturen > Instellingen: the old fields in camelCase become the fields of this app. */
    private function invoicing(): void
    {
        $old = $this->old['invoicing'] ?? null;
        if (! array_key_exists('invoicing', $this->old)) {
            return;
        }
        if (! is_array($old)) {
            $this->outcomes['invoicing'] = self::INVALID;

            return;
        }
        if ($this->settings->isStored('invoicing')) {
            $this->outcomes['invoicing'] = self::ALREADY_SET;

            return;
        }
        $names = [
            'prefix' => 'prefix', 'paymentDays' => 'payment_days', 'paymentText' => 'payment_text', 'footer' => 'footer',
            'autoSend' => 'auto_send', 'mailSubject' => 'mail_subject', 'mailText' => 'mail_text', 'categories' => 'categories',
            'debtorStart' => 'debtor_start', 'draftOnDone' => 'draft_on_done',
        ];
        $input = [];
        foreach ($names as $from => $to) {
            if (array_key_exists($from, $old)) {
                $input[$to] = in_array($from, ['paymentDays', 'debtorStart'], true) && is_numeric($old[$from]) ? (int) round((float) $old[$from]) : $old[$from];
            }
        }
        $webOrders = is_array($old['webOrders'] ?? null) ? $old['webOrders'] : [];
        foreach (['enabled' => 'web_orders', 'finalize' => 'web_orders_finalize', 'creditOnApproval' => 'web_credit_on_approval'] as $from => $to) {
            if (is_bool($webOrders[$from] ?? null)) {
                $input[$to] = $webOrders[$from];
            }
        }
        if (! $this->dryRun) {
            (new InvoiceSettings($this->settings))->save($input);
        }
        $this->outcomes['invoicing'] = self::TAKEN;
    }

    /** Beheer > Documentopmaak: same fields; a value of the wrong type or an unusable logo falls back to the default. */
    private function documentLayout(): void
    {
        $old = $this->old['documentLayout'] ?? null;
        if (! is_array($old)) {
            return;
        }
        $choices = [
            'logoMode' => DocumentLayout::LOGO_MODES, 'logoPosition' => DocumentLayout::LOGO_POSITIONS,
            'headerStyle' => DocumentLayout::HEADER_STYLES, 'font' => DocumentLayout::FONTS,
        ];
        $layout = [];
        foreach (DocumentLayout::DEFAULTS as $field => $default) {
            $value = $old[$field] ?? null;
            if (get_debug_type($value) !== get_debug_type($default) || ! (is_bool($value) || is_int($value) || is_string($value))) {
                continue;
            }
            if (isset($choices[$field]) && ! in_array($value, $choices[$field], true)) {
                continue;
            }
            $layout[$field] = $value;
        }
        if (($layout['logo'] ?? '') !== '' && ! DocumentLayout::validLogo((string) $layout['logo'])) {
            $layout['logo'] = '';
        }
        if (($layout['logoMode'] ?? null) === 'custom' && ($layout['logo'] ?? '') === '') {
            $layout['logoMode'] = 'default';
        }
        if ($this->settings->isStored('documentLayout')) {
            $this->outcomes['documentLayout'] = self::ALREADY_SET;

            return;
        }
        if (! $this->dryRun) {
            (new DocumentLayout($this->settings))->save($layout);
        }
        $this->outcomes['documentLayout'] = self::TAKEN;
    }

    /** Offertes: the templates (texts and standard lines); lines go from euros to cents, a template without content falls away. */
    private function quoteTemplates(): void
    {
        if (! array_key_exists('quoteTemplates', $this->old)) {
            return;
        }
        $templates = QuoteTemplates::fromOld($this->old['quoteTemplates']);
        if ($this->settings->isStored(QuoteTemplates::KEY)) {
            $this->outcomes['quoteTemplates'] = self::ALREADY_SET;

            return;
        }
        if (! $this->dryRun && $templates !== []) {
            $this->settings->set(QuoteTemplates::KEY, ['templates' => $templates]);
        }
        $this->outcomes['quoteTemplates'] = $templates === [] ? self::INVALID : self::TAKEN;
    }

    /** Beheer > Mail-opmaak: same field names; the per-type texts of the old app stay in the archive. */
    private function mailLayout(): void
    {
        $old = $this->old['mailLayout'] ?? null;
        if (! is_array($old)) {
            return;
        }
        if ($this->settings->isStored('mailLayout')) {
            $this->outcomes['mailLayout'] = self::ALREADY_SET;

            return;
        }
        if (! $this->dryRun) {
            (new MailLayout($this->settings))->save($old);
        }
        $this->outcomes['mailLayout'] = self::TAKEN;
    }

    /** Beheer > Kleuren: a colour that has too little contrast with white under the rules here keeps the default. */
    private function theme(): void
    {
        $old = $this->old['theme'] ?? null;
        if (! is_array($old)) {
            return;
        }
        if ($this->settings->isStored('theme')) {
            $this->outcomes['theme'] = self::ALREADY_SET;

            return;
        }
        $colors = [];
        $rejected = false;
        foreach (array_keys(Theme::FIELDS) as $field) {
            $color = is_string($old[$field] ?? null) ? strtolower(trim($old[$field])) : null;
            if ($color === null || preg_match('/^#[0-9a-f]{6}$/', $color) !== 1) {
                continue;
            }
            if (Theme::problem($field, $color) !== null) {
                $rejected = true;

                continue;
            }
            $colors[$field] = $color;
        }
        if (! $this->dryRun) {
            (new Theme($this->settings))->save($colors);
        }
        $this->outcomes['theme'] = $rejected ? self::TAKEN.' (kleur met te weinig contrast blijft standaard)' : self::TAKEN;
    }

    /** Beheer > Etiketten: the old templates (camelCase fields), cleaned by the rules of this app (ADR 0111). */
    private function labelTemplates(): void
    {
        $old = $this->old['labelTemplates'] ?? null;
        if (! is_array($old)) {
            return;
        }
        if ($this->settings->isStored(LabelTemplates::KEY)) {
            $this->outcomes['labelTemplates'] = self::ALREADY_SET;

            return;
        }
        if (! $this->dryRun) {
            $this->settings->set(LabelTemplates::KEY, LabelTemplates::clean($old));
        }
        $this->outcomes['labelTemplates'] = self::TAKEN;
    }

    /** Beheer > Koppelingen > DPD verzendlabels: the old field names, the password from the old secret. */
    private function dpd(): void
    {
        $old = $this->old['dpd'] ?? null;
        if (! is_array($old)) {
            return;
        }
        // Without the master key the password could not be opened: store nothing yet, so the next start (with the
        // key) takes the whole DPD set over instead of finding a config without password and calling it "already set".
        if (($this->outcomes['dpdPassword'] ?? null) === self::NO_KEY) {
            $this->outcomes['dpd'] = self::NO_KEY;

            return;
        }
        if ($this->settings->isStored(DpdSettings::KEY)) {
            $this->outcomes['dpd'] = self::ALREADY_SET;
            $this->outcomes['dpdPassword'] = self::ALREADY_SET;

            return;
        }
        $sender = is_array($old['sender'] ?? null) ? $old['sender'] : [];
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';
        $config = [
            'enabled' => ($old['enabled'] ?? false) === true,
            'test' => ($old['test'] ?? true) !== false,
            'delis_id' => $text($old['delisId'] ?? null),
            'depot' => $text($old['depot'] ?? null),
            'sender' => [
                'name' => $text($sender['name'] ?? null), 'street' => $text($sender['street'] ?? null),
                'postcode' => $text($sender['postcode'] ?? null), 'city' => $text($sender['city'] ?? null),
                'phone' => $text($sender['phone'] ?? null), 'email' => $text($sender['email'] ?? null),
            ],
        ];
        $password = $this->old['dpdPassword'] ?? null;
        if (! $this->dryRun) {
            (new DpdSettings($this->settings))->save($config, is_string($password) ? $password : null);
        }
        $this->outcomes['dpd'] = self::TAKEN;
        if (is_string($password)) {
            $this->outcomes['dpdPassword'] = self::TAKEN;
        }
    }

    /**
     * The invisible captcha (ADR 0121): the old app only had Google reCAPTCHA v3, so the provider is that; the secret
     * comes from the old secret. As with DPD nothing is stored without the master key, so the next start takes the set over.
     */
    private function captcha(): void
    {
        $old = $this->old['captcha'] ?? null;
        if (! is_array($old)) {
            return;
        }
        if (($this->outcomes['captchaSecret'] ?? null) === self::NO_KEY) {
            $this->outcomes['captcha'] = self::NO_KEY;

            return;
        }
        if ($this->settings->isStored(CaptchaSettings::KEY)) {
            $this->outcomes['captcha'] = self::ALREADY_SET;
            $this->outcomes['captchaSecret'] = self::ALREADY_SET;

            return;
        }
        $secret = $this->old['captchaSecret'] ?? null;
        $config = CaptchaSettings::clean([
            'enabled' => ($old['enabled'] ?? false) === true,
            'provider' => CaptchaSettings::RECAPTCHA,
            'site_key' => $old['siteKey'] ?? '',
            'min_score' => $old['minScore'] ?? 0.5,
            'on_unreachable' => $old['onUnreachable'] ?? 'allow',
        ]);
        if (! $this->dryRun) {
            (new CaptchaSettings($this->settings))->save($config, is_string($secret) && $secret !== '' ? $secret : null);
        }
        $this->outcomes['captcha'] = self::TAKEN;
        if (is_string($secret) && $secret !== '') {
            $this->outcomes['captchaSecret'] = self::TAKEN;
        }
    }

    /**
     * Delivery methods per category (ADR 0093). The old app hung them on the slug of a webshop menu category; here they hang
     * on an own article category. A slug counts when exactly one active category has that name as slug; the rest is left out.
     */
    private function deliveryRules(): void
    {
        $old = $this->old['deliveryRules'] ?? null;
        $entries = is_array($old) && is_array($old['categories'] ?? null) ? $old['categories'] : [];
        if ($entries === []) {
            return;
        }
        $bySlug = self::categoriesBySlug();
        $categories = [];
        foreach ($entries as $entry) {
            $categoryId = self::categoryOf($bySlug, is_array($entry) ? ($entry['categorySlug'] ?? null) : null);
            $rules = DeliveryRules::clean(is_array($entry) ? ($entry['rules'] ?? null) : null);
            if ($categoryId === null || $rules === [] || isset($categories[$categoryId])) {
                continue;
            }
            $categories[$categoryId] = ['category_id' => $categoryId, 'rules' => $rules];
            if (count($categories) >= DeliveryTerms::MAX_CATEGORIES) {
                break;
            }
        }
        $this->write('deliveryRules', DeliveryTerms::SETTING, $categories === [] ? null : ['categories' => array_values($categories)]);
    }

    /**
     * Discounts per category for business customers (ADR 0122). The old app hung them on the slug of a webshop menu
     * category; here they are rows of `shop_category_discounts` on an own article category, matched on the slug of its
     * name like the delivery rules. Only when there are no discounts here yet; an unknown or double name is left out.
     */
    private function categoryDiscounts(): void
    {
        $old = $this->old['categoryDiscounts'] ?? null;
        $entries = is_array($old) && is_array($old['rules'] ?? null) ? $old['rules'] : [];
        if ($entries === []) {
            return;
        }
        if (CategoryDiscount::query()->exists()) {
            $this->outcomes['categoryDiscounts'] = self::ALREADY_SET;

            return;
        }
        $bySlug = self::categoriesBySlug();
        $discounts = [];
        foreach ($entries as $entry) {
            $categoryId = self::categoryOf($bySlug, is_array($entry) ? ($entry['categorySlug'] ?? null) : null);
            $percent = is_array($entry) && is_numeric($entry['discountPct'] ?? null) ? (float) $entry['discountPct'] : 0.0;
            $basisPoints = (int) round($percent * 100);
            if ($categoryId === null || $basisPoints < 1 || $basisPoints > CategoryDiscount::MAX_BP || isset($discounts[$categoryId])) {
                continue;
            }
            $discounts[$categoryId] = $basisPoints;
        }
        if ($discounts === []) {
            $this->outcomes['categoryDiscounts'] = self::INVALID;

            return;
        }
        if (! $this->dryRun) {
            DB::transaction(function () use ($discounts): void {
                foreach ($discounts as $categoryId => $basisPoints) {
                    (new CategoryDiscount)->forceFill(['category_id' => $categoryId, 'discount_bp' => $basisPoints])->save();
                }
            });
        }
        $this->outcomes['categoryDiscounts'] = self::TAKEN;
    }

    /**
     * The active article categories by the slug of their name (a list: two categories can have the same name).
     *
     * @return array<string, list<string>>
     */
    private static function categoriesBySlug(): array
    {
        $bySlug = [];
        foreach (Category::query()->whereNull('archived_at')->get(['id', 'name']) as $category) {
            $bySlug[Str::slug($category->name)][] = $category->id;
        }

        return $bySlug;
    }

    /**
     * The one category for an old webshop slug, or null when none or more than one category fits.
     *
     * @param  array<string, list<string>>  $bySlug
     */
    private static function categoryOf(array $bySlug, mixed $slug): ?string
    {
        $ids = is_string($slug) ? ($bySlug[Str::slug($slug)] ?? []) : [];

        return count($ids) === 1 ? $ids[0] : null;
    }

    /**
     * From which amount the quote request button shows (ADR 0094): `shopPayment.quoteRequestMin` in euros, here whole euros.
     * The on/off switch is the module `webshop-offerte`. Part of `shopPayment`, so it does not change that outcome.
     */
    private function quoteRequestMin(): void
    {
        $value = $this->field('shopPayment', 'quoteRequestMin');
        if (! is_numeric($value) || $this->settings->isStored('shopQuoteRequestMinEuro')) {
            return;
        }
        $euros = (int) round((float) $value);
        if ($euros >= 1 && $euros <= 1000000 && ! $this->dryRun) {
            $this->settings->set('shopQuoteRequestMinEuro', $euros);
        }
    }

    /**
     * How customers may pay (Beheer > Webshop > Betalen): `shopPayment.online`, `onAccount`, `holdHours` and `paymentReminder` of the
     * old shop. Part of `shopPayment`, so it does not change that outcome; a value that does not fit is left out.
     */
    private function paymentOptions(): void
    {
        if ($this->settings->isStored(PaymentOptions::KEY)) {
            return;
        }
        $options = [];
        $online = $this->field('shopPayment', 'online');
        if (is_bool($online)) {
            $options['online'] = $online;
        }
        $onAccount = $this->field('shopPayment', 'onAccount');
        if (is_string($onAccount) && in_array($onAccount, PaymentOptions::ON_ACCOUNT, true)) {
            $options['on_account'] = $onAccount;
        }
        $hours = $this->field('shopPayment', 'holdHours');
        if (is_numeric($hours) && (int) $hours >= 1 && (int) $hours <= PaymentOptions::MAX_HOLD_HOURS) {
            $options['hold_hours'] = (int) $hours;
        }
        $reminder = $this->field('shopPayment', 'paymentReminder');
        if (is_bool($reminder)) {
            $options['payment_reminder'] = $reminder;
        }
        $days = $this->field('shopPayment', 'accountHoldDays');
        if (is_numeric($days) && (int) $days >= 0 && (int) $days <= PaymentOptions::MAX_ACCOUNT_HOLD_DAYS) {
            $options['account_hold_days'] = (int) $days;
        }
        if ($options !== [] && ! $this->dryRun) {
            $this->settings->set(PaymentOptions::KEY, $options);
        }
    }

    /**
     * Shipping methods, rates and lead times of the shop (ADR 0123): the old value converted (amounts from euros to
     * cents, camelCase to the names here) and cleaned with the same rules as the old shipping.js.
     */
    private function shipping(): void
    {
        if (! array_key_exists('shopShipping', $this->old)) {
            return;
        }
        $this->write('shopShipping', ShippingSettings::KEY, ShippingSettings::fromLegacy($this->old['shopShipping']));
    }

    /**
     * Findability of the shop (ADR 0123): only `indexing`, and only when it was switched on on purpose (true).
     */
    private function seo(): void
    {
        if (! array_key_exists('shopSeo', $this->old)) {
            return;
        }
        $old = $this->old['shopSeo'];
        $this->write('shopSeo', SeoSettings::KEY, is_array($old) ? ['indexing' => ($old['indexing'] ?? false) === true] : null);
    }

    /** Stores one value when the setting here is still empty; null means the old value does not fit here. */
    private function write(string $oldKey, string $newKey, mixed $value): void
    {
        if ($value === null) {
            $this->outcomes[$oldKey] = self::INVALID;

            return;
        }
        if ($this->settings->isStored($newKey)) {
            $this->outcomes[$oldKey] = self::ALREADY_SET;

            return;
        }
        if (! $this->dryRun) {
            $this->settings->set($newKey, $value);
        }
        $this->outcomes[$oldKey] = self::TAKEN;
    }

    /** A field of an old object setting, or null. */
    private function field(string $oldKey, string $field): mixed
    {
        $value = $this->old[$oldKey] ?? null;

        return is_array($value) ? ($value[$field] ?? null) : null;
    }

    /**
     * Beheer > Back-ups and Koppelingen > Google Drive (ADR 0115): the Drive copy, its secrets and the check. Without
     * the master key the secrets could not be opened: store nothing yet, so the next start takes the whole set over.
     */
    private function backups(): void
    {
        $secrets = ['backupDriveClientSecret', 'backupDriveRefreshToken'];
        foreach ($secrets as $key) {
            if (($this->outcomes[$key] ?? null) === self::NO_KEY) {
                foreach (['backupKeepDays', 'backupDrive', 'backupDriveState', 'driveRestoreTest'] as $other) {
                    if (array_key_exists($other, $this->old)) {
                        $this->outcomes[$other] = self::NO_KEY;
                    }
                }

                return;
            }
        }
        foreach ((new DriveSettings($this->settings))->takeOver($this->old, $this->dryRun) as $key => $outcome) {
            $this->outcomes[$key] = $outcome;
        }
    }
}
