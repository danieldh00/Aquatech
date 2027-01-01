<?php

use App\Domains\AiConnector\OAuthGrant;
use App\Domains\Articles\Bulk\ArticleCostChanges;
use App\Domains\Articles\Media\PendingDocuments;
use App\Domains\Audit\Retention;
use App\Domains\Backups\DriveCheck;
use App\Domains\Backups\Jobs\CheckDriveJob;
use App\Domains\Backups\Jobs\SyncDriveJob;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Mail\InquiryMailbox;
use App\Domains\Inquiries\Mail\Jobs\ReadInquiryMailJob;
use App\Domains\Invoices\GuestRetention;
use App\Domains\Invoices\Payments\Jobs\ReconcileInvoicePaymentsJob;
use App\Domains\Invoices\Reminders\PaymentReminders;
use App\Domains\Monitoring\ErrorRetention;
use App\Domains\Monitoring\Health\HealthLog;
use App\Domains\Monitoring\Health\SchedulerHeartbeat;
use App\Domains\Monitoring\Monitor;
use App\Domains\Orderpick\ShippingLabels;
use App\Domains\Planner\Drawing\DrawingSubmissions;
use App\Domains\Planner\Drawing\GuestDrawingData;
use App\Domains\Purchasing\AutoProposals;
use App\Domains\Purchasing\Parcels\FollowParcelsJob;
use App\Domains\Purchasing\PriceListImport;
use App\Domains\Purchasing\Shipments\Transport\Go\Jobs\PollGoStatusJob;
use App\Domains\Push\AttentionPush;
use App\Domains\Quotes\FollowUp\QuoteFollowUps;
use App\Domains\Quotes\Instalments\InstalmentRound;
use App\Domains\ServiceRequests\Season\SeasonReminders;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\Stock\PhaseOut;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Insights\SearchMisses;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\Orders\Jobs\ExpireUnpaidOrdersJob;
use App\Domains\Webshop\Orders\OrderPaymentReminders;
use App\Domains\Webshop\Orders\OrderReservations;
use App\Domains\Webshop\Orders\ShipmentMails;
use App\Domains\Webshop\Refunds\Jobs\ReconcileRefundsJob;
use App\Domains\Webshop\StockAlerts\StockAlerts;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Website\Clarity\ClarityUpdate;
use App\Domains\Website\SearchConsole\SearchConsoleUpdate;
use App\Support\ApiToken\ExpiredCacheFiles;
use App\Support\Database\ExpiredCacheRows;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The release the app runs, for the status of the fixed server command (servertaken.sh; Melding: TAK-0314).
Artisan::command('health:version', function () {
    $this->line(ShopModelSource::version());
})->purpose('Print the release version the app runs');

// Bewaking (ADR 0116): every 5 minutes the checks that are due, then the heartbeat. The first two minutes after the
// start of the scheduler container only the heartbeat goes out. Defined FIRST on purpose (Melding: TAK-0311): the
// scheduler runs the due rounds of one minute one after the other in this order, so a slow hourly round below can
// never delay the checks and the heartbeat. Keep it the first schedule (ScheduleOrderTest).
Schedule::call(fn () => app(Monitor::class)->runRound())
    ->everyFiveMinutes()->name('bewaking')->withoutOverlapping(10);

// Health API (Melding: TAK-0314): the scheduler's heartbeat every minute (GET /health reads its age), right after
// Bewaking so a slow round below never makes it look stale; the urgent log store keeps 30 days or 5,000 entries.
Schedule::call(fn () => app(SchedulerHeartbeat::class)->beat())->everyMinute()->name('health-hartslag');
Schedule::call(fn () => app(HealthLog::class)->prune())->hourly()->name('health-logs-opruimen')->withoutOverlapping(30);

// Expired files of the file cache (rate-limit counters of the health and pull API): Laravel only removes one when the
// same key is read again, so calls from many addresses would slowly fill the storage volume (Melding: TAK-0335).
Schedule::call(fn () => app(ExpiredCacheFiles::class)->prune())
    ->hourly()->name('cachebestanden-opruimen')->withoutOverlapping(30);
