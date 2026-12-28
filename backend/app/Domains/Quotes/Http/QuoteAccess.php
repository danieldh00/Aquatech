<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Quotes\FollowUp\QuoteFollowUps;
use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteData;
use App\Domains\Quotes\QuoteLink;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Who may see which quote, and the full answer of one quote. Without the right `offertes.alle` a staff member only
 * sees the quotes they own; another quote is "not found" (404), never "forbidden", so its existence does not leak.
 */
final class QuoteAccess
{
    public function __construct(private readonly QuoteBook $book, private readonly QuoteInvoices $invoices, private readonly QuoteLink $link, private readonly CustomerDirectory $customers, private readonly InstalmentPlans $plans, private readonly QuoteFollowUps $followUps) {}

    public static function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new NotFoundHttpException;
        }

        return $user;
    }

    public static function seesAll(User $user): bool
    {
        return $user->hasRight('offertes.alle');
    }

    /** Refuses (404) a quote of someone else for a staff member without `offertes.alle`. */
    public static function check(Request $request, Quote $quote): User
    {
        $user = self::user($request);
        if (! self::seesAll($user) && $quote->owner_id !== $user->id) {
            throw new NotFoundHttpException;
        }

        return $user;
    }

    /**
     * The owners of quotes by id (only id and name).
     *
     * @param  list<string>  $ids
     * @return array<string, array{id: string, name: string}>
     */
    public static function owners(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $owners = [];
        foreach (User::query()->select(['id', 'name'])->whereIn('id', $ids)->get() as $owner) {
            $owners[$owner->id] = ['id' => $owner->id, 'name' => $owner->name];
        }

        return $owners;
    }

    /**
     * The whole quote as the screen gets it. The customer link is a bearer link: it shows every amount and can accept or
     * decline the quote, so only a user with `offertes.versturen` (who makes and sends it) gets its address.
     *
     * @return array<string, mixed>
     */
    public function payload(string $id, User $user): array
    {
        $quote = $this->book->fresh($id);
        $owner = $quote->owner_id === null ? null : (self::owners([$quote->owner_id])[$quote->owner_id] ?? null);

        return [
            ...QuoteData::full($quote, $owner, $this->invoices->forQuote($quote->id), $user->hasRight('offertes.versturen') ? $this->link->url($quote) : null, $this->plans->view($quote)),
            'draft_version' => $this->book->draftVersion($quote),
            'follow_up' => $this->followUps->view($quote),
            // The choice "Btw verlegd" stays on the screen, also while it is off (Melding: TAK-0434).
            'reverse_charge_allowed' => $this->customers->reverseChargeAllowed($quote->customer_id),
        ];
    }

    /** Whether an invoice (also a credited or draft one) hangs on the quote. */
    public function hasInvoice(Quote $quote): bool
    {
        return $this->invoices->quotesWithInvoice([$quote->id]) !== [];
    }
}
