<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Purchasing\PurchasingText;
use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The personal link of a supplier to enter tracking links (Melding: TAK-0650): `<app>/app/track#t=<token>`. The same pattern
 * as the link of a quote: 24 random bytes, only the SHA-256 is searched on, the token is kept encrypted so staff can copy
 * the link, and it travels behind the # and in a header, never in an address a server logs. It works for 90 days, for
 * one order, while that order is still to come.
 */
final class SupplierLinks
{
    public const string PATH = '/app/track';

    public const int DAYS = 90;

    private const array OPEN = [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED];

    public function __construct(private readonly Settings $settings, private readonly AuditLog $audit) {}

    /** The order behind a token; null for every token that does not work, whatever the reason. */
    public static function find(string $token): ?PurchaseOrder
    {
        if (preg_match('/^[A-Za-z0-9_-]{32}$/', $token) !== 1) {
            return null;
        }

        return PurchaseOrder::query()->where('supplier_link_hash', hash('sha256', $token))->where('supplier_link_expires_at', '>', now())
            ->whereNotNull('web_order_id')->whereIn('status', self::OPEN)->first();
    }

    /** The link for the order mail: the one that works already, now valid for 90 days again, or a new one. */
    public function forMail(PurchaseOrder $order): string
    {
        $token = self::token($order);
        if ($token === null || $order->supplier_link_expires_at?->isPast() !== false) {
            $token = self::give($order);
        } else {
            $order->forceFill(['supplier_link_expires_at' => now()->addDays(self::DAYS)])->save();
        }

        return $this->url($token);
    }

    public function renew(PurchaseOrder $order, string $actorId): PurchaseOrder
    {
        return $this->change($order, $actorId, 'purchasing.supplier_link_renewed', self::give(...));
    }

    public function withdraw(PurchaseOrder $order, string $actorId): PurchaseOrder
    {
        return $this->change($order, $actorId, 'purchasing.supplier_link_withdrawn', static function (PurchaseOrder $locked): void {
            $locked->forceFill(['supplier_link_hash' => null, 'supplier_link_sealed' => null, 'supplier_link_expires_at' => null])->save();
        });
    }

    /**
     * The link as staff sees it, or null without one that works.
     *
     * @return array{url: string, expires_at: string}|null
     */
    public function view(PurchaseOrder $order): ?array
    {
        $expires = $order->supplier_link_expires_at;
        if ($expires === null || $expires->isPast() || ! in_array($order->status, self::OPEN, true)) {
            return null;
        }
        $token = self::token($order);

        return $token === null ? null : ['url' => $this->url($token), 'expires_at' => $expires->toIso8601String()];
    }

    /** @param  callable(PurchaseOrder): mixed  $change */
    private function change(PurchaseOrder $order, string $actorId, string $event, callable $change): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $actorId, $event, $change): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->web_order_id === null) {
                throw new PurchasingConflict('not_customer_order', PurchasingText::get('customer_order.not_customer_order'));
            }
            if (! in_array($locked->status, self::OPEN, true)) {
                throw new PurchasingConflict('status', PurchasingText::get('parcel.link_only_ordered'));
            }
            $change($locked);
            $this->audit->record($event, $actorId, ['number' => $locked->number]);

            return $locked;
        });
    }

    private static function give(PurchaseOrder $order): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $order->forceFill(['supplier_link_hash' => hash('sha256', $token), 'supplier_link_sealed' => Crypt::encryptString($token), 'supplier_link_expires_at' => CarbonImmutable::now()->addDays(self::DAYS)])->save();

        return $token;
    }

    private static function token(PurchaseOrder $order): ?string
    {
        if ($order->supplier_link_sealed === null) {
            return null;
        }
        try {
            return Crypt::decryptString($order->supplier_link_sealed);
        } catch (Throwable) {
            return null;
        }
    }

    private function url(string $token): string
    {
        return $this->origin().self::PATH.'#t='.$token;
    }

    /** Scheme and host of the public address of the app (Beheer > Instellingen), else the app URL of the config. */
    public function origin(): string
    {
        $address = $this->settings->string('appPublicUrl');
        $parts = parse_url($address !== '' ? $address : config()->string('app.url'));
        $parts = is_array($parts) ? $parts : [];

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? 'localhost').(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