// The same for the kept pages of the website (ADR 0196).
Schedule::call(fn () => new ExpiredCacheFiles(config()->string('cache.stores.website.path'))->prune())
    ->hourly()->name('websitepaginas-opruimen')->withoutOverlapping(30);

// Figures of aquatechservice.nl, only on the Hub that shows it (Melding: TAK-0635).
Schedule::call(fn () => app(SearchConsoleUpdate::class)->run())->everyFifteenMinutes()->name('website-google-bijwerken')->withoutOverlapping(30);
Schedule::call(fn () => app(ClarityUpdate::class)->run())->everyFifteenMinutes()->name('website-clarity-bijwerken')->withoutOverlapping(30);

// Expired rows of the database cache (AI reports, saved answers, mail previews, counters; Melding: TAK-0527).
Schedule::call(fn () => app(ExpiredCacheRows::class)->prune())
    ->hourly()->name('cacheregels-opruimen')->withoutOverlapping(30);

// The known value the restore test opens with the app key from the vault (Melding: TAK-0539): before the nightly dump.
Schedule::command('back-ups:sleutelproef')->dailyAt('01:15')->timezone('Europe/Amsterdam')->withoutOverlapping(10);

// Expired shop sessions (ADR 0048, ADR 0060): once a day, at night (Europe/Amsterdam).
Schedule::call(fn () => app(ShopSessions::class)->prune())
    ->name('webshop:sessies-opruimen')
    ->dailyAt('03:40')
    ->timezone('Europe/Amsterdam')
    ->withoutOverlapping();

// Retention of the shop insight counters: search terms after 90 days, funnel days after 400 days.
Schedule::call(function (): void {
    app(SearchMisses::class)->prune();
    app(ShopFunnel::class)->prune();
})->name('webshop-inzichten-opruimen')->dailyAt('03:45')->timezone('Europe/Amsterdam')->withoutOverlapping();

/*
 * Background rounds of the new stack. The `scheduler` container runs `schedule:work` (ops/compose.yaml). Each round is
 * named so it never overlaps with itself. A round that calls an outside service (Mollie, GO!, Drive) is a job on the
 * queue for long work or a command in the background, never a closure here: closures run one after the other, so a slow
 * service would hold up the rest (Melding: TAK-0337, ScheduleOrderTest). Only Bewaking calls out itself: it also has to
 * report that the queue stands still. Nothing here needs a command from the beheerder.
 */
Schedule::job(new ExpireUnpaidOrdersJob)
    ->hourly()->name('webshop-onbetaald-vervallen')->withoutOverlapping(30);

Schedule::call(fn () => app(OrderReservations::class)->release())
    ->everyFiveMinutes()->name('webshop-voorraad-vrijgeven')->withoutOverlapping(10);

Schedule::call(fn () => app(OrderPaymentReminders::class)->send())
    ->everyTenMinutes()->name('webshop-betalingsherinnering')->withoutOverlapping(10);

// The version log of Nieuws follows the release notes file in the image: a new version shows up within the hour.
Schedule::command('nieuws:versies-bijwerken')->hourly()->name('nieuws-versies-bijwerken')->withoutOverlapping(10);

// Only while the part "Mail mij als het weer op voorraad is" is on (Beheer > Modules); waiting alerts stay until it is on again.
Schedule::call(fn () => app(Modules::class)->isOn('webshop-voorraadmelding') ? app(StockAlerts::class)->send() : 0)
    ->everyFifteenMinutes()->name('webshop-voorraadmelding')->withoutOverlapping(15);

Schedule::job(new ReconcileRefundsJob)
    ->everyFifteenMinutes()->name('webshop-terugbetalingen-afstemmen')->withoutOverlapping(15);

Schedule::call(fn () => app(ShipmentMails::class)->send())
    ->everyFiveMinutes()->name('webshop-verzendmails')->withoutOverlapping(10);

Schedule::call(fn () => app(ShippingLabels::class)->sweepParked())
    ->hourly()->name('orderpick-labels-opruimen')->withoutOverlapping(30);

// Visma eAccounting (ADR 0051): send waiting invoices when automatic sending is on.
// In the background: a long Visma round must not hold up the other rounds of the scheduler (Melding: TAK-0190).
// The lock ends after 30 minutes, so a round that was killed halfway does not stop the sending for a day.
Schedule::command('visma:sync')->everyTenMinutes()->runInBackground()->withoutOverlapping(30);

