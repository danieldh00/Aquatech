<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Articles\Media\PdfCheck;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The customer's own packing slip of a dropshipping order (ADR 0093), as in the old shop (order-slips.js): one PDF per
 * order, at most 2 MB and 10 pages, stored encrypted. The shop rebuilds the PDF without annotations, actions and
 * metadata before it comes here; this class screens it again (PdfCheck plus links, automatic actions and forms) and
 * counts the pages it can see. The customer can replace or remove it while the order is new and the slip was not printed.
 */
final class OrderSlips
{
    public const int MAX_BYTES = 2 * 1024 * 1024;

    public const int MAX_PAGES = 10;

    /** Besides the active content PdfCheck refuses: links, automatic actions and forms that have no place on a slip. */
    private const array FORBIDDEN = ['/URI', '/AA', '/OpenAction', '/GoToR', '/GoToE', '/XFA', '/AcroForm'];

    /**
     * Null when the PDF may be stored; otherwise the reason (key in lang/nl/webshop.php). Only the object text is
     * searched (as PdfCheck does): bytes inside a compressed stream could spell a name by chance.
     */
    public static function problem(string $bytes): ?string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return 'slip_size';
        }
        $problem = PdfCheck::problem($bytes);
        if ($problem !== null) {
            return $problem === 'pdf_active' ? 'slip_active' : 'slip_invalid';
        }
        $text = self::withoutStreams($bytes);
        foreach (self::FORBIDDEN as $name) {
            if (preg_match('/'.preg_quote($name, '/').'(?![A-Za-z0-9])/', $text) === 1) {
                return 'slip_active';
            }
        }

        return self::pages($bytes) > self::MAX_PAGES ? 'slip_pages' : null;
    }

    /**
     * The number of pages that can be seen in the object text: the largest /Count of a page tree, otherwise the number
     * of page objects. Zero when the page tree sits in a compressed object stream (as the shop's rebuilt PDF has it);
     * then the count of the shop applies.
     */
    public static function pages(string $bytes): int
    {
        $text = self::withoutStreams($bytes);
        $count = 0;
        if (preg_match_all('#/Type\s*/Pages\b[^>]*?/Count\s+(\d+)|/Count\s+(\d+)[^>]*?/Type\s*/Pages\b#', $text, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $count = max($count, (int) (($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? 0)));
            }
        }

        return $count > 0 ? $count : (int) preg_match_all('#/Type\s*/Page(?![s])\b#', $text);
    }

    /** The PDF without the content between `stream` and `endstream`. */
    private static function withoutStreams(string $bytes): string
    {
        $text = '';
        $position = 0;
        while (($start = strpos($bytes, 'stream', $position)) !== false) {
            $text .= substr($bytes, $position, $start - $position);
            $end = strpos($bytes, 'endstream', $start + 6);
            if ($end === false) {
                return $text;
            }
            $position = $end + 9;
        }

        return $text.substr($bytes, $position);
    }

    /**
     * Stores or replaces the packing slip of a dropshipping order. `$declaredPages` is the count of the shop, which
     * rebuilt the PDF; it is used when the pages cannot be seen here.
     *
     * @throws OrderRefused
     */
    public function store(WebOrder $order, string $bytes, int $declaredPages): WebOrderSlip
    {
        self::guardOpen($order);
        $problem = self::problem($bytes);
        $pages = self::pages($bytes) ?: $declaredPages;
        if ($problem === null && ($pages < 1 || $pages > self::MAX_PAGES)) {
            $problem = $pages < 1 ? 'slip_invalid' : 'slip_pages';
        }
        if ($problem !== null) {
            throw new OrderRefused(422, $problem);
        }

        return DB::transaction(function () use ($order, $bytes, $pages): WebOrderSlip {
            $current = $this->lockedSlip($order->id);
            if ($current?->printed_at !== null) {
                throw new OrderRefused(409, 'slip_locked');
            }
            $slip = $current ?? new WebOrderSlip;
            $slip->forceFill([
                'web_order_id' => $order->id,
                'name' => 'Pakbon '.$order->number.'.pdf',
                'pages' => $pages,
                'size' => strlen($bytes),
                'content_hash' => hash('sha256', $bytes),
                'data' => Crypt::encryptString($bytes),
            ])->save();

            return $slip;
        });
    }

    /**
     * Removes the packing slip; false when there was none.
     *
     * @throws OrderRefused
     */
    public function remove(WebOrder $order): bool
    {
        self::guardOpen($order);

        return DB::transaction(function () use ($order): bool {
            $current = $this->lockedSlip($order->id);
            if ($current === null) {
                return false;
            }
            if ($current->printed_at !== null) {
                throw new OrderRefused(409, 'slip_locked');
            }
            $current->delete();

            return true;
        });
    }

    /**
     * The packing slip as stored: name and PDF, or null without one.
     *
     * @return array{name: string, bytes: string}|null
     */
    public function read(string $orderId): ?array
    {
        $slip = WebOrderSlip::query()->select(['id', 'name', 'data'])->where('web_order_id', $orderId)->first();

        return $slip === null ? null : ['name' => $slip->name, 'bytes' => Crypt::decryptString($slip->data)];
    }

    /**
     * The PDF for a parcel: marks the slip as printed the first time (from then on the customer can no longer change
     * it). Null without a slip.
     */
    public function forParcel(string $orderId): ?string
    {
        $slip = WebOrderSlip::query()->select(['id', 'data', 'printed_at'])->where('web_order_id', $orderId)->first();
        if ($slip === null) {
            return null;
        }
        if ($slip->printed_at === null) {
            WebOrderSlip::query()->whereKey($slip->id)->whereNull('printed_at')->update(['printed_at' => now(), 'updated_at' => now()]);
        }

        return Crypt::decryptString($slip->data);
    }

    /**
     * @throws OrderRefused
     */
    private static function guardOpen(WebOrder $order): void
    {
        if (! $order->dropshipping) {
            throw new OrderRefused(409, 'not_dropshipping');
        }
        if ($order->status !== WebOrder::NEW) {
            throw new OrderRefused(409, 'slip_locked');
        }
    }

    private function lockedSlip(string $orderId): ?WebOrderSlip
    {
        return WebOrderSlip::query()->select(['id', 'web_order_id', 'printed_at'])->where('web_order_id', $orderId)->lockForUpdate()->first();
    }
}
