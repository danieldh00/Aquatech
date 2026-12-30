<?php

namespace App\Support;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Address;

/**
 * A server with a copy of production where people test everything (ADR 0185, `TESTSTAND=aan`): a mail that somebody
 * sends with a button really goes out, everything the system sends by itself stays in the log, and no real payment
 * is touched. Off everywhere else.
 */
final class TestStand
{
    /**
     * The buttons that send mail. Anything not in this list is held, so a new automatic mail is held without anyone
     * thinking of it; a new send button has to be added here.
     */
    public const array SEND_BUTTONS = [
        'customers.invite', 'dashboard.tasks.mail', 'invoices.send', 'mail.layout.test', 'mail.test', 'monitoring.test', 'news.store',
        'purchasing.orders.send', 'purchasing.transport-orders.send', 'quotes.send', 'team.users.app-invite', 'team.users.invite',
        'team.users.store', 'webshop.orders.confirmation', 'webshop.sales-shipments.transport-orders.store',
        'webshop.transport-orders.convert', 'workorders.send',
    ];

    /** Laravel carries the hidden context along with a queued mail, and empties it for a job that has none. */
    private const string BY_BUTTON = 'mail_by_button';

    /** The class of the mail being sent, for the log. */
    private const string KIND = 'mail_kind';

    public static function on(): bool
    {
        return config()->boolean('app.test_stand.on');
    }

    public static function register(): void
    {
        if (! self::on()) {
            return;
        }
        Event::listen(RouteMatched::class, static function (RouteMatched $event): void {
            Context::addHidden(self::BY_BUTTON, in_array($event->route->getName(), self::SEND_BUTTONS, true));
        });
        Event::listen(MessageSending::class, static function (MessageSending $event): void {
            $mailable = $event->data['__laravel_mailable'] ?? null;
            Context::addHidden(self::KIND, is_string($mailable) ? class_basename($mailable) : 'onbekend');
        });
        Http::globalRequestMiddleware(self::refuseRealPayments(...));
    }

    /** Whether this mail may leave: sent with a button, or only to the test address of this server. */
    public static function maySend(Envelope $envelope): bool
    {
        if (! self::on()) {
            return false;
        }
        if (Context::getHidden(self::BY_BUTTON) === true) {
            return true;
        }
        $own = strtolower(trim(config()->string('app.test_stand.mail_to')));
        $others = array_filter($envelope->getRecipients(), static fn (Address $to): bool => strtolower($to->getAddress()) !== $own);
        if ($others === []) {
            return true;
        }
        // Never the address or the subject: those can name a customer.
        Log::info('Teststand: automatische mail tegengehouden.', ['soort' => Context::getHidden(self::KIND)]);

        return false;
    }

    /** Mollie has one address for test and real; only the key tells them apart. */
    private static function refuseRealPayments(RequestInterface $request): RequestInterface
    {
        if ($request->getUri()->getHost() === 'api.mollie.com' && ! str_starts_with($request->getHeaderLine('Authorization'), 'Bearer test_')) {
            Log::warning('Teststand: Mollie overgeslagen, want er staat geen testsleutel (test_...) in de instellingen.');

            throw new ConnectException('Test stand: only a Mollie test key may be used here.', $request);
        }

        return $request;
    }
}