// Drawings submitted without an account that nobody handled within 60 days (ADR 0078, AVG).
Schedule::call(fn () => app(DrawingSubmissions::class)->pruneStale())
    ->dailyAt('03:50')->timezone('Europe/Amsterdam')->name('planner-tekeningen-opruimen')->withoutOverlapping(30);

// Handled drawings of visitors without a customer card are anonymised after guestOrderRetentionDays, like their orders. Melding: TAK-0531.
Schedule::call(fn () => app(GuestDrawingData::class)->applyRetention(app(Settings::class)->int('guestOrderRetentionDays')))
    ->dailyAt('03:55')->timezone('Europe/Amsterdam')->name('bewaartermijn-gasttekeningen')->withoutOverlapping(30);

// Aanvragen that were closed twelve months ago (ADR 0191).
Schedule::call(fn () => app(Inquiries::class)->prune())
    ->dailyAt('03:50')->timezone('Europe/Amsterdam')->name('bewaartermijn-aanvragen')->withoutOverlapping(30);

// The mailboxes of the aanvragen (ADR 0193). Does nothing until they are linked, and never on a test server.
Schedule::job(new ReadInquiryMailJob)
    ->everyTwoMinutes()->name('aanvragen-postvakken')->when(fn (): bool => InquiryMailbox::configured());

// Payment reminders and dunning letters (ADR 0053): every hour, the round decides itself what is due.
Schedule::call(fn () => app(PaymentReminders::class)->run())
    ->hourly()->name('facturen-betalingsherinneringen')->withoutOverlapping(60);

// Payment moments of accepted quotes (ADR 0176): every hour, after the general reminders: what is due now, and the reminder of
// an instalment that is not paid.
Schedule::call(function (): void {
    app(InstalmentRound::class)->run();
    app(PaymentReminders::class)->instalments();
})->hourly()->name('offertes-betaalmomenten')->withoutOverlapping(60);

// Invoice payments the webhook never reported (TAK-0124): every hour Mollie is asked about the last 7 days, so a
// payment started in the old app around the cutover, or a webhook that got lost, still marks the invoice paid.
Schedule::job(new ReconcileInvoicePaymentsJob)
    ->hourly()->name('facturen-betalingen-afstemmen')->withoutOverlapping(60);

// Quote follow-up (ADR 0133): every hour, the round decides itself which sent quotes without an answer are due.
Schedule::call(fn () => app(QuoteFollowUps::class)->run())
    ->hourly()->name('offertes-opvolging')->withoutOverlapping(60);

// Seizoensherinneringen (ADR 0102): every hour, the round decides itself which reminder is due and for whom.
Schedule::call(fn () => app(SeasonReminders::class)->run())
    ->hourly()->name('portaal-seizoensherinneringen')->withoutOverlapping(60);
// Back-ups (ADR 0115): copy new server dumps to Google Drive (only when connected and switched on) and, on the chosen
// day and time, check the newest copy on Drive against the dump on the server.
// Both run as a job on the queue for long work (Melding: TAK-0190), so a long upload or download never holds up the
// other rounds of the scheduler (Bewaking, heartbeat); the jobs are unique, so a slow round is never queued twice.
Schedule::job(new SyncDriveJob('automatisch'))
    ->hourly()->name('backups-drive-kopie')->withoutOverlapping(10);

Schedule::call(function (): void {
    if (app(DriveCheck::class)->due()) {
        CheckDriveJob::dispatch('schema');
    }
})->everyFifteenMinutes()->name('backups-drive-controle')->withoutOverlapping(10);

// Retention of error lines (ADR 0117): failed background jobs and resolved incidents after logErrorRetentionDays.
Schedule::call(fn () => app(ErrorRetention::class)->prune())
    ->dailyAt('03:55')->timezone('Europe/Amsterdam')->name('foutregels-opruimen')->withoutOverlapping(30);

// Prices from supplier price lists with an effective date (ADR 0127): every hour the prices that are due take effect.
Schedule::call(fn () => app(PriceListImport::class)->applyDueChanges())
    ->hourly()->name('inkoop-prijswijzigingen')->withoutOverlapping(60);

