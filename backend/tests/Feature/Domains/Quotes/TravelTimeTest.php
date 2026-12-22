<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Adres\Route\RouteSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Travel time and distance by road for a quote, and its connection in Beheer (Melding: TAK-0364). */
final class TravelTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_settings_need_the_right_and_never_return_the_key(): void
    {
        $this->getJson('/api/admin/route-service')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('offertes.volledig')->create());
        $this->getJson('/api/admin/route-service')->assertForbidden();
        $this->putJson('/api/admin/route-service', ['enabled' => true])->assertForbidden();
        $this->postJson('/api/admin/route-service/test')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/route-service', [])->assertUnprocessable();
        $this->putJson('/api/admin/route-service', ['enabled' => true, 'api_key' => "geheim\n1"])->assertUnprocessable();
        $this->putJson('/api/admin/route-service', ['enabled' => true, 'api_key' => 'geheim-1'])->assertOk()
            ->assertExactJson(['route' => ['enabled' => true, 'api_key_set' => true, 'ready' => true]]);
        $this->putJson('/api/admin/route-service', ['enabled' => false])->assertOk()->assertJsonPath('route.api_key_set', true)->assertJsonPath('route.ready', false);
        $this->assertSame('geheim-1', app(RouteSettings::class)->apiKey());
        $this->assertStringNotContainsString('geheim-1', (string) json_encode([DB::table('settings')->get()->all(), DB::table('audit_log')->get()->all()]));
    }

    public function test_the_route_is_there_and_back_and_only_the_address_leaves_the_server(): void
    {
        $this->postJson('/api/quotes/travel-time', ['address' => 'x'])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('klanten')->create());
        $this->postJson('/api/quotes/travel-time', ['address' => 'x'])->assertForbidden();

        app(RouteSettings::class)->save(true, 'geheim-1');
        $this->fakeServices();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/quotes/travel-time', [])->assertUnprocessable();
        $address = "Jan Jansen\nAmersfoortseweg 5\n3811 AB Amersfoort";
        $expected = ['travel' => ['km_hundredths' => 8_420, 'minutes_hundredths' => 7_000], 'message' => ''];
        $this->postJson('/api/quotes/travel-time', ['address' => $address])->assertOk()->assertExactJson($expected);
        $this->postJson('/api/quotes/travel-time', ['address' => $address])->assertOk()->assertExactJson($expected);

        // Without a postcode the last line may be a name: nothing leaves the server.
        $this->postJson('/api/quotes/travel-time', ['address' => "Dorpsstraat 1, Ede\nt.a.v. Jan Jansen"])->assertOk()->assertJsonPath('travel', null);

        Http::assertSentCount(3);
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'Jansen'));
        Http::assertSent(static fn (Request $request): bool => str_starts_with($request->url(), 'https://api.heigit.org/')
            && $request->hasHeader('Authorization', 'geheim-1') && str_contains($request->url(), '5.387'));
    }

    public function test_without_a_route_the_answer_says_why(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Http::fake();
        $this->postJson('/api/quotes/travel-time', ['address' => 'Amersfoort'])->assertOk()->assertJsonPath('travel', null)
            ->assertJsonPath('message', 'De kaartdienst staat niet aan. Vul afstand en reistijd zelf in.');
        Http::assertNothingSent();

        app(RouteSettings::class)->save(true, 'fout');
        $this->fakeServices(401);
        $this->postJson('/api/quotes/travel-time', ['address' => 'Amersfoort'])->assertOk()->assertJsonPath('message', 'De kaartdienst weigerde de sleutel.');
        $this->postJson('/api/admin/route-service/test')->assertOk()->assertExactJson(['ok' => false, 'message' => 'De kaartdienst weigerde de sleutel.']);
    }

    private function fakeServices(int $status = 200): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'api.pdok.nl/*' => static fn (Request $request) => Http::response(['response' => ['docs' => [
                ['centroide_ll' => str_contains($request->url(), 'Nunspeet') ? 'POINT(5.7849 52.3758)' : 'POINT(5.387 52.155)'],
            ]]]),
            'api.heigit.org/*' => Http::response(['features' => [['properties' => ['summary' => ['distance' => 42_100.0, 'duration' => 2_100.0]]]]], $status),
        ]);
    }
}
