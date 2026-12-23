<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\DocumentLayout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DocumentLayoutTest extends TestCase
{
    use RefreshDatabase;

    /** A real 1x1 PNG. */
    private const string PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private const array LAYOUT = [
        'logoMode' => 'custom',
        'logo' => self::PNG,
        'logoPosition' => 'right',
        'logoHeight' => 56,
        'headerStyle' => 'plain',
        'headerColor' => '#0a2240',
        'accentColor' => '#2CB0C0',
        'font' => 'serif',
        'showCompanyInHeader' => false,
        'footerCompanyInfo' => true,
        'footerText' => " KvK 12345678\r\n",
        'pageNumbers' => false,
        'companyName' => 'Voorbeeld Handel',
        'companyWebsite' => 'voorbeeld.example',
        'companyEmail' => 'info@example.com',
        'companyPhone' => '',
        'companyAddress' => "Dorpsstraat 1\n1234 AB Voorbeeld",
        'companyIban' => '',
    ];

    public function test_guest_gets_401_and_user_without_beheer_403(): void
    {
        $this->getJson('/api/admin/document-layout')->assertUnauthorized();
        $this->putJson('/api/admin/document-layout', self::LAYOUT)->assertUnauthorized();
        $this->postJson('/api/admin/document-layout/preview', self::LAYOUT)->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/document-layout')->assertForbidden();
        $this->putJson('/api/admin/document-layout', self::LAYOUT)->assertForbidden();
        $this->postJson('/api/admin/document-layout/preview', self::LAYOUT)->assertForbidden();
        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_the_preview_is_a_pdf_in_the_unsaved_layout_and_stores_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([self::LAYOUT, [...self::LAYOUT, 'headerStyle' => 'band', 'logoMode' => 'default', 'logo' => '', 'font' => 'sans']] as $layout) {
            $response = $this->postJson('/api/admin/document-layout/preview', $layout);
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        }

        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_the_preview_refuses_a_layout_that_a_save_would_refuse(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson('/api/admin/document-layout/preview', [...self::LAYOUT, 'headerStyle' => 'band', 'headerColor' => '#ffff00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('headerColor');
    }

    public function test_defaults(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/document-layout')
            ->assertOk()
            ->assertJsonPath('data', [...DocumentLayout::DEFAULTS, 'companyName' => 'Aquatech Nederland'])
            ->assertJsonPath('defaults', [...DocumentLayout::DEFAULTS, 'companyName' => 'Aquatech Nederland']);
    }

    public function test_installatie_starts_as_a_copy_of_handel_and_then_goes_its_own_way(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/document-layout', self::LAYOUT)->assertOk();

        // The look is copied, the company block never: each kind has its own name.
        $this->getJson('/api/admin/document-layout?kind=installatie')->assertOk()
            ->assertJsonPath('data.logo', self::PNG)->assertJsonPath('data.headerStyle', 'plain')
            ->assertJsonPath('data.companyName', 'AquaTechService')->assertJsonPath('data.companyWebsite', '');

        $this->putJson('/api/admin/document-layout?kind=installatie', [...self::LAYOUT, 'logoMode' => 'none', 'companyName' => ''])->assertOk()
            ->assertJsonPath('data.logoMode', 'none')->assertJsonPath('data.companyName', '');
        $this->getJson('/api/admin/document-layout?kind=handel')->assertJsonPath('data.logo', self::PNG)->assertJsonPath('data.companyName', 'Voorbeeld Handel');
        $this->putJson('/api/admin/document-layout?kind=installatie', [...self::LAYOUT, 'companyEmail' => 'geen adres'])->assertUnprocessable()->assertJsonValidationErrors('companyEmail');
    }

    public function test_update_rejects_wrong_input_with_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/admin/document-layout', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['logoMode', 'logoPosition', 'logoHeight', 'headerStyle', 'font', 'pageNumbers']);
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'logo' => null])->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'logo' => 'data:image/jpeg;base64,/9j/4AAQSkZJRg=='])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'logo' => 'data:image/png;base64,'.base64_encode('geen png, wel een lange tekst van meer dan 33 tekens')])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'logo' => $this->pngHeader(3000, 10)])->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'headerColor' => '#dddddd'])->assertUnprocessable()->assertJsonValidationErrors('headerColor');
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'accentColor' => 'groen'])->assertUnprocessable()->assertJsonValidationErrors('accentColor');
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'logoHeight' => 81])->assertUnprocessable()->assertJsonValidationErrors('logoHeight');
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'font' => 'comic'])->assertUnprocessable()->assertJsonValidationErrors('font');
        $this->putJson('/api/admin/document-layout', [...self::LAYOUT, 'footerText' => str_repeat('a', 201)])->assertUnprocessable()->assertJsonValidationErrors('footerText');

        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_update_stores_the_layout_and_writes_the_audit_log_without_the_logo(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->putJson('/api/admin/document-layout', self::LAYOUT)
            ->assertOk()
            ->assertJsonPath('data', [...self::LAYOUT, 'accentColor' => '#2cb0c0', 'footerText' => 'KvK 12345678']);
        $this->getJson('/api/admin/document-layout')->assertJsonPath('data.logo', self::PNG);

        $entry = AuditEntry::query()->where('event', 'document_layout.updated')->where('user_id', $admin->id)->sole();
        $this->assertSame(['font' => 'serif', 'kind' => 'handel', 'logo_mode' => 'custom', 'header_style' => 'plain'], $entry->context);
    }

    public function test_the_iban_of_a_kind_needs_the_right_for_payment_details(): void
    {
        $finance = User::factory()->withRights('instellingen.bewerken', 'facturen.volledig')->withTwoFactor()->create();
        $settings = User::factory()->withRights('instellingen.bewerken')->withTwoFactor()->create();
        $own = [...self::LAYOUT, 'companyIban' => 'NL91 ABNA 0417 1643 00'];

        foreach (DocumentLayout::KINDS as $kind) {
            $url = '/api/admin/document-layout?kind='.$kind;
            $this->actingAs($settings)->putJson($url, $own)->assertUnprocessable()->assertJsonValidationErrors(['companyIban' => 'Voor een andere IBAN is het recht']);
            $this->actingAs($finance)->putJson($url, $own)->assertOk()->assertJsonPath('data.companyIban', $own['companyIban']);

            // The rest of the layout stays free to change; another or an empty IBAN does not.
            $this->actingAs($settings)->putJson($url, [...$own, 'font' => 'sans'])->assertOk()->assertJsonPath('data.font', 'sans');
            $this->actingAs($settings)->putJson($url, [...$own, 'companyIban' => ''])->assertUnprocessable()->assertJsonValidationErrors('companyIban');
            $this->actingAs($settings)->putJson($url, [...$own, 'companyIban' => 'NL20 INGB 0001 2345 67'])->assertUnprocessable()->assertJsonValidationErrors('companyIban');
            $this->getJson($url)->assertJsonPath('data.companyIban', $own['companyIban']);
        }

        $changes = AuditEntry::query()->where('event', 'document_layout.updated')->get()->filter(fn (AuditEntry $entry): bool => isset($entry->context['iban_changed']));
        $this->assertSame([$finance->id, $finance->id], $changes->pluck('user_id')->all());
        $this->assertSame(['4300', '4300'], $changes->pluck('context.iban_end')->all());
    }

    public function test_a_logo_only_counts_with_the_choice_own_logo(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->putJson('/api/admin/document-layout', [...self::LAYOUT, 'logoMode' => 'none'])
            ->assertOk()
            ->assertJsonPath('data.logoMode', 'none')
            ->assertJsonPath('data.logo', '');
    }

    /** A data address with only a PNG header of the given size. */
    private function pngHeader(int $width, int $height): string
    {
        $header = pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0);
        $chunk = pack('N', strlen($header)).'IHDR'.$header.pack('N', crc32('IHDR'.$header));

        return 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\n".$chunk.str_repeat("\0", 12));
    }
}
