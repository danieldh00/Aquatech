<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\AiConnector\ConnectorGrant;
use App\Domains\AiConnector\Scopes;
use App\Domains\Klanten\Customer;
use App\Domains\Mcp\McpCall;
use App\Domains\Mcp\Tools\ToolRegistry;
use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Push\Push;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushTopic;
use App\Domains\Push\WebPushCrypto;
use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\Modules;
use App\Domains\Team\Rights;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Places that decide inside a class what someone may see: the search box, the AI tools and the push notifications
 * (Melding: TAK-0547). The routes themselves let everybody in, so only a user who has everything but the one right shows
 * whether that check is there. A new search group, tool or kind of notification needs one line here.
 */
final class MissingRightTest extends TestCase
{
    use RefreshDatabase;

    private const string WORD = 'Zoekwoord';

    /** @var array<string, string> group => the right without which it stays away */
    private const array SEARCH_GROUPS = [
        'klanten' => 'klanten.inzien', 'offertes' => 'offertes.inzien', 'werkorders' => 'werkorders.inzien', 'facturen' => 'facturen.inzien', 'artikelen' => 'artikelen.inzien',
    ];

    /** @var array<string, list<string>> tool => the rights of which one is enough */
    private const array TOOLS = [
        'zoek_klant' => ['offertes.inzien', 'klanten.inzien'],
        'maak_klant' => ['klanten.bewerken'],
        'klant_details' => ['klanten.inzien'],
        'zoek_artikelen' => ['offertes.inzien', 'artikelen.inzien', 'werkorders.inzien'],
        'prijs_voor_klant' => ['offertes.inzien'],
        'status_opvragen' => ['offertes.inzien', 'werkorders.inzien', 'facturen.inzien', 'verkooporders.inzien'],
        'openstaande_debiteuren' => ['facturen.inzien'],
        'maak_rapport_excel' => ['werkorders.inzien', 'facturen.inzien', 'voorraad.inzien'],
        'maak_concept_offerte' => ['offertes.bewerken'],
        'plan_maken' => ['plannen.bewerken'],
        'plan_details' => ['plannen.inzien'],
        'plan_omzetten' => ['plannen.inzien'],
        'maak_concept_werkorder' => ['werkorders.bewerken'],
        'boek_uren' => ['werkorders.bewerken'],
        'boek_materiaal' => ['werkorders.bewerken'],
    ];

    /** @var array<string, string> kind of notification => the right without which it is not sent */
    private const array TOPICS = [
        'werkorders' => 'mobiel.werkorders', 'aandacht' => 'mobiel.inkoop', 'meldingen' => 'werkorders.inzien', 'klantnotities' => 'mobiel.klanten', 'aanvragen' => 'klanten.inzien', 'aanvragen-nieuw' => 'klanten.bewerken', 'test' => 'mobiel.app',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(Modules::class)->update(array_fill_keys(array_keys(ModuleRegistry::all()), true));
        $this->app->forgetInstance(Modules::class);
    }

    public function test_someone_with_every_right_finds_every_search_group(): void
    {
        $this->findable();
        $this->assertSame(array_keys(self::SEARCH_GROUPS), $this->found(User::factory()->staff()->create()));
    }

    #[DataProvider('searchGroups')]
    public function test_a_search_group_stays_away_without_its_right(string $group, string $right): void
    {
        $this->findable();
        $this->assertNotContains($group, $this->found(User::factory()->staffWithout($right)->create()));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function searchGroups(): array
    {
        return self::pairs(self::SEARCH_GROUPS);
    }

    public function test_search_shows_only_the_own_quotes_without_the_right_to_all(): void
    {
        $this->findable();
        $this->assertContains('offertes', $this->found(User::factory()->staff()->create()));
        $user = User::factory()->staffWithout('offertes.alle')->create();
        $this->assertNotContains('offertes', $this->found($user));
        DB::table('quotes')->update(['owner_id' => $user->id]);
        $this->assertContains('offertes', $this->found($user));
    }

    public function test_someone_with_every_right_gets_every_ai_tool(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(self::TOOLS), $this->tools(User::factory()->staff()->create()), 'A new tool needs a line in TOOLS.');
    }

