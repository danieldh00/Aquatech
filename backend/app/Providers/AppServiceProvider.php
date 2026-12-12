<?php

namespace App\Providers;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\GraphTransport;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One organisation per application instance (ADR 0011); scoped so tests and workers start clean.
        $this->app->scoped(Tenancy::class);

        // One token per worker process, kept in memory (see GraphTokenProvider).
        $this->app->singleton(GraphTokenProvider::class, static fn (): GraphTokenProvider => new GraphTokenProvider(
            config()->string('services.microsoft_graph.tenant_id'),
            config()->string('services.microsoft_graph.client_id'),
            config()->string('services.microsoft_graph.client_secret'),
        ));
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading (N+1), silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Behind Cloudflare Tunnel and the web container: trust only the configured proxies, so the
        // client IP used for rate limiting comes from X-Forwarded-For as set by the web container.
        TrustProxies::at(self::trustedProxies(config()->array('app.trusted_proxies')));

        // Mailer `graph` (ADR 0019): Microsoft Graph sendMail as the configured sender mailbox.
        Mail::extend('graph', fn (): GraphTransport => new GraphTransport(
            $this->app->make(GraphTokenProvider::class),
            config()->string('mail.from.address'),
        ));

        // The SPA signs in with the session cookie only (ADR 0013); there are no Sanctum API tokens (no table
        // personal_access_tokens). Without this an `Authorization: Bearer` header made auth:sanctum query that table
        // and answer 500. The AI connection has its own bearer tokens (AuthenticateConnectorToken, ADR 0025).
        Sanctum::getAccessTokenFromRequestUsing(static fn (): ?string => null);
    }

    /**
     * Laravel only treats the string '*' as "trust the calling proxy"; an array ['*'] would be read as
     * a literal IP and trust nothing. The container sets TRUSTED_PROXIES='*' (PHP-FPM is reachable
     * from the web container only).
     *
     * @param  array<array-key, mixed>  $proxies
     * @return string|list<string>
     */
    public static function trustedProxies(array $proxies): string|array
    {
        $proxies = array_values(array_map(trim(...), array_filter($proxies, is_string(...))));

        return $proxies === ['*'] || $proxies === ['**'] ? $proxies[0] : $proxies;
    }
}
