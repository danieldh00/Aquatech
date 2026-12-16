<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Quotes\Pdf\QuotePdf;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteData;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Buyer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mijn account > Offertes (TAK-0044): a signed-in business customer sees the own quotes (a request from the shop that is still
 * a concept reads "Aangevraagd"), opens one and accepts it with "Akkoord, bestellen", optionally with another
 * delivery address and a project note for the order. The customer comes from the shop session, never from the request; a quote of
 * someone else is 404. The acceptance is the normal one (QuoteFlow), so the order at the quote prices follows by itself.
 */
final class ShopQuoteController
{
    public function __construct(
        private readonly ShopCustomers $customers,
        private readonly CustomerDirectory $directory,
        private readonly QuoteBook $book,
        private readonly QuoteFlow $flow,
        private readonly Modules $modules,
        private readonly InvoiceSettings $invoiceSettings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        [, $customerId] = $this->context($request);
        $quotes = Quote::query()->select(['id', 'number', 'status', 'source', 'title', 'reference', 'quote_date', 'valid_until', 'excl_cents', 'acceptance', 'updated_at'])
            ->where('customer_id', $customerId)->whereNull('deleted_at')
            ->where(static fn ($match) => $match->where('status', '<>', Quote::DRAFT)->orWhere('source', Quote::SOURCE_WEBSHOP))
            ->orderByDesc('quote_date')->orderByDesc('number')->limit(200)->get();

        return $this->answer(['data' => $quotes->map(fn (Quote $quote): array => [
            'id' => $quote->id, 'number' => $quote->number, 'title' => $quote->title, 'reference' => $quote->reference,
            'status' => self::statusOf($quote), 'quote_date' => $quote->quote_date->toDateString(), 'valid_until' => $quote->valid_until->toDateString(),
            'excl_cents' => $quote->excl_cents,
        ])->all()]);
    }

    public function show(Request $request, string $quote): JsonResponse
    {
        $found = $this->own($request, $quote);

        return $this->answer(['quote' => [...QuoteData::public($found, $this->company()), 'shop_status' => self::statusOf($found)]]);
    }

    /**
     * The quote as PDF (TAK-0044). Returned as JSON with the file in base64: the shop server calls this API with a JSON-only client
     * and turns the answer into the download itself.
     */
    public function pdf(Request $request, string $quote, QuotePdf $pdf): JsonResponse
    {
        $found = $this->own($request, $quote);

        return $this->answer(['file_name' => QuotePdf::fileName($found), 'pdf_base64' => base64_encode($pdf->render($found))]);
    }

    public function accept(AcceptShopQuoteRequest $request, string $quote): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->own($request, $quote);
        $address = $request->text('delivery_address');
        $note = $request->text('project_note');
        // A QuoteRefused renders itself (409 answered/expired/changed).
        $done = $this->flow->respond($found, [
            'answer' => Quote::ACCEPTED, 'name' => $user->name, 'terms' => true, 'signature' => null, 'options' => [], 'reason' => null,
            'version' => $request->string('version')->toString(),
        ], [
            'ip' => (string) $request->ip(), 'user_agent' => (string) $request->userAgent(), 'via' => 'webshop', 'user_id' => $user->id,
            'extra' => ['order_address' => $address, 'order_note' => $note],
        ]);

        return $this->answer(['quote' => [...QuoteData::public($done, $this->company()), 'shop_status' => self::statusOf($done)]]);
    }

    /**
     * The status as the customer reads it: Aangevraagd (a request still being checked), Ontvangen (sent, open), Geaccepteerd,
     * Verlopen (sent, past its date) or Afgewezen.
     */
    public static function statusOf(Quote $quote): string
    {
        return match (true) {
            $quote->status === Quote::DRAFT => 'aangevraagd',
            $quote->status === Quote::ACCEPTED => 'geaccepteerd',
            $quote->status === Quote::REJECTED => 'afgewezen',
            $quote->isExpired() => 'verlopen',
            default => 'ontvangen',
        };
    }

    /** A non-draft quote of this customer with its lines, or a 404. */
    private function own(Request $request, string $id): Quote
    {
        [, $customerId] = $this->context($request);
        $found = Quote::query()->select(['id'])->where('customer_id', $customerId)->where('status', '<>', Quote::DRAFT)->whereNull('deleted_at')->whereKey($id)->first();
        abort_if($found === null, 404);

        return $this->book->fresh($found->id);
    }

    private function user(Request $request): User
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * The signed-in account and its customer id. Only a business customer qualifies, and only while the shop quote module is on.
     *
     * @return array{0: User, 1: string}
     */
    private function context(Request $request): array
    {
        $user = $this->user($request);
        abort_unless($this->modules->isOn('webshop-offerte'), 404);
        $customer = $this->customers->ofUser($user->id);
        $profile = $customer === null ? null : $this->directory->pricingProfile($customer['id']);
        $buyer = $profile === null ? null : Buyer::fromProfile($profile);
        if ($customer === null || $buyer === null || ! $buyer->isBusiness()) {
            abort(403, __('webshop.project_lists_business_only'));
        }

        return [$user, $customer['id']];
    }

    /**
     * The company as the quote shows it.
     *
     * @return array<string, string|null>
     */
    private function company(): array
    {
        $profile = $this->invoiceSettings->profile();
        $company = [];
        foreach (['name' => 'company_name', 'address' => 'address', 'email' => 'email', 'phone' => 'phone', 'website' => 'website', 'kvk' => 'kvk', 'vat_number' => 'vat_number', 'iban' => 'iban'] as $key => $field) {
            $company[$key] = $profile[$field] !== '' ? $profile[$field] : null;
        }

        return $company;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function answer(array $body): JsonResponse
    {
        return new JsonResponse($body, 200, ['Cache-Control' => 'no-store']);
    }
}
