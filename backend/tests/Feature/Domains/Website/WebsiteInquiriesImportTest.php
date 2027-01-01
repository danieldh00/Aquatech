<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryPhoto;
use App\Domains\Website\Statistics\Kpis;
use App\Domains\Website\Transfer\InquiriesImport;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Domains\Website\Transfer\WebsiteRefused;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Taking over what visitors asked on aquatechservice.nl (Melding: TAK-0635). */
final class WebsiteInquiriesImportTest extends TestCase
{
    use RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkMPhfDwACRQHDX2zxtwAAAABJRU5ErkJggg==';

    public function test_every_aanvraag_comes_in_once_with_its_photo_and_nobody_gets_a_mail(): void
    {
        Mail::fake();
        $this->travelTo('2027-01-02 12:00:00');
        $rows = [
            self::row('oud-7', ['sent_at' => '2024-02-01T09:00:00Z', 'dated' => false]),
            self::row('a-1', ['sent_at' => '2026-12-30T10:00:00Z', 'photo' => hash('sha256', (string) base64_decode(self::PNG, true)), 'source' => 'ad', 'campaign' => 'najaar']),
            self::row('a-2', ['sent_at' => '2026-12-31T10:00:00Z', 'archived' => true, 'photo' => 'missing']),
            self::row('a-3', ['sent_at' => '2026-11-01T10:00:00Z', 'name' => str_repeat('Lange naam ', 20), 'message' => "Regel een\nregel twee"]),
        ];

        $this->assertSame(['added' => 4, 'known' => 0, 'photos' => 1, 'lost' => 1], $this->import(self::lines($rows, [1 => self::PNG])));

        $kept = Inquiry::query()->with('photo')->orderBy('sequence')->get();
        $this->assertSame(['oud-7', 'a-1', 'a-2', 'a-3'], $kept->pluck('site_key')->all());
        $this->assertSame([Inquiry::CLOSED, Inquiry::NEW, Inquiry::CLOSED, Inquiry::CLOSED], $kept->pluck('status')->all());
        [$old, $open, $archived, $long] = $kept->all();
        $this->assertSame('2026-12-30T10:00:00+00:00', $open->created_at?->toIso8601String());
        $this->assertSame(['ad', 'najaar', '', null], [$open->source, $open->campaign, $open->note, $open->closed_at]);
        $this->assertSame(base64_decode(self::PNG, true), $open->photo?->bytes());
        $this->assertStringContainsString('wist niet meer wanneer', $old->note);
        $this->assertStringContainsString('foto', $archived->note);
        $this->assertStringContainsString('archief', $archived->note);
        $this->assertSame("Regel een\nregel twee", $long->message);
        $this->assertStringContainsString(trim(str_repeat('Lange naam ', 20)), $long->note);
        Mail::assertNothingOutgoing();

        // Somebody works on it, and one more comes in at the website.
        $open->forceFill(['status' => 'wacht_op_klant', 'note' => 'Gebeld'])->save();
        $rows[] = self::row('a-4', ['sent_at' => '2027-01-02T10:00:00Z']);
        $this->assertSame(['added' => 1, 'known' => 4, 'photos' => 0, 'lost' => 0], $this->import(self::lines($rows, [1 => self::PNG])));
        $this->assertSame(['wacht_op_klant', 'Gebeld'], [$open->refresh()->status, $open->note]);
        $this->assertSame(5, Inquiry::query()->count());
        $this->assertSame(1, InquiryPhoto::query()->count());
        $this->assertStringNotContainsString('example.com', (string) json_encode(DB::table('audit_log')->get()));
    }

    public function test_those_of_the_old_site_stay_out_of_the_figures_as_on_the_website(): void
    {
        $this->travelTo('2027-01-02 12:00:00');
        $this->import(self::lines([self::row('oud-7', ['sent_at' => '2026-12-30T10:00:00Z']), self::row('a-1', ['sent_at' => '2026-12-30T10:00:00Z'])]));

        $this->assertSame(1, $this->app->make(Kpis::class)->report(28)['now']['requests']);
    }

    public function test_what_is_not_complete_or_was_changed_on_the_way_changes_nothing(): void
    {
        $lines = self::lines([self::row('a-1', ['photo' => hash('sha256', (string) base64_decode(self::PNG, true))]), self::row('a-2')], [0 => self::PNG]);

        $this->assertRefused('niet compleet', array_slice($lines, 0, 3));
        $this->assertRefused('niet compleet', [$lines[0], $lines[1], $lines[3]]);
        $this->assertRefused('niet compleet', str_replace('Hallo', 'Hoi', $lines));
        $this->assertRefused('niet compleet', []);
        $this->assertRefused('beschadigd', str_replace(self::PNG, base64_encode('iets anders'), $lines));
        $this->assertRefused('beschadigd', [...$lines, $lines[1]]);
        $this->assertRefused('beschadigd', ['geen json']);
        $this->assertRefused('beschadigd', self::lines([self::row('a 1; drop')]));
        $this->assertRefused('beschadigd', self::lines([self::row('a-1', ['sent_at' => 'gisteren'])]));
        $this->assertRefused('niet kent', self::lines([[...self::row('a-1'), 'role' => 'beheerder']]));
        $this->assertRefused('andere versie', ['{"format":1,"site":"aquatechservice"}']);
        $this->assertSame([0, 0], [Inquiry::query()->count(), DB::table('inquiry_numbers')->count()]);
    }

    public function test_an_error_of_the_database_does_not_show_what_a_visitor_typed(): void
    {
        try {
            $this->import(self::lines([self::row('a-1', ['campaign' => str_repeat('x', 101)])]));
            $this->fail('Not refused');
        } catch (WebsiteRefused $refused) {
            $this->assertSame('De database weigert een aanvraag (fout 22001). Er is niets overgenomen.', $refused->getMessage());
            $this->assertNull($refused->getPrevious());
        }
        $this->assertSame(0, Inquiry::query()->count());
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function row(string $key, array $changes = []): array
    {
        return [...['key' => $key, 'name' => 'Test Bezoeker', 'email' => 'Bezoeker@example.com', 'phone' => '', 'address' => '', 'message' => 'Hallo', 'source' => null, 'campaign' => null,
            'sent_at' => '2026-12-30T10:00:00Z', 'dated' => true, 'archived' => false, 'photo' => null], ...$changes];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, string>  $contents
     * @return list<string>
     */
    private static function lines(array $rows, array $contents = []): array
    {
        $json = static fn (array $value): string => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $lines = [$json(['format' => 1, 'site' => 'aquatechservice', 'kind' => 'aanvragen'])];
        foreach ($rows as $index => $row) {
            $lines[] = $json(['request' => $row, ...(isset($contents[$index]) ? ['content' => $contents[$index]] : [])]);
        }

        return [...$lines, $json(['count' => count($rows), 'sum' => WebsiteImport::sum(array_map(static fn (array $row): string => hash('sha256', $json($row)), $rows))])];
    }

    /**
     * @param  list<string>  $lines
     * @return array{added: int, known: int, photos: int, lost: int}
     */
    private function import(array $lines): array
    {
        return $this->app->make(InquiriesImport::class)->read($lines);
    }

    /** @param  array<string>  $lines */
    private function assertRefused(string $reason, array $lines): void
    {
        try {
            $this->import(array_values($lines));
        } catch (WebsiteRefused $refused) {
            $this->assertStringContainsString($reason, $refused->getMessage());

            return;
        }
        $this->fail("Not refused: {$reason}");
    }
}
