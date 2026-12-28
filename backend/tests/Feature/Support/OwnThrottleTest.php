<?php

namespace Tests\Feature\Support;

use App\Domains\Articles\Article;
use App\Models\User;
use App\Support\Http\OwnThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A limit without a name counts per route: reading never uses up the uploads or the other screens (Melding: TAK-0527).
 */
final class OwnThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_reading_does_not_use_up_the_limit_of_uploads_and_other_screens(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = new Article;
        $article->forceFill(['code' => 'PE-25', 'name' => 'Buis', 'unit' => 'st', 'vat_rate' => 21])->save();
        for ($i = 0; $i < 65; $i++) {
            $this->getJson("/api/articles/{$article->id}")->assertOk();
        }

        // The upload itself is refused for its input, not for the number of requests.
        $this->putJson("/api/articles/{$article->id}/image/thumb")->assertUnprocessable();
        $this->getJson('/api/customers')->assertOk();
        $this->getJson('/api/me')->assertOk();
    }

    public function test_a_route_keeps_its_own_limit_and_a_name_is_still_shared(): void
    {
        Route::middleware('throttle:2,1')->get('/_test/een/{id}', static fn (): string => 'ok');
        Route::middleware('throttle:2,1')->get('/_test/twee', static fn (): string => 'ok');
        Route::middleware('throttle:2,1,samen')->get('/_test/drie', static fn (): string => 'ok');
        Route::middleware('throttle:2,1,samen')->get('/_test/vier', static fn (): string => 'ok');

        $this->get('/_test/een/1')->assertOk();
        $this->get('/_test/een/2')->assertOk();
        $this->get('/_test/een/3')->assertStatus(429)->assertHeader('Retry-After');
        $this->get('/_test/twee')->assertOk();
        $this->get('/_test/drie')->assertOk();
        $this->get('/_test/vier')->assertOk();
        $this->get('/_test/drie')->assertStatus(429);
    }

    public function test_no_route_uses_the_shared_counter_of_laravel(): void
    {
        $shared = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $this->assertInstanceOf(RoutingRoute::class, $route);
            foreach (Route::gatherRouteMiddleware($route) as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, ThrottleRequests::class.':') && substr_count($middleware, ',') === 1) {
                    $shared[] = $route->uri();
                }
            }
        }
        $this->assertSame([], $shared, 'use the alias `throttle`, which gives a limit without a name its own counter ('.OwnThrottle::class.')');
    }
}
