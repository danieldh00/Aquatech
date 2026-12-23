<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\MailTemplateCatalog;
use App\Domains\Mail\MailTexts;
use App\Domains\Webshop\Accounts\AccountMailText;
use App\Domains\Webshop\Accounts\BusinessDecisionMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** The editable mail texts: list, save, reset, preview, and that the mails use the own text. */
final class MailTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_needs_sign_in_and_beheer(): void
    {
        $this->getJson('/api/admin/mail-templates')->assertUnauthorized();
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => 'x', 'body' => '{link}'])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/mail-templates')->assertForbidden();
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => 'x', 'body' => '{link}'])->assertForbidden();
        $this->deleteJson('/api/admin/mail-templates/account_reset')->assertForbidden();
        $this->postJson('/api/admin/mail-templates/account_reset/preview', ['subject' => 'x', 'body' => '{link}'])->assertForbidden();
    }

    public function test_every_field_of_every_template_has_a_sample(): void
    {
        foreach (MailTemplateCatalog::all() as $template) {
            foreach ($template['fields'] as $field) {
                $this->assertArrayHasKey($field, MailTemplateCatalog::FIELDS, $template['key'].' uses {'.$field.'}');
            }
        }
    }

    public function test_the_business_decision_mails_use_the_own_text(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/mail-templates/business_approved', ['subject' => 'Welkom zakelijk', 'body' => 'Hallo {name}, gelukt.'])->assertOk();

        $mail = new BusinessDecisionMail('Jansen', true);
        $this->assertSame('Welkom zakelijk', $mail->envelope()->subject);
        $this->assertStringContainsString('Hallo Jansen, gelukt.', $mail->render());

        $rejected = new BusinessDecisionMail('Jansen', false);
        $this->assertSame(BusinessDecisionMail::builtIn(false)['subject'], $rejected->envelope()->subject);
    }

    public function test_the_list_holds_the_built_in_texts_and_saving_and_resetting_work(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $list = $this->getJson('/api/admin/mail-templates')->assertOk();
        $index = array_search('account_reset', array_column((array) $list->json('data'), 'key'), true);
        $list->assertJsonPath("data.{$index}.custom", false)->assertJsonPath("data.{$index}.subject", AccountMailText::TEMPLATES['reset']['subject']);

        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => 'Kies een wachtwoord', 'body' => "Hoi {klant},\n\n{link}"])->assertOk();
        $text = AccountMailText::mail(AccountMailText::RESET, 'Jan', 'AquaTech', 'https://x.nl/l');
        $this->assertSame('Kies een wachtwoord', $text['subject']);
        $this->assertSame(['Hoi Jan,', 'https://x.nl/l'], $text['paragraphs']);

        $this->deleteJson('/api/admin/mail-templates/account_reset')->assertOk();
        $this->assertSame(AccountMailText::TEMPLATES['reset']['subject'], AccountMailText::mail(AccountMailText::RESET, 'Jan', 'AquaTech', 'https://x.nl/l')['subject']);
    }

    public function test_an_empty_or_default_text_is_no_own_text(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => 'Eigen', 'body' => null])->assertOk();
        $this->assertSame(['subject' => 'Eigen', 'body' => ''], app(MailTexts::class)->get('account_reset'), 'only the changed part is stored');
        $this->assertSame(['subject' => 'Eigen', 'body' => AccountMailText::TEMPLATES['reset']['body']], MailTexts::resolve('account_reset', AccountMailText::TEMPLATES['reset']));
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => null, 'body' => null])->assertOk();
        $this->assertNull(app(MailTexts::class)->get('account_reset'));
    }

    public function test_installatie_follows_handel_until_it_has_an_own_text(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/mail-templates/quote_followup', ['subject' => 'Handel {nummer}', 'body' => '{link}'])->assertOk();
        $row = collect((array) $this->getJson('/api/admin/mail-templates')->json('data'))->firstWhere('key', 'quote_followup_installatie');
        $this->assertIsArray($row);
        $this->assertSame(['quote_followup', 'Installatie', 'Handel {nummer}', false, true], [$row['base'], $row['variant'], $row['subject'], $row['custom'], $row['followsHandel']]);
        $default = ['subject' => 'x', 'body' => 'y'];
        $this->assertSame('Handel {nummer}', MailTexts::resolveForKind('quote_followup', 'installatie', $default)['subject']);

        $this->putJson('/api/admin/mail-templates/quote_followup_installatie', ['subject' => 'Eigen {nummer}', 'body' => '{link}'])->assertOk();
        $this->assertSame('Eigen {nummer}', MailTexts::resolveForKind('quote_followup', 'installatie', $default)['subject']);
        $this->assertSame('Handel {nummer}', MailTexts::resolveForKind('quote_followup', 'handel', $default)['subject']);
        // Only the subject is its own: the body keeps following Handel, also after a later change.
        $this->putJson('/api/admin/mail-templates/quote_followup', ['subject' => 'Handel {nummer}', 'body' => 'Nieuw: {link}'])->assertOk();
        $this->assertSame(['subject' => 'Eigen {nummer}', 'body' => 'Nieuw: {link}'], MailTexts::resolveForKind('quote_followup', 'installatie', $default));
        $row = collect((array) $this->getJson('/api/admin/mail-templates')->json('data'))->firstWhere('key', 'quote_followup_installatie');
        $this->assertIsArray($row);
        $this->assertSame(['Eigen {nummer}', 'Nieuw: {link}', true], [$row['subject'], $row['body'], $row['custom']]);
        $this->postJson('/api/admin/mail-templates/quote_followup_installatie/preview', ['subject' => '{bedrijf} {nummer}', 'body' => '{link}'])->assertOk()->assertJsonPath('subject', 'AquaTechService OF-2026-0042');
    }

    public function test_a_wrong_text_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => 'x', 'body' => 'zonder link'])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => 'x', 'body' => '{link} {onbekend}'])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->putJson('/api/admin/mail-templates/account_reset', ['body' => '{link}'])->assertUnprocessable()->assertJsonValidationErrors('subject');
        $this->putJson('/api/admin/mail-templates/bestaat_niet', ['subject' => 'x', 'body' => 'y'])->assertNotFound();
        $this->deleteJson('/api/admin/mail-templates/bestaat_niet')->assertNotFound();
    }

    public function test_the_preview_fills_the_samples_in_the_layout(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $answer = $this->postJson('/api/admin/mail-templates/account_verify/preview', ['subject' => 'Hallo {klant}', 'body' => "Beste {klant},\n\n{link}"])->assertOk();
        $this->assertSame('Hallo Jan Jansen', $answer->json('subject'));
        $url = $answer->json('url');
        $this->assertIsString($url);
        $page = (string) $this->getJson($url)->assertOk()->getContent();
        $this->assertStringContainsString('Beste Jan Jansen,', $page);
        $this->assertStringContainsString('<table', $page);
        // Melding: TAK-0431. The page may only load data: images, so a logo at an address stays a broken image.
        $this->assertStringContainsString('<img src="data:image/png;base64,', $page);
        $this->assertStringNotContainsString('/api/mail-logo/', $page);
        $this->postJson('/api/admin/mail-templates/bestaat_niet/preview', ['subject' => 'x', 'body' => 'y'])->assertNotFound();
    }

    public function test_every_template_previews_with_its_built_in_text_and_its_page_opens(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->actingAs(User::factory()->admin()->create());
        foreach (MailTemplateCatalog::all() as $template) {
            $answer = $this->postJson('/api/admin/mail-templates/'.$template['key'].'/preview', ['subject' => $template['subject'], 'body' => $template['body']])->assertOk();
            $url = $answer->json('url');
            $this->assertIsString($url, $template['key']);
            $page = $this->get($url, ['Accept' => 'text/html'])->assertOk()->getContent();
            $this->assertStringContainsString('<table', (string) $page, $template['key']);
        }
    }

    public function test_a_preview_with_euro_and_times_signs_survives_the_cache(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $answer = $this->postJson('/api/admin/mail-templates/shipment_klaar_ophalen/preview', ['subject' => 'x', 'body' => "{bestelling}\n\n{backorder}"])->assertOk();
        $url = $answer->json('url');
        $this->assertIsString($url);
        $page = (string) $this->getJson($url)->assertOk()->getContent();
        $this->assertStringContainsString('2 × Sproeikop (SPR.1): € 24,00', $page);
        $this->assertStringContainsString('backorder', $page);
    }

    public function test_every_field_has_a_dutch_explanation_in_the_list(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $list = $this->getJson('/api/admin/mail-templates')->assertOk();
        $count = count(MailTemplateCatalog::all());
        foreach (range(0, $count - 1) as $index) {
            $fields = $list->json("data.{$index}.fields");
            $this->assertIsArray($fields);
            foreach (array_keys($fields) as $position) {
                $explanation = $list->json("data.{$index}.fields.{$position}.explanation");
                $this->assertIsString($explanation);
                $this->assertGreaterThan(20, strlen($explanation), "template {$index} field {$position}");
            }
        }
    }
}
