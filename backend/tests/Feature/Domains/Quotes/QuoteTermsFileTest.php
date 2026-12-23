<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteMail;
use App\Domains\Quotes\Terms\QuoteTermsFile;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ConfiguresMail;
use Tests\Support\FakesPdok;
use Tests\Support\PdfText;
use Tests\TestCase;

/** The general terms (PDF) per kind of quote (ADR 0175, Melding: TAK-0400). */
final class QuoteTermsFileTest extends TestCase
{
    use ConfiguresMail;
    use FakesPdok;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $this->configureMail();
        (new Settings)->set('appPublicUrl', 'https://app.example.test/');
    }

    public function test_reading_needs_quotes_and_replacing_needs_settings(): void
    {
        $this->getJson('/api/quotes/terms-files')->assertUnauthorized();
        $this->postJson('/api/quotes/terms-files/handel')->assertUnauthorized();
        $this->getJson('/api/quotes/terms-files/'.Str::uuid())->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('artikelen.inzien')->create());
        $this->getJson('/api/quotes/terms-files')->assertForbidden();
        $this->getJson('/api/quotes/terms-files/'.Str::uuid())->assertForbidden();
        $this->actingAs(User::factory()->withRights('offertes.inzien', 'offertes.bewerken')->create());
        $this->getJson('/api/quotes/terms-files')->assertOk()->assertJsonPath('data.handel', null)->assertJsonPath('data.installatie', null);
        $this->upload('handel')->assertForbidden();
    }

    public function test_only_a_plain_pdf_of_at_most_2_mb_for_a_known_kind_is_kept(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/quotes/terms-files/handel')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('handel', 'geen pdf')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('handel', "%PDF-1.4\n/JavaScript (x)\n%%EOF")->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('handel', self::pdf(str_repeat('x', 2_100_000)))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('winkel')->assertNotFound();
        $this->assertSame(0, QuoteTermsFile::query()->count());
    }

    public function test_a_new_version_replaces_the_file_and_the_old_one_still_opens(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $old = $this->upload('installatie', self::pdf('een'), 'Voorwaarden "2025".PDF')->assertCreated()
            ->assertJsonPath('data.installatie.version', 1)->assertJsonPath('data.installatie.name', 'Voorwaarden -2025.pdf')->assertJsonPath('data.handel', null)
            ->json('data.installatie.id');
        $this->assertIsString($old);
        $this->upload('installatie', self::pdf('twee'))->assertCreated()->assertJsonPath('data.installatie.version', 2);
        $this->assertSame(self::pdf('een'), $this->get('/api/quotes/terms-files/'.$old)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
        $this->assertStringNotContainsString('%PDF', QuoteTermsFile::query()->whereKey($old)->sole()->data, 'stored encrypted');

        DB::table('quote_terms_files')->where('id', $old)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/quotes/terms-files/'.$old)->assertNotFound();
    }

    public function test_the_mail_and_the_pdf_carry_the_terms_of_the_kind_only_when_there_is_a_file(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->quote();
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('terms_file_set', false);
        $this->assertCount(1, (new QuoteMail($id, 'Offerte', 'Tekst'))->attachments());
        $this->assertStringNotContainsString('algemene voorwaarden van', $this->pdfText($id));

        $this->upload('installatie', self::pdf('een'), 'Voorwaarden.pdf')->assertCreated();
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('terms_file_set', true);
        $attachments = (new QuoteMail($id, 'Offerte', 'Tekst'))->attachments();
        $this->assertSame('Voorwaarden.pdf', $attachments[1]->as ?? null);
        $this->assertStringContainsString('algemene voorwaarden van AquaTechService', $this->pdfText($id));

        // The other kind has no file: the same quote as Handel goes without.
        Quote::query()->whereKey($id)->update(['kind' => 'handel']);
        $this->assertCount(1, (new QuoteMail($id, 'Offerte', 'Tekst'))->attachments());
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('terms_file_set', false);
    }

    public function test_the_acceptance_keeps_the_version_the_customer_saw(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->quote();
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $token = ['X-Offerte-Token' => substr($url, (int) strpos($url, '#t=') + 3)];
        $this->getJson('/api/public/quote', $token)->assertOk()->assertJsonPath('terms_file', null);
        $this->getJson('/api/public/quote/terms', $token)->assertNotFound();
        $this->getJson('/api/public/quote/terms')->assertNotFound();

        $this->upload('installatie', self::pdf('een'), 'Voorwaarden.pdf')->assertCreated();
        $seen = $this->getJson('/api/public/quote', $token)->assertOk()->assertJsonPath('terms_file.name', 'Voorwaarden.pdf')->json('version');
        $this->assertSame(self::pdf('een'), $this->get('/api/public/quote/terms', $token)->assertOk()->getContent());

        // Replaced while the customer reads: first look again, then agree.
        $this->upload('installatie', self::pdf('twee'), 'Voorwaarden.pdf')->assertCreated();
        $answer = ['answer' => 'akkoord', 'name' => 'Test Klant', 'terms' => true, 'signature' => self::signature(), 'options' => [], 'version' => $seen];
        $this->postJson('/api/public/quote/respond', $answer, $token)->assertConflict()->assertJsonPath('code', 'changed');
        $version = $this->getJson('/api/public/quote', $token)->json('version');
        DB::enableQueryLog();
        $this->postJson('/api/public/quote/respond', [...$answer, 'version' => $version], $token)->assertOk()->assertJsonPath('status', 'akkoord');
        // The lock of an upload is taken before the terms are read, so the evidence names the file that was checked.
        $used = array_values(array_filter(array_map(static fn (array $entry): string => str_contains($entry['query'], 'pg_advisory_xact_lock') && in_array('quote_terms_files:installatie', $entry['bindings'], true)
            ? 'lock' : (str_contains($entry['query'], 'from "quote_terms_files"') ? 'read' : ''), DB::getQueryLog())));
        DB::disableQueryLog();
        $this->assertSame('lock', $used[0] ?? null);

        $this->upload('installatie', self::pdf('drie'), 'Nieuwer.pdf')->assertCreated();
        $this->assertSame(self::pdf('twee'), $this->get('/api/public/quote/terms', $token)->assertOk()->getContent());
        $chain = $this->getJson('/api/document-chain?kind=quote&id='.$id)->assertOk()->assertJsonPath('terms.version', 2)->assertJsonPath('terms.name', 'Voorwaarden.pdf');
        $this->assertIsString($chain->json('terms.accepted_at'));
        $workOrder = DB::table('work_orders')->where('quote_id', $id)->value('id');
        $this->assertIsString($workOrder);
        $this->actingAs(User::factory()->withRights('werkorders.inzien', 'werkorders.alle')->create());
        $this->getJson('/api/document-chain?kind=work_order&id='.$workOrder)->assertOk()->assertJsonPath('terms.version', 2)->assertJsonPath('terms.id', null);
    }

    /**
     * @return TestResponse<Response>
     */
    private function upload(string $kind, ?string $bytes = null, string $name = 'voorwaarden.pdf'): TestResponse
    {
        return $this->post('/api/quotes/terms-files/'.$kind, ['file' => UploadedFile::fake()->createWithContent($name, $bytes ?? self::pdf('tekst'))], ['Accept' => 'application/json']);
    }

    private static function pdf(string $content): string
    {
        return "%PDF-1.4\n% ".$content."\n%%EOF\n";
    }

    private static function signature(): string
    {
        return 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\n".str_repeat('x', 200));
    }

    private function pdfText(string $id): string
    {
        return str_replace("\n", ' ', PdfText::of((string) $this->get('/api/quotes/'.$id.'/pdf')->assertOk()->getContent()));
    }

    private function quote(): string
    {
        $id = $this->postJson('/api/quotes', [
            'kind' => 'installatie', 'title' => 'Beregening', 'customer' => ['name' => 'Test Klant', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
