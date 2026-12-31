<?php

namespace Tests\Feature\Domains\Inquiries;

use App\Domains\Articles\Article;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\Lessons\InquiryLesson;
use App\Domains\Inquiries\Lessons\LessonText;
use App\Domains\Klanten\Customer;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** "Eerder gehad" and "Geleerd" (ADR 0194, Melding: TAK-0627). */
final class InquiryLessonsTest extends TestCase
{
    use RefreshDatabase;

    private const string PRESSURE = 'De druk van mijn hydrofoorpomp valt weg zodra drie sproeiers tegelijk draaien.';

    private function receive(string $message, string $email = 'jan@example.nl', string $site = Inquiry::SHOP, string $name = 'Jan Tuin'): Inquiry
    {
        return app(Inquiries::class)->receive($site, ['kind' => 'advies', 'name' => $name, 'email' => $email, 'phone' => null, 'reference' => null, 'message' => $message]);
    }

    private function learn(Inquiry $inquiry, string $question = 'Druk valt weg bij meer sproeiers', string $lesson = 'Verdeel de sproeiers over meer groepen.'): string
    {
        $this->putJson("/api/inquiries/{$inquiry->id}/lesson", ['question' => $question, 'lesson' => $lesson])->assertOk();

        return (string) $inquiry->refresh()->lesson_id;
    }

    public function test_the_routes_need_login_and_the_right(): void
    {
        $inquiry = $this->receive(self::PRESSURE);
        $lesson = new InquiryLesson;
        $lesson->forceFill(['site' => Inquiry::SHOP, 'kind' => 'advies', 'question' => 'Vraag', 'lesson' => 'Les'])->save();
        $text = ['question' => 'Vraag', 'lesson' => 'Les'];
        $read = ["/api/inquiries/{$inquiry->id}/earlier", '/api/inquiry-lessons'];
        $write = [['PUT', "/api/inquiries/{$inquiry->id}/lesson"], ['PUT', "/api/inquiries/{$inquiry->id}/lesson/{$lesson->id}"], ['DELETE', "/api/inquiries/{$inquiry->id}/lesson"], ['PUT', "/api/inquiry-lessons/{$lesson->id}"], ['DELETE', "/api/inquiry-lessons/{$lesson->id}"]];
        foreach ($read as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        foreach ($write as [$method, $url]) {
            $this->json($method, $url, $text)->assertUnauthorized();
        }

        $this->actingAs(User::factory()->withRole('klant')->create());
        foreach ($read as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->actingAs(User::factory()->withRights('klanten.inzien')->create());
        foreach ($read as $url) {
            $this->getJson($url)->assertOk();
        }
        foreach ($write as [$method, $url]) {
            $this->json($method, $url, $text)->assertForbidden();
        }
    }

    public function test_it_finds_the_same_customer_the_same_article_and_the_same_words(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        (new Article)->forceFill(['code' => 'PGP-04', 'name' => 'Sproeier', 'unit' => 'stuk', 'vat_rate' => 21])->save();
        $customer = new Customer;
        $customer->forceFill(['name' => 'Piet Gras', 'email' => 'kantoor@example.nl'])->save();
        $linked = $this->receive('Wanneer komt de factuur?', 'piet@example.nl');
        $linked->forceFill(['customer_id' => $customer->id])->save();
        $article = $this->receive('Past de pgp-04 op een slang van 25 mm?', 'els@example.nl', Inquiry::SERVICE);
        $words = $this->receive('Als alle sproeiers draaien valt de druk van de hydrofoorpomp weg.', 'kees@example.nl');
        $this->receive('Goedemiddag, wat kost het om een tuin te laten beregenen? Met vriendelijke groet', 'mia@example.nl');
        $now = $this->receive('Goedemiddag, '.self::PRESSURE.' Ik heb de PGP-04. Met vriendelijke groet', 'JAN@example.nl');
        $now->forceFill(['customer_id' => $customer->id])->save();
        $sameMail = $this->receive('Nog een vraag', 'jan@example.nl');
        $sameMail->forceFill(['created_at' => now()->addMinute()])->save();

        // The newest of the same customer first; no name goes along.
        $this->getJson("/api/inquiries/{$now->id}/earlier")->assertOk()->assertJsonCount(4, 'inquiries')->assertJsonMissingPath('inquiries.0.name')
            ->assertJsonPath('inquiries.0.id', $sameMail->id)->assertJsonPath('inquiries.0.reason', 'Zelfde klant')
            ->assertJsonPath('inquiries.1.id', $linked->id)->assertJsonPath('inquiries.1.reason', 'Zelfde klant')
            ->assertJsonPath('inquiries.2.id', $article->id)->assertJsonPath('inquiries.2.reason', 'Zelfde artikel')
            ->assertJsonPath('inquiries.3.id', $words->id)->assertJsonPath('inquiries.3.reason', 'Lijkt erop');
    }

    public function test_a_word_that_everybody_uses_says_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (range(1, 12) as $i) {
            $this->receive('Kan de beregening van het gazon ook automatisch?', "klant{$i}@example.nl");
        }
        $now = $this->receive('Kan de beregening van het gazon ook automatisch?', 'nieuw@example.nl');

        $this->getJson("/api/inquiries/{$now->id}/earlier")->assertOk()->assertJsonPath('inquiries', []);
    }

    public function test_odd_messages_do_not_break_the_search(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (["C:\\temp\\foto's & 'druk' | (pomp) :* !", '100% _ \\', "''''", '/a\\b http://x.nl/a\\b?c=\'d'] as $message) {
            $this->getJson('/api/inquiries/'.$this->receive($message)->id.'/earlier')->assertOk();
        }
    }

    public function test_a_lesson_is_offered_with_the_next_question_about_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->learn($this->receive(self::PRESSURE));
        $next = $this->receive('Waarom valt de druk weg met vier sproeiers?', 'els@example.nl');
        $other = $this->receive('Kan ik mijn bestelling ruilen?', 'mia@example.nl');

        $this->getJson("/api/inquiries/{$next->id}/earlier")->assertOk()->assertJsonPath('lessons.0.id', $id)->assertJsonPath('lessons.0.uses', 1);
        $this->getJson("/api/inquiries/{$other->id}/earlier")->assertOk()->assertJsonPath('lessons', []);

        $this->putJson("/api/inquiries/{$next->id}/lesson/{$id}")->assertOk()->assertJsonPath('inquiry.lesson.uses', 2);
        $this->putJson("/api/inquiries/{$next->id}/lesson/{$id}")->assertOk()->assertJsonPath('inquiry.lesson.uses', 2);
        // The same text again is no second lesson.
        $this->assertSame($id, $this->learn($other, 'druk valt weg bij meer sproeiers'));
        $this->getJson('/api/inquiry-lessons')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.uses', 3);

        $this->deleteJson("/api/inquiries/{$next->id}/lesson")->assertOk()->assertJsonPath('inquiry.lesson', null);
        $this->assertSame(2, InquiryLesson::query()->findOrFail($id)->uses);
    }

