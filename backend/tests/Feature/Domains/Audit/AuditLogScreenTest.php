<?php

namespace Tests\Feature\Domains\Audit;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Beheer > Auditlog: the list needs the right `beheer`, filters on the event and never shows another organisation. */
final class AuditLogScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_needs_beheer(): void
    {
        $this->getJson('/api/admin/audit')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/audit')->assertForbidden();
    }

    public function test_amounts_are_left_out_for_someone_who_does_not_see_them(): void
    {
        $admin = User::factory()->admin()->create();
        $audit = app(AuditLog::class);
        $audit->record('freight.invoice_booked', $admin->id, ['number' => 'V-1', 'amount_cents' => 12345]);
        $audit->record('articles.price_changed', $admin->id, ['article' => 'A.1', 'old_cents' => 12345, 'price_factor' => 1.5]);
        $audit->record('webshop_bestelling_geplaatst', $admin->id, ['number' => 'W-1', 'total' => 12345]);

        $this->actingAs(User::factory()->withRights('systeem.inzien')->withTwoFactor()->create());
        $limited = $this->getJson('/api/admin/audit')->assertOk()->assertJsonPath('total', 3);
        $this->assertStringNotContainsString('12345', (string) $limited->getContent());
        $this->assertEqualsCanonicalizing([['number' => 'V-1'], ['article' => 'A.1'], ['number' => 'W-1']], array_column((array) $limited->json('data'), 'context'));

        // The amounts of jobs do not open the purchase side of the log.
        $this->actingAs(User::factory()->withRights('systeem.inzien', 'gegevens.projectbedragen')->withTwoFactor()->create());
        $this->assertStringNotContainsString('12345', (string) $this->getJson('/api/admin/audit')->assertOk()->getContent());

        $this->actingAs($admin);
        $this->assertSame(3, substr_count((string) $this->getJson('/api/admin/audit')->assertOk()->getContent(), '12345'));
    }

    public function test_it_lists_newest_first_and_filters_on_the_event(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $audit = app(AuditLog::class);
        $audit->record('login.success', $admin->id);
        $audit->record('settings.updated', $admin->id, ['key' => 'aiModel']);

        $all = $this->getJson('/api/admin/audit')->assertOk();
        $this->assertSame(2, $all->json('total'));
        $this->assertSame('settings.updated', $all->json('data.0.event'));
        $this->assertSame($admin->name, $all->json('data.0.user'));

        $filtered = $this->getJson('/api/admin/audit?q=login')->assertOk();
        $this->assertSame(1, $filtered->json('total'));
        $this->assertSame('login.success', $filtered->json('data.0.event'));
    }
}
