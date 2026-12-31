<?php

namespace App\Providers;

use App\Domains\Auth\LegacyAwareHashManager;
use App\Domains\CustomerNotes\CustomerNotePersonData;
use App\Domains\Inquiries\GuestInquiryData;
use App\Domains\Inquiries\InquiryPersonData;
use App\Domains\Invoices\GuestInvoiceData;
use App\Domains\Invoices\InvoicePersonData;
use App\Domains\Klanten\PersonData\GuestDataSource;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\GraphTransport;
use App\Domains\Mail\MailAccount;
use App\Domains\Mail\MailerSwitch;
use App\Domains\Planner\Drawing\GuestDrawingData;
use App\Domains\Planner\PlanPersonData;
use App\Domains\PriceAgreements\PriceAgreementPersonData;
use App\Domains\Quotes\QuotePersonData;
use App\Domains\ServiceRequests\ServiceRequestPersonData;
use App\Domains\Webshop\GuestOrderData;
use App\Domains\Webshop\WebshopPersonData;
use App\Domains\WorkOrders\GuestWorkOrderData;
use App\Domains\WorkOrders\WorkOrderPersonData;
use App\Support\Database\MomentConnection;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\TenantDatabaseSession;
use App\Support\TestStand;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Hashing\HashManager;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use PDO;
use Psr\Log\LoggerInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One organisation per application instance (ADR 0011); scoped so tests and workers start clean.
        $this->app->scoped(Tenancy::class);

        // One token per worker process, kept in memory (see GraphTokenProvider).
        $this->app->singleton(GraphTokenProvider::class);

        // Moments go to the database with their offset, whatever the time zone of the database server (Melding: TAK-0414).
        Connection::resolverFor('pgsql', static fn (PDO|Closure $pdo, string $database, string $prefix, array $config): MomentConnection => new MomentConnection($pdo, $database, $prefix, $config));

        // Accounts taken over from the old app keep their password (ADR 0085): its scrypt hash is checked until the
        // first sign-in, which replaces it with a hash of this app.
        $this->app->extend('hash', static fn (HashManager $manager, Application $app): HashManager => new LegacyAwareHashManager($app));

        // Every domain that holds personal data of a customer joins the access export and erasure (AVG, Melding: TAK-0188).
        $this->app->tag([
            QuotePersonData::class, WorkOrderPersonData::class, ServiceRequestPersonData::class, PlanPersonData::class,
            WebshopPersonData::class, InvoicePersonData::class, CustomerNotePersonData::class, PriceAgreementPersonData::class, InquiryPersonData::class,
        ], PersonDataSource::TAG);
        // Guests without a customer card are found by e-mail address (Melding: TAK-0334).
        // In this order: invoices are also found through their work order and work orders through their order, by the e-mail
        // address that the next one erases.
        $this->app->tag([GuestInvoiceData::class, GuestWorkOrderData::class, GuestOrderData::class, GuestDrawingData::class, GuestInquiryData::class], GuestDataSource::TAG);
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading (N+1), silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Behind Cloudflare Tunnel and the web container: trust only the configured proxies, so the
        // client IP used for rate limiting comes from X-Forwarded-For as set by the web container.
        TrustProxies::at(self::trustedProxies(config()->array('app.trusted_proxies')));
        // Only the client address and the scheme come from the proxy (nginx overwrites both). Host, port and prefix
        // always come from the request itself: a forged X-Forwarded-Host/-Port/-Prefix never changes generated URLs
        // such as password and invitation links (Melding: TAK-0189).
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        // Mailer `graph` (ADR 0019): Microsoft Graph sendMail as the configured sender mailbox.
        Mail::extend('graph', fn (): GraphTransport => new GraphTransport(
            $this->app->make(GraphTokenProvider::class),
            new MailAccount,
        ));

        // Mailer `log`: still the real mail when the Graph settings are complete (see MailerSwitch).
        Mail::extend('log', fn (): MailerSwitch => new MailerSwitch(
            new MailAccount,
            $this->app->make(GraphTokenProvider::class),
            $this->app->make(LoggerInterface::class),
        ));

        TestStand::register();

        // The SPA signs in with the session cookie only (ADR 0013); there are no Sanctum API tokens (no table
        // personal_access_tokens). Without this an `Authorization: Bearer` header made auth:sanctum query that table
        // and answer 500. The AI connection has its own bearer tokens (AuthenticateConnectorToken, ADR 0025).
        Sanctum::getAccessTokenFromRequestUsing(static fn (): ?string => null);

        // Row-level security per organisation (ADR 0162): every database connection says which organisation it is for.
        Event::listen(ConnectionEstablished::class, [TenantDatabaseSession::class, 'established']);
        Event::listen(TransactionRolledBack::class, [TenantDatabaseSession::class, 'rolledBack']);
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
