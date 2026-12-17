<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\OrderSlips;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderSlip;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Support\Pdf\PdfRebuild;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The customer's own packing slip of a dropshipping order, uploaded on the order page (POST /bestelling/{id}/pakbon
 * with the PDF as body), handled by Laravel instead of the old storefront (Melding: TAK-0181). Same order of checks,
 * statuses and JSON messages as the storefront (storefront.js slipGate + upload, api-order-slips.js). The PDF is
 * rebuilt from its pages (PdfRebuild, the counterpart of inspectSlip) and then stored by OrderSlips, which screens it
 * again. At most two rebuilds run at once; a third gets "busy" with Retry-After, as in the storefront.
 */
final class PackingSlipFormController
{
    /** Uploads per visitor per hour, and per account and order per minute (slipLimiter and slipOrderLimiter). */
    public const int MAX_PER_HOUR = 30;

    public const int MAX_PER_ORDER_MINUTE = 10;

    /** At most this many rebuilds at the same time (MAX_PARALLEL_INSPECTIONS in order-slips.js). */
    private const int PARALLEL = 2;

    /** The storefront's texts for the refusal codes of storing (REFUSALS in api-order-slips.js). */
    private const array REFUSALS = [
        'not_dropshipping' => 'Dit is geen dropshippingbestelling.',
        'slip_locked' => 'Deze bestelling is al in behandeling of de pakbon is al afgedrukt; de pakbon kan niet meer worden gewijzigd.',
        'slip_size' => 'De pakbon is te groot (hoogstens 2 MB).',
        'slip_invalid' => 'Deze PDF kan niet worden verwerkt.',
        'slip_active' => 'De pakbon bevat onderdelen die niet zijn toegestaan (scripts, links of bijlagen). Sla hem opnieuw op als gewone PDF.',
        'slip_pages' => "De pakbon heeft te veel pagina's (hoogstens 10).",
        'order_not_found' => 'Bestelling niet gevonden.',
    ];

    /**
     * Checks, rebuilds and stores the packing slip.
     *
     * @param  Request  $request  The upload (Content-Type application/pdf).
     * @param  string  $id  The order id from the address.
     * @return JsonResponse {ok, pages}, or {message} with the status of the refusal.
     */
    public function __invoke(Request $request, string $id): JsonResponse
    {
        $visitor = app(ShopVisitor::class);
        if (ProfilePageController::crossSite($request)) {
            return self::answer('Verzoek van een andere site geweigerd.', 403);
        }
        if (! $visitor->orderingOn()) {
            return self::answer('Bestellen is niet beschikbaar.', 404);
        }
        $user = $visitor->user($request);
        if ($user === null) {
            return self::answer('Log opnieuw in om de pakbon te uploaden.', 401);
        }
        if (AccountLimit::exceeded('shop-slip:'.ShopFormInput::clientKey((string) $request->ip()), self::MAX_PER_HOUR, 3600)) {
            return self::answer('Te veel uploads vanaf dit adres. Probeer het later opnieuw.', 429);
        }
        // The key holds the account, so someone else who knows the order number cannot use up the owner's limit.
        if (AccountLimit::exceeded('shop-slip-order:'.$user->id.':'.mb_substr($id, 0, 64), self::MAX_PER_ORDER_MINUTE, 60)) {
            return self::answer('Je hebt net al een pakbon voor deze bestelling geüpload. Wacht een minuut en probeer het opnieuw.', 429);
        }
        $isPdf = str_starts_with(strtolower((string) $request->headers->get('Content-Type', '')), 'application/pdf');
        $bytes = '';
        if ($isPdf) {
            if ((int) $request->headers->get('Content-Length', '0') > OrderSlips::MAX_BYTES) {
                return self::answer('De pakbon is te groot (hoogstens 2 MB).', 413);
            }
            $bytes = (string) stream_get_contents($request->getContent(true), OrderSlips::MAX_BYTES + 1);
            if (strlen($bytes) > OrderSlips::MAX_BYTES) {
                return self::answer('De pakbon is te groot (hoogstens 2 MB).', 413);
            }
        }
        $access = $visitor->orderAccess($request, $id);
        $order = $access === null || $access['guest'] ? null : $access['order'];
        if ($order === null) {
            return self::answer('Bestelling niet gevonden.', 404);
        }
        if (! $order->dropshipping) {
            return self::answer('Dit is geen dropshippingbestelling.', 409);
        }
        if ($order->status !== WebOrder::NEW || self::printed($order)) {
            return self::answer(self::REFUSALS['slip_locked'], 409);
        }
        if ($bytes === '') {
            return self::answer('Stuur een PDF-bestand (application/pdf).', 415);
        }
        $checked = self::rebuild($bytes);
        if ($checked === null) {
            return self::answer('Er worden op dit moment al PDF-bestanden gecontroleerd. Probeer het over een paar tellen opnieuw.', 429, ['Retry-After' => '10']);
        }
        if (! isset($checked['bytes'], $checked['pages'])) {
            return self::answer($checked['error'] ?? PdfRebuild::UNUSABLE, 400);
        }
        try {
            app(OrderSlips::class)->store($order, $checked['bytes'], $checked['pages']);
        } catch (OrderRefused $refused) {
            if (! isset(self::REFUSALS[$refused->reason])) {
                throw $refused;
            }

            return self::answer(self::REFUSALS[$refused->reason], $refused->status === 422 ? 400 : $refused->status);
        }
        app(AuditLog::class)->record('webshop.slip_uploaded', $user->id, ['order' => $order->number]);

        return new JsonResponse(['ok' => true, 'pages' => $checked['pages']], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Rebuilds the PDF in one of the free places; null when both are taken.
     *
     * @return array{bytes?: string, pages?: int, error?: string}|null
     */
    private static function rebuild(string $bytes): ?array
    {
        $lock = null;
        for ($slot = 0; $slot < self::PARALLEL && $lock === null; $slot++) {
            $candidate = Cache::lock('shop-pdf-rebuild:'.$slot, 30);
            $lock = $candidate->get() ? $candidate : null;
        }
        if (! $lock instanceof Lock) {
            return null;
        }
        try {
            return PdfRebuild::check($bytes, OrderSlips::MAX_BYTES, OrderSlips::MAX_PAGES, 'De pakbon');
        } finally {
            $lock->release();
        }
    }

    /** Whether the packing slip of the order was printed already (then the customer cannot change it). */
    private static function printed(WebOrder $order): bool
    {
        return WebOrderSlip::query()->where('web_order_id', $order->id)->whereNotNull('printed_at')->exists();
    }

    /**
     * A JSON message as the storefront answers it, never kept by a cache.
     *
     * @param  array<string, string>  $headers
     */
    private static function answer(string $message, int $status, array $headers = []): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status, ['Cache-Control' => 'no-store', ...$headers]);
    }
}
