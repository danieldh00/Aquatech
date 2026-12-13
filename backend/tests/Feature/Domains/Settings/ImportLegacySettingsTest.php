<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Articles\Category;
use App\Domains\Auth\LegacyPassword;
use App\Domains\Backups\DriveSettings;
use App\Domains\Dashboard\KpiSettings;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Mail\LegacyMailImport;
use App\Domains\Mail\MailLayout;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Orderpick\Dpd\DpdSettings;
use App\Domains\Quotes\QuoteTemplates;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Settings\Theme;
use App\Domains\Team\Role;
use App\Domains\Webshop\CategoryDiscount;
use App\Domains\Webshop\SeoSettings;
use App\Domains\Webshop\ShippingSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\Domains\Auth\LegacyPasswordTest;
use Tests\TestCase;

/** instellingen:import-oud reads a fake old schema in the same transaction as the test, so nothing is left behind. */
final class ImportLegacySettingsTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string MASTER_HEX = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    private const string MOLLIE_KEY = 'live_abcdefghijklmnopqrstuvwxyz1234';

    private const string AI_KEY = 'sk-ant-api03-voorbeeldsleutel-0123456789';

    private const string TOTP_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private const string SITE_KEY = '6LcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';

    /** An old shipping setting as the old shipping.js stored it (amounts in euros). */
    private const array OLD_SHIPPING = [
        'pickup' => ['enabled' => false, 'label' => 'Ophalen'],
        'defaultWeightGrams' => 2500,
        'dpd' => ['enabled' => true, 'zones' => [['country' => 'be', 'freeFrom' => 200, 'tiers' => [['upToGrams' => 5000, 'price' => 12.95]]]]],
        'pallet' => ['enabled' => true, 'leadDays' => null, 'zones' => [['country' => 'NL', 'name' => 'Nederland', 'freeFrom' => 0, 'tiers' => [], 'qtyTiers' => [['upToQty' => 50, 'price' => 75]]]]],
    ];

    private string $keyFile;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::statement('create schema oude_app_test');
        DB::statement('create table oude_app_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_app_test.settings (tenant_id uuid, key text, value text)');
        DB::statement('create table oude_app_test.roles (tenant_id uuid, role_key text, label text, description text, kind text, rights text, created_at timestamptz)');
        DB::statement('create table oude_app_test.users (id uuid, tenant_id uuid, username text, display_name text, email text, phone text, role text, kind text, disabled bigint, password_hash text, email_verified_at text, totp_secret text, totp_enabled_at text, preferences text, created_at timestamptz)');
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);

        $master = (string) hex2bin(self::MASTER_HEX);
        $this->old('aiDailyLimit', 75);
        $this->old('aiHourlyPerIp', 9999);
        $this->old('aiModel', 'claude-sonnet-5-5');
        $this->old('debugMode', true);
        $this->old('auditRetentionDays', 400);
        $this->old('anthropicApiKey', ['enc' => LegacyMailImport::seal(self::AI_KEY, $master, self::OLD_TENANT.':anthropicApiKey')]);
        $this->old('mollieApiKey', ['enc' => LegacyMailImport::seal(self::MOLLIE_KEY, $master, self::OLD_TENANT.':mollieApiKey')]);
        $this->old('captchaSecret', ['enc' => LegacyMailImport::seal('captcha-geheim-van-twintig-tekens', $master, self::OLD_TENANT.':captchaSecret')]);
        $this->old('dpdPassword', ['enc' => LegacyMailImport::seal('dpd-wachtwoord', $master, self::OLD_TENANT.':dpdPassword')]);
        $this->old('appPublicUrl', ['url' => 'https://hub.example.nl/']);
        $this->old('shopPayment', ['publicUrl' => 'https://shop.example.nl', 'guestCheckout' => false, 'holdHours' => 12, 'quoteRequestMin' => 750.4]);
        $this->old('storefront', true);
        $this->old('shopOrdering', true);
        $this->old('aiConnector', true);
        $this->old('modules', ['planning' => false, 'bestaat-niet' => false]);
        $this->old('quoteFollowUp', ['enabled' => true, 'days' => 7]);
        $this->old('theme', ['navy' => '#102040', 'green' => '#19924f', 'teal' => '#33aacc']);
        $this->old('documentLayout', ['headerStyle' => 'plain', 'font' => 'serif', 'footerText' => 'Tot ziens', 'logoMode' => 'custom', 'logo' => 'data:image/png;base64,AAAA', 'logoHeight' => 'groot']);
        $this->old('quoteProfile', ['companyName' => 'AquaTech Service', 'vatNumber' => 'NL001234567B01', 'iban' => 'NL00BANK0123456789', 'hourlyRate' => 55]);
        $this->old('invoicing', ['prefix' => 'AT', 'paymentDays' => 30, 'autoSend' => true, 'webOrders' => ['enabled' => false, 'finalize' => true], 'debtorStart' => 2000]);
        $this->old('dpd', ['enabled' => true, 'test' => false, 'delisId' => 'ab123', 'depot' => '0522', 'sender' => ['name' => 'AquaTech', 'postcode' => '8071 AB']]);
        $this->old('labelTemplates', ['templates' => [['key' => 'zebra', 'name' => 'Zebra', 'widthMm' => 57, 'heightMm' => 32, 'showPrice' => false]], 'defaultKey' => 'zebra']);
        $this->old('shopShipping', self::OLD_SHIPPING);
        $this->old('shopSeo', ['indexing' => false]);
        $this->old('captcha', ['enabled' => true, 'siteKey' => self::SITE_KEY, 'minScore' => 0.7, 'onUnreachable' => 'block']);
        $this->old('shopSource', ['url' => 'https://oud.example.nl']);
        $this->old('quoteTemplates', ['templates' => [
            ['id' => 'tpl-aanleg-gazon', 'name' => 'Aanleg gazon', 'intro' => 'Intro', 'terms' => '', 'lines' => [
                ['id' => 'x1', 'code' => 'SP-01', 'description' => 'Sproeier', 'qty' => 2.5, 'unit' => 'st', 'price' => 12.5, 'vat' => 21, 'section' => 'materiaal'],
                ['id' => 'x2', 'description' => 'Aanleg', 'qty' => 3, 'unit' => 'uur', 'price' => 55, 'vat' => 9, 'section' => 'arbeid', 'optional' => true],
            ]],
            ['id' => 'leeg-sjabloon', 'name' => 'Leeg', 'intro' => '', 'terms' => '', 'lines' => []],
        ]]);
        $this->old('mailLayout', ['logoMode' => 'none', 'logoPosition' => 'center', 'headerStyle' => 'plain', 'headerColor' => '#fffeee', 'buttonColor' => '#137a41', 'footerText' => 'Tot snel', 'templates' => ['order_betaald' => ['subject' => 'x']]]);
        $this->old('planCorpus', true);
        $this->old('dashboardKpis', ['items' => [['key' => 'werkorders_open', 'enabled' => true], ['key' => 'oude-kpi', 'enabled' => true], ['key' => 'openstaand', 'enabled' => false]], 'period' => 'jaar']);

        DB::table('oude_app_test.roles')->insert([
            ['tenant_id' => self::OLD_TENANT, 'role_key' => 'installateur', 'label' => 'Monteur', 'description' => '', 'kind' => 'medewerker', 'rights' => '["werkorders","beheer"]', 'created_at' => '2026-01-02T00:00:00Z'],
            ['tenant_id' => self::OLD_TENANT, 'role_key' => 'beheerder', 'label' => 'Baas', 'description' => '', 'kind' => 'medewerker', 'rights' => '[]', 'created_at' => '2026-01-02T00:00:00Z'],
            ['tenant_id' => self::OLD_TENANT, 'role_key' => 'magazijn', 'label' => 'Magazijn', 'description' => 'Picken', 'kind' => 'medewerker', 'rights' => '["orderpick","onbekend"]', 'created_at' => '2026-01-03T00:00:00Z'],
        ]);
        $user = static fn (string $id, string $email, string $role, int $disabled = 0, string $kind = 'account'): array => [
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'username' => explode('@', $email)[0], 'display_name' => ucfirst(explode('@', $email)[0]),
            'email' => $email, 'phone' => '0612345678', 'role' => $role, 'kind' => $kind, 'disabled' => $disabled, 'password_hash' => null, 'email_verified_at' => null, 'totp_secret' => null, 'totp_enabled_at' => null, 'preferences' => null, 'created_at' => '2026-01-05T00:00:00Z',
        ];
        DB::table('oude_app_test.users')->insert([
            $user('0193a1c2-7d4e-7f00-8a00-0000000000a1', 'piet@example.nl', 'installateur'),
            $user('0193a1c2-7d4e-7f00-8a00-0000000000a2', 'Kees@Example.nl', 'magazijn', 1),
            $user('0193a1c2-7d4e-7f00-8a00-0000000000a3', 'klant@example.nl', 'klant'),
            $user('0193a1c2-7d4e-7f00-8a00-0000000000a4', 'bestaat@example.nl', 'beheerder'),
            $user('0193a1c2-7d4e-7f00-8a00-0000000000a5', '', 'installateur'),
            $user('0193a1c2-7d4e-7f00-8a00-0000000000a6', 'gast@example.nl', 'installateur', 0, 'gast'),
        ]);
        // Piet has confirmed 2FA; Kees only started setting it up (no enabled_at), which does not count.
        $seal = static fn (string $id): string => LegacyMailImport::seal(self::TOTP_SECRET, $master, self::OLD_TENANT.':totp:'.$id);
        DB::table('oude_app_test.users')->where('id', '0193a1c2-7d4e-7f00-8a00-0000000000a1')
            ->update(['totp_secret' => $seal('0193a1c2-7d4e-7f00-8a00-0000000000a1'), 'totp_enabled_at' => '2026-02-01T00:00:00Z']);
        DB::table('oude_app_test.users')->where('id', '0193a1c2-7d4e-7f00-8a00-0000000000a2')
            ->update(['totp_secret' => $seal('0193a1c2-7d4e-7f00-8a00-0000000000a2')]);
        DB::table('oude_app_test.users')->where('id', '0193a1c2-7d4e-7f00-8a00-0000000000a1')
            ->update(['preferences' => json_encode(['startPage' => 'werkorders', 'mailCopy' => true, 'newsSeenAt' => '2026-03-01T00:00:00Z', 'evil' => '<x>'])]);
        DB::table('oude_app_test.users')->where('id', '0193a1c2-7d4e-7f00-8a00-0000000000a4')
            ->update(['preferences' => json_encode(['startPage' => '../../etc', 'seenRelease' => '1.58.5'])]);
        // Old passwords (ADR 0085): Piet and the shop customer sign in as before; Kees has no usable hash.
        DB::table('oude_app_test.users')->whereIn('id', ['0193a1c2-7d4e-7f00-8a00-0000000000a1', '0193a1c2-7d4e-7f00-8a00-0000000000a3'])
            ->update(['password_hash' => LegacyPasswordTest::HASH, 'email_verified_at' => '2026-01-06T00:00:00Z']);
        DB::table('oude_app_test.users')->where('id', '0193a1c2-7d4e-7f00-8a00-0000000000a2')->update(['password_hash' => 'bcrypt-iets-anders']);

        $this->keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($this->keyFile, self::MASTER_HEX."\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
        parent::tearDown();
    }

    public function test_takes_every_known_setting_over_and_keeps_the_rest_in_the_archive(): void
    {
        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();
        $settings = new Settings;

        $this->assertSame(75, $settings->int('aiDailyLimit'));
        $this->assertFalse($settings->isStored('aiHourlyPerIp'), 'out of range is left out');
        $this->assertSame('claude-sonnet-5-5', $settings->string('aiModel'));
        $this->assertTrue($settings->bool('debugMode'));
        $this->assertSame(400, $settings->int('auditRetentionDays'));
        $this->assertSame(self::AI_KEY, $settings->string('anthropicApiKey'));
        $this->assertSame(self::MOLLIE_KEY, $settings->string('mollieApiKey'));
        $this->assertSame('https://hub.example.nl/', $settings->string('appPublicUrl'));
        $this->assertSame('https://shop.example.nl/', $settings->string('shopPublicUrl'));
        $this->assertSame(750, $settings->int('shopQuoteRequestMinEuro'));

        $modules = new Modules($settings);
        // The shop must not go dark at the switch: webshop and ordering follow the old storefront and shopOrdering.
        $this->assertTrue($modules->isOn('webshop'));
        $this->assertTrue($modules->isOn('webshop-bestellen'));
        $this->assertFalse($modules->isOn('webshop-gast'));
        $this->assertTrue($modules->isOn('ai-koppeling'));
        $this->assertTrue($modules->isOn('offerte-opvolging'));
        $this->assertFalse($modules->isOn('planning'));

        $this->assertSame(['navy' => '#102040', 'green' => '#137a41', 'teal' => '#33aacc'], (new Theme($settings))->colors(), 'old green is too light here and stays the default');
        $layout = (new DocumentLayout($settings))->get();
        $this->assertSame(['plain', 'serif', 'Tot ziens', 'default', '', 40], [$layout['headerStyle'], $layout['font'], $layout['footerText'], $layout['logoMode'], $layout['logo'], $layout['logoHeight']]);

        $this->assertSame('AquaTech Service', $settings->array('quoteProfile')['companyName']);
        $this->assertSame('NL00BANK0123456789', (new InvoiceSettings($settings))->profile()['iban']);
        $invoicing = (new InvoiceSettings($settings))->get();
        $this->assertSame(['AT', 30, true, false, true], [$invoicing['prefix'], $invoicing['payment_days'], $invoicing['auto_send'], $invoicing['web_orders'], $invoicing['web_orders_finalize']]);

        $templates = (new QuoteTemplates($settings))->all();
        $this->assertCount(1, $templates, 'a template without content falls away');
        $this->assertSame(['tpl-aanleg-gazon', 'Aanleg gazon'], [$templates[0]['id'], $templates[0]['name']]);
        $this->assertSame([250, 1250, 21, 'materiaal', false], [$templates[0]['lines'][0]['quantity_hundredths'], $templates[0]['lines'][0]['unit_price_cents'], $templates[0]['lines'][0]['vat_rate'], $templates[0]['lines'][0]['section'], $templates[0]['lines'][0]['optional']]);
        $this->assertSame([300, 5500, 9, true], [$templates[0]['lines'][1]['quantity_hundredths'], $templates[0]['lines'][1]['unit_price_cents'], $templates[0]['lines'][1]['vat_rate'], $templates[0]['lines'][1]['optional']]);
        $mail = (new MailLayout($settings))->get();
        $this->assertSame(['none', 'center', 'plain', '', '#137a41', 'Tot snel'], [$mail['logoMode'], $mail['logoPosition'], $mail['headerStyle'], $mail['headerColor'], $mail['buttonColor'], $mail['footerText']], 'a header colour that is too light is dropped');
        $this->assertTrue($settings->bool('planCorpus'));
        $kpis = (new KpiSettings($settings))->get();
        $this->assertSame(['werkorders_open', 'openstaand'], array_slice(array_map(static fn (array $item): string => $item['key'], $kpis['items']), 0, 2), 'a KPI that does not exist here falls away');
        $this->assertSame([true, false, 'jaar'], [$kpis['items'][0]['enabled'], $kpis['items'][1]['enabled'], $kpis['period']]);

        $dpd = new DpdSettings($settings);
        $this->assertSame(['enabled' => true, 'test' => false, 'delis_id' => 'ab123', 'depot' => '0522'], array_intersect_key($dpd->config(), array_flip(['enabled', 'test', 'delis_id', 'depot'])));
        $this->assertSame('8071AB', $dpd->config()['sender']['postcode']);
        $this->assertSame('dpd-wachtwoord', $dpd->password());

        $labels = $settings->array('labelTemplates');
        $this->assertSame('zebra', $labels['default_key'] ?? null);
        $this->assertEquals([false], array_column(is_array($labels['templates'] ?? null) ? $labels['templates'] : [], 'show_price'));
        $captcha = new CaptchaSettings($settings);
        $this->assertSame(['enabled' => true, 'provider' => 'recaptcha', 'site_key' => self::SITE_KEY, 'min_score' => 0.7, 'on_unreachable' => 'block'], $captcha->config());
        $this->assertSame('captcha-geheim-van-twintig-tekens', $captcha->secret());
        $this->assertTrue($captcha->active());

        $shipping = (new ShippingSettings($settings))->config();
        $this->assertSame(['country' => 'BE', 'name' => 'België', 'free_from_cents' => 20000, 'tiers' => [['up_to_grams' => 5000, 'price_cents' => 1295]], 'qty_tiers' => []], $shipping['carriers']['dpd']['zones'][0]);
        $this->assertTrue($shipping['carriers']['pallet']['enabled']);
        $this->assertSame([['up_to_qty' => 50, 'price_cents' => 7500]], $shipping['carriers']['pallet']['zones'][0]['qty_tiers']);
        $this->assertNull($shipping['carriers']['pallet']['lead_days']);
        $this->assertSame(['enabled' => false, 'label' => 'Ophalen', 'note' => '', 'lead_days' => ['min' => 0, 'max' => 0], 'day_type' => 'calendar'], $shipping['pickup']);
        $this->assertSame(2500, $shipping['default_weight_grams']);
        $this->assertFalse((new SeoSettings($settings))->indexing());

        $parked = new ParkedSettings($settings);
        $this->assertEquals(self::OLD_SHIPPING, $parked->value('shopShipping'));
        $invoicingArchive = $parked->value('invoicing');
        $this->assertIsArray($invoicingArchive);
        $this->assertSame(2000, $invoicingArchive['debtorStart'] ?? null);
        $this->assertSame('captcha-geheim-van-twintig-tekens', $parked->secret('captchaSecret'));
        $this->assertTrue($parked->has('shopSource'));
        $this->assertFalse($parked->has('backupDrive'));
        $archive = DB::table('settings')->where('key', 'legacySettings')->value('value');
        $this->assertIsString($archive);
        $this->assertStringNotContainsString('captcha-geheim', $archive);
        $mollie = DB::table('settings')->where('key', 'mollieApiKey')->value('value');
        $this->assertIsString($mollie);
        $this->assertStringNotContainsString(self::MOLLIE_KEY, $mollie);
    }

    public function test_a_setting_changed_here_is_never_overwritten(): void
    {
        $settings = new Settings;
        $settings->set('aiDailyLimit', 5);
        $settings->set('modules', ['planning' => true]);

        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful()->expectsOutputToContain('al ingesteld');

        $settings = new Settings;
        $this->assertSame(5, $settings->int('aiDailyLimit'));
        $this->assertTrue((new Modules($settings))->isOn('planning'));
    }

    public function test_roles_and_staff_come_along_without_password_or_mail(): void
    {
        User::factory()->create(['email' => 'bestaat@example.nl', 'name' => 'Hier al']);

        $this->import([])->assertSuccessful();

        $installer = Role::query()->where('key', 'installateur')->firstOrFail();
        $this->assertSame('Monteur', $installer->name);
        $this->assertSame(['werkorders'], $installer->rights, 'beheer is never given to another role');
        $this->assertSame('Beheerder', Role::query()->where('key', 'beheerder')->value('name'));
        $warehouse = Role::query()->where('key', 'magazijn')->firstOrFail();
        $this->assertSame(['orderpick'], $warehouse->rights);
        $this->assertFalse($warehouse->is_default);

        $piet = User::query()->where('email', 'piet@example.nl')->firstOrFail();
        $this->assertSame('0193a1c2-7d4e-7f00-8a00-0000000000a1', $piet->id);
        $this->assertFalse($piet->must_change_password, 'signs in with the old password, no invitation');
        $this->assertSame('piet', $piet->username);
        $this->assertNull($piet->disabled_at);
        $this->assertSame($installer->id, $piet->role_id);
        $kees = User::query()->where('email', 'kees@example.nl')->firstOrFail();
        $this->assertNotNull($kees->disabled_at);
        $this->assertTrue($kees->must_change_password, 'no usable old hash: invited');
        $this->assertSame($warehouse->id, $kees->role_id);
        $customer = User::query()->where('email', 'klant@example.nl')->firstOrFail();
        $this->assertSame(Role::query()->where('key', 'klant')->value('id'), $customer->role_id, 'a shop account with a login comes along');
        $this->assertFalse($customer->must_change_password);
        $this->assertNotNull($customer->email_verified_at);
        $this->assertFalse(User::query()->where('email', 'gast@example.nl')->exists());
        $this->assertSame('Hier al', User::query()->where('email', 'bestaat@example.nl')->value('name'));

        $this->assertEquals(['startPage' => 'werkorders', 'mailCopy' => true], $piet->preferences);
        $this->assertSame(['seenRelease' => '1.58.5'], User::query()->where('email', 'bestaat@example.nl')->firstOrFail()->preferences, 'an account that was already here gets its preferences too; a bad start page is dropped');

        // A second run changes nothing.
        $this->import([])->assertSuccessful();
        $this->assertSame(4, User::query()->count());
        $this->assertSame(1, Role::query()->where('key', 'magazijn')->count());
    }

    public function test_confirmed_two_factor_comes_along_with_new_recovery_codes(): void
    {
        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();

        $piet = User::query()->where('email', 'piet@example.nl')->firstOrFail();
        $this->assertNotNull($piet->two_factor_confirmed_at);
        $this->assertSame(self::TOTP_SECRET, Fortify::currentEncrypter()->decrypt((string) $piet->two_factor_secret));
        $this->assertCount(8, $piet->recoveryCodes());
        $kees = User::query()->where('email', 'kees@example.nl')->firstOrFail();
        $this->assertNull($kees->two_factor_secret, 'a setup that was never confirmed does not count');
    }

    public function test_two_factor_never_goes_to_another_account_with_the_same_address(): void
    {
        // Someone registered with the address of the old employee before the import ran with the key.
        $other = User::factory()->create(['email' => 'piet@example.nl']);

        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();

        $this->assertNull($other->fresh()?->two_factor_secret);
    }

    public function test_a_new_password_or_2fa_reset_here_survives_another_import_run(): void
    {
        $this->import([])->assertSuccessful();
        $piet = User::query()->where('email', 'piet@example.nl')->firstOrFail();
        $this->travel(1)->minutes();
        $piet->forceFill(['password' => 'Nieuw-Wachtwoord-2026!', 'must_change_password' => true])->save();

        // The run with the key would otherwise put the old password and the old 2FA secret back.
        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();

        $piet = User::query()->where('email', 'piet@example.nl')->firstOrFail();
        $this->assertTrue(Hash::check('Nieuw-Wachtwoord-2026!', $piet->password));
        $this->assertFalse(Hash::check(LegacyPasswordTest::PASSWORD, $piet->password));
        $this->assertTrue($piet->must_change_password);
        $this->assertNull($piet->two_factor_secret);
    }

    public function test_signing_in_before_the_run_with_the_key_still_brings_2fa_along(): void
    {
        $this->import([])->assertSuccessful();
        $this->travel(1)->minutes();
        $this->postJson('/api/auth/login', ['email' => 'piet', 'password' => LegacyPasswordTest::PASSWORD])->assertOk();
        $this->assertFalse(LegacyPassword::isLegacy(User::query()->where('email', 'piet@example.nl')->firstOrFail()->password));

        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();

        $this->assertNotNull(User::query()->where('email', 'piet@example.nl')->value('two_factor_secret'), 'the rehash at sign-in is no change by a person');
    }

    public function test_an_administrator_with_2fa_signs_in_as_if_nothing_changed(): void
    {
        DB::table('oude_app_test.users')->insert([
            'id' => '0193a1c2-7d4e-7f00-8a00-0000000000b1', 'tenant_id' => self::OLD_TENANT, 'username' => 'Daniel', 'display_name' => 'Eigenaar',
            'email' => 'eigenaar@example.nl', 'phone' => null, 'role' => 'beheerder', 'kind' => 'account', 'disabled' => 0,
            'password_hash' => LegacyPasswordTest::HASH, 'email_verified_at' => null, 'preferences' => null, 'created_at' => '2026-01-01T00:00:00Z',
            'totp_secret' => LegacyMailImport::seal(self::TOTP_SECRET, (string) hex2bin(self::MASTER_HEX), self::OLD_TENANT.':totp:0193a1c2-7d4e-7f00-8a00-0000000000b1'),
            'totp_enabled_at' => '2026-02-01T00:00:00Z',
        ]);
        config(['database.legacy_master_key_file' => $this->keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();

        // Same user name, same password, same authenticator app; no password change, no extra step.
        $this->postJson('/api/auth/login', ['email' => 'daniel', 'password' => LegacyPasswordTest::PASSWORD])->assertOk()->assertJson(['two_factor' => true]);
        $this->postJson('/api/auth/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp(self::TOTP_SECRET)])->assertNoContent();
        $owner = User::query()->where('email', 'eigenaar@example.nl')->firstOrFail();
        $this->assertAuthenticatedAs($owner);
        $this->getJson('/api/me')->assertOk();
        $this->getJson('/api/team/users')->assertOk();
        $this->assertFalse($owner->must_change_password);
        $this->assertFalse(LegacyPassword::isLegacy(User::query()->findOrFail($owner->id)->password), 'hashed again at this sign-in');
    }

    public function test_dry_run_stores_nothing(): void
    {
        $this->import(['--dry-run' => true, '--sleutelbestand' => $this->keyFile])->assertSuccessful()->expectsOutputToContain('Proefrun');

        $this->assertSame(0, DB::table('settings')->count());
        $this->assertSame(0, User::query()->count());
        $this->assertFalse(Role::query()->where('key', 'magazijn')->exists());
    }

    public function test_the_import_saving_preferences_in_a_later_second_still_lets_the_next_run_take_the_2fa_secret(): void
    {
        // Every clock read is one second later, so the preferences save always falls in another second than the insert.
        $tick = 0;
        Carbon::setTestNow(static function () use (&$tick): Carbon {
            $tick++;

            return Carbon::parse('2026-12-13T12:00:00Z')->addSeconds($tick);
        });
        config(['database.legacy_master_key_file' => '']);
        $this->import(['--auto' => true])->assertSuccessful();

        config(['database.legacy_master_key_file' => $this->keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();
        Carbon::setTestNow();

        $this->assertSame(1, (new Settings)->array('settingsImport')['two_factor_taken'] ?? null);
        $this->assertNotNull(User::query()->where('email', 'piet@example.nl')->value('two_factor_confirmed_at'));
    }

    public function test_auto_without_master_key_takes_the_rest_and_tries_the_secrets_again(): void
    {
        config(['database.legacy_master_key_file' => '']);

        $this->import(['--auto' => true])->assertSuccessful();

        $settings = new Settings;
        $this->assertSame(75, $settings->int('aiDailyLimit'));
        $this->assertFalse($settings->isStored('mollieApiKey'));
        $this->assertFalse($settings->isStored('settingsImport'), 'not remembered: the next start tries again with the key');
        $this->assertNull(User::query()->where('email', 'piet@example.nl')->value('two_factor_secret'));
        $this->assertFalse($settings->isStored(DpdSettings::KEY), 'DPD waits for the key, so its password is not lost');
        $this->assertFalse($settings->isStored(CaptchaSettings::KEY));

        config(['database.legacy_master_key_file' => $this->keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();

        $settings = new Settings;
        $this->assertSame(self::MOLLIE_KEY, $settings->string('mollieApiKey'));
        $this->assertSame('captcha-geheim-van-twintig-tekens', (new ParkedSettings($settings))->secret('captchaSecret'));
        $this->assertTrue($settings->isStored('settingsImport'));
        $this->assertSame(3, $settings->array('settingsImport')['staff_existing'] ?? null);
        $this->assertSame(1, $settings->array('settingsImport')['customers_existing'] ?? null);
        $this->assertSame(1, $settings->array('settingsImport')['two_factor_taken'] ?? null);
        $this->assertSame('dpd-wachtwoord', (new DpdSettings($settings))->password());
        $this->assertSame('captcha-geheim-van-twintig-tekens', (new CaptchaSettings($settings))->secret(), 'the captcha waits for the key too');
        $this->assertNotNull(User::query()->where('email', 'piet@example.nl')->value('two_factor_confirmed_at'));
    }

    public function test_category_discounts_follow_the_category_with_the_same_name_once(): void
    {
        $sprinklers = new Category;
        $sprinklers->forceFill(['name' => 'Pop-up sproeiers', 'level' => 1])->save();
        foreach (['Leidingen', 'Tuin'] as $name) {
            $parent = new Category;
            $parent->forceFill(['name' => $name, 'level' => 1])->save();
            (new Category)->forceFill(['name' => 'Buizen', 'level' => 2, 'parent_id' => $parent->id])->save();
        }
        $this->old('categoryDiscounts', ['rules' => [
            ['categorySlug' => 'pop-up-sproeiers', 'discountPct' => 12.5],
            ['categorySlug' => 'buizen', 'discountPct' => 5],
            ['categorySlug' => 'bestaat-niet', 'discountPct' => 5],
        ]]);

        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();
        $this->assertSame([$sprinklers->id => 1250], CategoryDiscount::byCategory());

        // A discount changed here is never overwritten by a later run.
        CategoryDiscount::query()->update(['discount_bp' => 700]);
        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();
        $this->assertSame([$sprinklers->id => 700], CategoryDiscount::byCategory());
    }

    public function test_delivery_rules_follow_the_category_with_the_same_name(): void
    {
        $sprinklers = new Category;
        $sprinklers->forceFill(['name' => 'Pop-up sproeiers', 'level' => 1])->save();
        foreach (['Leidingen', 'Tuin'] as $name) {
            $parent = new Category;
            $parent->forceFill(['name' => $name, 'level' => 1])->save();
            (new Category)->forceFill(['name' => 'Buizen', 'level' => 2, 'parent_id' => $parent->id])->save();
        }
        $this->old('deliveryRules', ['categories' => [
            ['categorySlug' => 'pop-up-sproeiers', 'rules' => [['method' => 'dpd', 'minQty' => 1, 'maxQty' => 20], ['method' => 'pallet', 'minQty' => 21]]],
            ['categorySlug' => 'buizen', 'rules' => [['method' => 'pallet', 'minQty' => 1]]],
            ['categorySlug' => 'bestaat-niet', 'rules' => [['method' => 'eigen', 'minQty' => 1]]],
        ]]);

        $this->import(['--sleutelbestand' => $this->keyFile])->assertSuccessful();

        // Only the one unique match comes along; a double name or an unknown slug is left out.
        $stored = (new Settings)->array('deliveryRules');
        $this->assertEquals([['category_id' => $sprinklers->id, 'rules' => [
            ['method' => 'dpd', 'min_qty' => 1, 'max_qty' => 20],
            ['method' => 'pallet', 'min_qty' => 21, 'max_qty' => null],
        ]]], $stored['categories'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('instellingen:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }

    private function old(string $key, mixed $value): void
    {
        DB::table('oude_app_test.settings')->insert(['tenant_id' => self::OLD_TENANT, 'key' => $key, 'value' => json_encode($value)]);
    }

    public function test_the_drive_backup_comes_along_and_asks_to_connect_again_for_the_new_address(): void
    {
        $this->oldDriveBackup();
        config(['database.legacy_master_key_file' => '']);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertFalse((new Settings)->isStored(DriveSettings::CONFIG), 'without the key the Drive set waits, so the token is not lost');

        config(['database.legacy_master_key_file' => $this->keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();

        $drive = new DriveSettings(new Settings);
        $this->assertSame(['enabled' => true, 'client_id' => '123-abc.apps.googleusercontent.com', 'redirect_uri' => '', 'folder_name' => 'Back-ups AquaTech', 'keep_days' => 30], $drive->config());
        $this->assertSame('GOCSPX-oud-geheim', $drive->clientSecret());
        $this->assertSame('oud-refresh-token', $drive->refreshToken());
        $state = $drive->state();
        $this->assertSame(['map-oud', 'kantoor@example.nl', true], [$state['folder_id'], $state['account'], $state['redirect_changed']]);
        $check = $drive->check();
        $this->assertSame([true, 3, '05:00', []], [$check['enabled'], $check['day'], $check['time'], $check['runs']]);
    }

    public function test_the_monitoring_and_the_retention_of_error_lines_come_along(): void
    {
        $this->old('logErrorRetentionDays', 60);
        $this->old('monitoring', [
            'enabled' => true, 'recipients' => ['beheer@example.nl', 'geen-adres'], 'notifyRecovery' => false, 'reminderHours' => 12,
            'webhookUrl' => 'https://intern.example.nl/hook?token=abc', 'heartbeatUrl' => 'https://hc-ping.com/1234-abcd',
            'muted' => ['mollie'], 'thresholds' => ['backupMaxHours' => 30, 'diskMinFreePct' => 15, 'dbSlowMs' => 1],
        ]);
        $this->import(['--auto' => true])->assertSuccessful();

        $settings = new Settings;
        $this->assertSame(60, $settings->int('logErrorRetentionDays'));
        $config = (new MonitoringSettings($settings))->config();
        $this->assertSame(['beheer@example.nl'], $config['recipients']);
        $this->assertSame('', $config['webhook_url'], 'a host outside the way-out list stays empty');
        $this->assertSame('https://hc-ping.com/1234-abcd', $config['heartbeat_url']);
        $this->assertSame([false, 12, ['mollie']], [$config['notify_recovery'], $config['reminder_hours'], $config['muted']]);
        $this->assertSame([30, 15, 50], [$config['thresholds']['backup_max_hours'], $config['thresholds']['disk_min_free_pct'], $config['thresholds']['db_slow_ms']]);

        // A change here survives another run.
        (new MonitoringSettings($settings))->save(['recipients' => ['nieuw@example.nl']]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(['nieuw@example.nl'], (new MonitoringSettings(new Settings))->config()['recipients']);
    }

    private function oldDriveBackup(): void
    {
        $master = (string) hex2bin(self::MASTER_HEX);
        $this->old('backupKeepDays', 30);
        $this->old('backupDrive', ['enabled' => true, 'clientId' => '123-abc.apps.googleusercontent.com', 'redirectUri' => 'https://hub.example.nl/app/api/admin/backups/drive/callback', 'folderName' => 'Back-ups AquaTech', 'keepCount' => 7]);
        $this->old('backupDriveClientSecret', ['enc' => LegacyMailImport::seal('GOCSPX-oud-geheim', $master, self::OLD_TENANT.':backupDriveClientSecret')]);
        $this->old('backupDriveRefreshToken', ['enc' => LegacyMailImport::seal('oud-refresh-token', $master, self::OLD_TENANT.':backupDriveRefreshToken')]);
        $this->old('backupDriveState', ['folderId' => 'map-oud', 'folderName' => 'Back-ups AquaTech', 'account' => 'kantoor@example.nl', 'events' => [['ok' => true]]]);
        $this->old('driveRestoreTest', ['enabled' => true, 'day' => 3, 'time' => '05:00', 'runs' => [['state' => 'geslaagd']]]);
    }
}