    public function test_a_lesson_stays_when_the_aanvraag_is_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $inquiry = $this->receive(self::PRESSURE);
        $this->learn($inquiry);
        $inquiry->delete();

        $this->getJson('/api/inquiry-lessons')->assertOk()->assertJsonPath('items.0.lesson', 'Verdeel de sproeiers over meer groepen.')->assertJsonPath('items.0.uses', 1);
    }

    /** @return array<string, array{string, bool}> */
    public static function lessons(): array
    {
        return [
            'the name of the customer' => ['Jan heeft een grotere pomp nodig.', false],
            'an address of mail' => ['Mail naar iemand@example.nl.', false],
            'a phone number' => ['Bel 06-12 34 56 78 voor advies.', false],
            'a phone number abroad' => ['Bel +31 6 12345678 voor advies.', false],
            'a postcode' => ['Bezoek eerst 8071 AB.', false],
            'the name as a normal word' => ['Meet eerst de tuin op, 4 groepen van 1200 l per uur.', true],
            'an article code' => ['Neem de 0123-456-78.', true],
            'two lines' => ["Eerste\nTweede", false],
            'nothing' => ['', false],
            'too long' => [str_repeat('a', 301), false],
        ];
    }

    #[DataProvider('lessons')]
    public function test_a_lesson_holds_no_customer_data(string $lesson, bool $kept): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $answer = $this->putJson('/api/inquiries/'.$this->receive(self::PRESSURE)->id.'/lesson', ['question' => 'Druk valt weg', 'lesson' => $lesson]);

        $kept ? $answer->assertOk() : $answer->assertJsonValidationErrors(['lesson']);
        $this->assertSame($kept ? 1 : 0, InquiryLesson::query()->count());
    }

    public function test_a_name_is_found_however_it_was_typed(): void
    {
        $inquiry = new Inquiry;
        $inquiry->name = 'jan van tuin';
        $customer = new Customer;
        $customer->forceFill(['name' => 'PIETER BOS', 'company_name' => 'Groenrijk Test B.V.']);
        $inquiry->setRelation('customer', $customer);
        foreach (['Jan wil meer druk.', 'Vraag het aan Pieter.', 'JAN belt terug.', 'Groenrijk wil een grotere pomp.'] as $text) {
            $this->assertStringStartsWith('Zet er geen naam in', (string) LessonText::problem($text, $inquiry), $text);
        }
        foreach (['Meet de tuin op.', 'Van boven naar beneden sproeien.'] as $text) {
            $this->assertNull(LessonText::problem($text, $inquiry), $text);
        }
        $inquiry->setRelation('customer', null);
        $inquiry->name = Inquiry::UNKNOWN_SENDER;
        $this->assertNull(LessonText::problem('Onbekende storing: kijk eerst de pomp na.', $inquiry));
    }

    public function test_mails_without_an_address_and_longer_codes_are_not_the_same(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        (new Article)->forceFill(['code' => 'PGP-04', 'name' => 'Sproeier', 'unit' => 'stuk', 'vat_rate' => 21])->save();
        $this->receive('Een ander heeft PGP-040 besteld.', email: '');
        $same = $this->receive('Is de pgp-04 er nog?', email: '');
        $inquiry = $this->receive('Hoe stel ik de PGP-04 in?', email: '');
        $this->getJson("/api/inquiries/{$inquiry->id}/earlier")->assertOk()->assertJsonCount(1, 'inquiries')
            ->assertJsonPath('inquiries.0.id', $same->id)->assertJsonPath('inquiries.0.reason', 'Zelfde artikel');
    }

    public function test_a_long_mail_keeps_its_last_words(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $earlier = $this->receive('Vijver zuigslang wormwiel', email: 'a@example.nl');
        $filler = implode(' ', array_map(static fn (int $n): string => 'abc'.strtr((string) $n, '0123456789', 'bcdfghklmn'), range(100, 220)));
        $inquiry = $this->receive($filler.' vijver zuigslang wormwiel', email: 'b@example.nl');
        $this->getJson("/api/inquiries/{$inquiry->id}/earlier")->assertOk()->assertJsonPath('inquiries.0.id', $earlier->id);
    }

    public function test_a_lesson_can_be_changed_and_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $inquiry = $this->receive(self::PRESSURE);
        $id = $this->learn($inquiry);

        $this->putJson("/api/inquiry-lessons/{$id}", ['question' => 'Te weinig druk', 'lesson' => 'Bel 0612345678.'])->assertJsonValidationErrors(['lesson']);
        $this->putJson("/api/inquiry-lessons/{$id}", ['question' => 'Te weinig druk', 'lesson' => 'Maak groepen.'])->assertOk()->assertJsonPath('lesson.question', 'Te weinig druk');
        $this->actingAs(User::factory()->withRights('klanten.bewerken')->create())->deleteJson("/api/inquiry-lessons/{$id}")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/inquiry-lessons/{$id}")->assertOk();
        $this->getJson("/api/inquiries/{$inquiry->id}")->assertOk()->assertJsonPath('inquiry.lesson', null);
        $this->assertDatabaseHas('audit_log', ['event' => 'aanvraag_les_verwijderd']);
    }

    public function test_another_company_sees_nothing_of_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $theirs = $this->receive(self::PRESSURE, 'els@example.nl');
        $id = $this->learn($theirs);
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        foreach (['inquiries', 'inquiry_numbers', 'inquiry_lessons'] as $table) {
            DB::table($table)->update(['tenant_id' => $other->id]);
        }
        $own = $this->receive(self::PRESSURE, 'els@example.nl');

        $this->getJson("/api/inquiries/{$theirs->id}/earlier")->assertNotFound();
        $this->getJson("/api/inquiries/{$own->id}/earlier")->assertOk()->assertJsonPath('inquiries', [])->assertJsonPath('lessons', []);
        $this->getJson('/api/inquiry-lessons')->assertOk()->assertJsonPath('items', []);
        $this->putJson("/api/inquiries/{$own->id}/lesson/{$id}")->assertNotFound();
        $this->putJson("/api/inquiry-lessons/{$id}", ['question' => 'Vraag', 'lesson' => 'Les'])->assertNotFound();
        $this->deleteJson("/api/inquiry-lessons/{$id}")->assertNotFound();
    }
}
