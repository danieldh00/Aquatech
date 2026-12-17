<?php

namespace Tests\Feature\Fundament;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * A repeated save with the same `Idempotency-Key` never makes a second quote or note (Melding: TAK-0147): the first
 * answer comes back, another user's key is their own, and the same key with other content is refused.
 */
final class IdempotencyTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;

    public function test_a_retried_quote_save_makes_one_concept(): void
    {
        $this->fakePdok();
        $this->actingAs(User::factory()->admin()->create());
        $draft = [
            'title' => 'Snelle offerte',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 2000, 'vat_rate' => 21, 'section' => 'arbeid']],
        ];
        $headers = ['Idempotency-Key' => 'offerte-poging-1'];

        $first = $this->postJson('/api/quotes', $draft, $headers)->assertCreated();
        $again = $this->postJson('/api/quotes', $draft, $headers)->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame($first->json('id'), $again->json('id'));
        $this->assertDatabaseCount('quotes', 1);

        $this->postJson('/api/quotes', [...$draft, 'title' => 'Anders'], $headers)->assertStatus(409)->assertJsonPath('code', 'idempotency_mismatch');
        $this->postJson('/api/quotes', $draft, ['Idempotency-Key' => 'offerte-poging-2'])->assertCreated();
        // Without a key everything stays as it was.
        $this->postJson('/api/quotes', $draft)->assertCreated();
        $this->assertDatabaseCount('quotes', 3);
    }

    public function test_a_retried_note_save_makes_one_note_and_keys_are_per_user(): void
    {
        $headers = ['Idempotency-Key' => 'notitie-poging-1'];
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'Klep bestellen'], $headers)->assertCreated()->json('id');
        $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'Klep bestellen'], $headers)->assertCreated()->assertJsonPath('id', $id);
        $this->assertDatabaseCount('notes', 1);
        // A malformed key is ignored.
        $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'Klep bestellen'], ['Idempotency-Key' => 'kort'])->assertCreated();
        $this->assertDatabaseCount('notes', 2);

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'Klep bestellen'], $headers)->assertCreated()->assertJsonMissing(['id' => $id]);
        $this->assertDatabaseCount('notes', 3);
    }
}