    /**
     * @param  list<string>  $rights
     */
    #[DataProvider('aiTools')]
    public function test_an_ai_tool_is_not_offered_and_does_not_run_without_its_rights(string $tool, array $rights): void
    {
        $user = User::factory()->staffWithout(...$rights)->create();
        $this->assertNotContains($tool, $this->tools($user));
        $this->assertStringContainsString('geen toestemming', $this->answer($user, $tool));

        // One of the rights is enough.
        foreach ($rights as $right) {
            $this->assertContains($tool, $this->tools(User::factory()->withRights($right)->create()), $right);
        }
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function aiTools(): array
    {
        $cases = [];
        foreach (self::TOOLS as $tool => $rights) {
            $cases[$tool] = [$tool, $rights];
        }

        return $cases;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('toolParts')]
    public function test_a_part_of_an_ai_tool_stays_away_without_its_right(string $tool, array $arguments, string $right, string $shown, string $refused = ''): void
    {
        $arguments = array_map(static fn (mixed $value): mixed => $value === 'KLANT' ? self::customer() : $value, $arguments);

        $this->assertStringContainsString($shown, $this->answer(User::factory()->staff()->create(), $tool, $arguments));
        $answer = $this->answer(User::factory()->staffWithout($right)->create(), $tool, $arguments);
        $this->assertStringNotContainsString($shown, $answer);
        $this->assertStringContainsString($refused, $answer);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: string, 4?: string}>
     */
    public static function toolParts(): array
    {
        $none = 'met dit nummer gevonden';

        return [
            'open amount of a customer' => ['klant_details', ['klantId' => 'KLANT'], 'facturen.inzien', 'openstaand', 'betaaltermijnDagen'],
            'quotes of a customer' => ['klant_details', ['klantId' => 'KLANT'], 'offertes.inzien', 'recenteOffertes', 'betaaltermijnDagen'],
            'work orders of a customer' => ['klant_details', ['klantId' => 'KLANT'], 'werkorders.inzien', 'recenteWerkorders', 'betaaltermijnDagen'],
            'status of a quote' => ['status_opvragen', ['soort' => 'offerte', 'nummer' => 'X'], 'offertes.inzien', $none, 'geen offertes bekijken'],
            'status of a work order' => ['status_opvragen', ['soort' => 'werkorder', 'nummer' => 'X'], 'werkorders.inzien', $none, 'geen werkorders bekijken'],
            'status of an invoice' => ['status_opvragen', ['soort' => 'factuur', 'nummer' => 'X'], 'facturen.inzien', $none, 'geen facturen bekijken'],
            'status of an order' => ['status_opvragen', ['soort' => 'bestelling', 'nummer' => 'X'], 'verkooporders.inzien', $none, 'geen webshopbestellingen bekijken'],
            'time sheet' => ['maak_rapport_excel', ['soort' => 'urenstaat'], 'werkorders.inzien', 'downloadLink', 'niet bekijken'],
            'open invoices' => ['maak_rapport_excel', ['soort' => 'openstaande_facturen'], 'facturen.inzien', 'downloadLink', 'niet bekijken'],
            'stock list' => ['maak_rapport_excel', ['soort' => 'voorraadlijst'], 'voorraad.inzien', 'downloadLink', 'niet bekijken'],
        ];
    }

    #[DataProvider('topics')]
    public function test_a_kind_of_notification_is_not_sent_without_its_right(string $topic, string $right): void
    {
        Queue::fake();
        $message = new PushMessage(PushTopic::from($topic), 'Titel', 'Tekst', '/', 'proef');
        // Purchasing is only for a beheerder; every other kind goes to someone with the rights that can be given.
        $with = Rights::isLocked($right) ? User::factory()->admin()->create() : User::factory()->staff()->create();
        $this->assertSame(1, app(Push::class)->notify([$this->phoneOf($with)->id], $message));
        Queue::assertPushed(SendWebPush::class, 1);

        foreach ([$right, 'mobiel.app'] as $missing) {
            $this->assertSame(0, app(Push::class)->notify([$this->phoneOf(User::factory()->staffWithout($missing)->create())->id], $message), $missing);
        }
        Queue::assertPushed(SendWebPush::class, 1);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function topics(): array
    {
        return self::pairs(self::TOPICS);
    }

    public function test_every_kind_of_notification_is_in_the_list(): void
    {
        $this->assertSame(array_map(static fn (PushTopic $topic): string => $topic->value, PushTopic::cases()), array_keys(self::TOPICS), 'A new kind needs a line in TOPICS.');
    }

    /**
     * @param  array<string, string>  $list
     * @return array<string, array{string, string}>
     */
    private static function pairs(array $list): array
    {
        $cases = [];
        foreach ($list as $place => $right) {
            $cases[$place] = [$place, $right];
        }

        return $cases;
    }

    /** One record of every kind the search box knows, all with the same word. */
    private function findable(): void
    {
        $row = ['tenant_id' => app(Tenancy::class)->id(), 'created_at' => now(), 'updated_at' => now()];
        $id = self::customer();
        $document = ['customer_id' => $id, 'customer' => '{}', 'customer_name' => self::WORD, 'vat_breakdown' => '[]'];
        DB::table('quotes')->insert([...$row, ...$document, 'id' => (string) Str::uuid(), 'number' => 'OF-1', 'quote_date' => now(), 'valid_until' => now(), 'status' => 'concept']);
        DB::table('invoices')->insert([...$row, ...$document, 'id' => (string) Str::uuid(), 'status' => 'concept', 'invoice_date' => now(), 'due_date' => now()]);
        DB::table('work_orders')->insert([...$row, 'id' => (string) Str::uuid(), 'number' => 'WO-1', 'customer_id' => $id, 'customer' => '{}', 'customer_name' => self::WORD, 'status' => 'gepland', 'data' => '{}']);
        DB::table('articles')->insert([...$row, 'id' => (string) Str::uuid(), 'code' => 'ART-1', 'name' => self::WORD]);
    }

    private static function customer(): string
    {
        $customer = new Customer;
        $customer->forceFill(['name' => self::WORD])->save();

        return $customer->id;
    }

    /**
     * @return list<string>
     */
    private function found(User $user): array
    {
        return array_values(array_filter((array) $this->actingAs($user)->getJson('/api/search?q='.self::WORD)->assertOk()->json('groups.*.key'), is_string(...)));
    }

    /**
     * @return list<string>
     */
    private function tools(User $user): array
    {
        return array_values(array_filter(array_column(app(ToolRegistry::class)->list($this->connection($user)), 'name'), is_string(...)));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function answer(User $user, string $tool, array $arguments = []): string
    {
        return (string) json_encode(app(ToolRegistry::class)->call($tool, $arguments, $this->connection($user)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** An AI app that got every permission of this user: only the rights decide. */
    private function connection(User $user): McpCall
    {
        return new McpCall($user, new ConnectorGrant((string) Str::uuid(), Scopes::keys()));
    }

    private function phoneOf(User $user): User
    {
        $keys = WebPushCrypto::newKeyPair();
        // The database takes the phone itself: someone without the right cannot register one, but may have had it before.
        DB::table('push_subscriptions')->insert(['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'user_id' => $user->id, 'endpoint_hash' => hash('sha256', $user->id),
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$user->id, 'p256dh' => WebPushCrypto::base64UrlEncode($keys['public']), 'auth' => WebPushCrypto::base64UrlEncode(random_bytes(16)), 'label' => 'Telefoon',
            'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }
}