// Ship tracking (TAK-0088): every hour the vessels of open shipments are looked up in the free aisstream.io feed
// (listening at most 8 minutes, in the background so the scheduler is not held up); nothing happens without a key and the switch in Beheer > Koppelingen.
Schedule::command('inkoop:schepen-volgen')
    ->hourly()->name('inkoop-scheepsvolging')->runInBackground()->withoutOverlapping(15);

// GO! Express status (TAK-0035): every hour registered transport orders ask GO! for their last status; a sales
// shipment follows (track link, onderweg, afgeleverd with the customer mail of that moment). Nothing without the link.
Schedule::job(new PollGoStatusJob)
    ->hourly()->name('transport-go-status')->withoutOverlapping(30);

// Track & trace of supplier deliveries (Melding: TAK-0649): every hour the parcels on their way are looked up at the
// carrier itself. DHL outside the Netherlands needs the key in Beheer > Koppelingen.
Schedule::job(new FollowParcelsJob)
    ->hourlyAt(20)->name('inkoop-pakketten-volgen')->withoutOverlapping(30);

// Purchase prices from a bulk change with an effective date (TAK-0092): every hour the prices that are due take effect.
Schedule::call(fn () => app(ArticleCostChanges::class)->applyDue())
    ->hourly()->name('artikelen-inkoopprijswijzigingen')->withoutOverlapping(60);

// Automatic purchase proposals (module "Automatische bestelvoorstellen", as in the old app): every hour the concept
// proposals per preferred supplier follow the purchase proposal. Never placed without approval.
Schedule::call(fn () => app(Modules::class)->isOn('bestelvoorstellen-automatisch') ? app(AutoProposals::class)->refresh(null) : null)
    ->hourly()->name('inkoop-bestelvoorstellen')->withoutOverlapping(60);

// Articles that are phased out (Melding: TAK-0589) go to the archive or come back right after a booking or an order; this run
// catches what that missed, such as an order that was cancelled in another way.
Schedule::call(fn () => app(PhaseOut::class)->settle())
    ->everyFifteenMinutes()->name('artikelen-uitlopend')->withoutOverlapping(10);

// PDFs from before they were visible by default, once (Melding: TAK-0644); with an empty list this is one short query.
Schedule::call(function (): void {
    app(PendingDocuments::class)->publish();
})
    ->everyMinute()->name('artikel-pdfs-zichtbaar')->withoutOverlapping(10);

// Push notifications (Melding: TAK-0146): new items of "Aandacht nodig" (purchasing) go to the phones every 5 minutes.
Schedule::call(fn () => app(AttentionPush::class)->run())
    ->everyFiveMinutes()->name('push-aandacht')->withoutOverlapping(10);

// Retention of personal data in logs (AVG, as the hourly upkeep of the old app): IP addresses after ipRetentionDays,
// audit log entries and AI usage after auditRetentionDays.
Schedule::call(fn () => app(Retention::class)->apply())
    ->dailyAt('03:35')->timezone('Europe/Amsterdam')->name('bewaartermijnen')->withoutOverlapping(30);

// Shipped or cancelled orders of webshop guests (no customer card) are anonymised after guestOrderRetentionDays; final
// invoices stay (fiscal retention). Melding: TAK-0334.
Schedule::call(fn () => app(GuestRetention::class)->run(app(Settings::class)->int('guestOrderRetentionDays')))
    ->dailyAt('03:40')->timezone('Europe/Amsterdam')->name('bewaartermijn-gastbestellingen')->withoutOverlapping(30);

// Ended AI-connector consents and unused codes (OAuthGrant::prunable; named here, because model:prune by itself only
// looks in app/Models) and expired invitation and password links (each broker has its own table).
Schedule::command('model:prune', ['--model' => [OAuthGrant::class]])->dailyAt('03:30')->timezone('Europe/Amsterdam')->withoutOverlapping(30);
Schedule::command('auth:clear-resets users')->dailyAt('03:30')->timezone('Europe/Amsterdam')->withoutOverlapping(30);
Schedule::command('auth:clear-resets invitations')->dailyAt('03:30')->timezone('Europe/Amsterdam')->withoutOverlapping(30);
