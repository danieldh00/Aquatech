<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\MailTemplateCatalog;
use App\Domains\Webshop\Accounts\AccountMailText;
use App\Domains\Webshop\Accounts\BusinessDecisionMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_a_wrong_text_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => 'x', 'body' => 'zonder link'])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => 'x', 'body' => '{link} {onbekend}'])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->putJson('/api/admin/mail-templates/account_reset', ['subject' => '', 'body' => '{link}'])->assertUnprocessable()->assertJsonValidationErrors('subject');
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
        $this->postJson('/api/admin/mail-templates/bestaat_niet/preview', ['subject' => 'x', 'body' => 'y'])->assertNotFound();
    }
}
