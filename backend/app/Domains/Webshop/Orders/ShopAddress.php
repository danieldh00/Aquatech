<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Settings\Settings;

/**
 * Addresses that leave the app for the payment provider, always built from the web address of the shop in the
 * settings (`shopPublicUrl`), never from input or the Host header (ADR 0046): the page the visitor returns to and
 * the webhook. The API lives at /api/ on the same host as the shop.
 */
final class ShopAddress
{
    public const string SETTING = 'shopPublicUrl';

    public function __construct(private readonly Settings $settings) {}

    /** The shop address with a trailing slash, or null when it is not set. */
    public function base(): ?string
    {
        $base = $this->settings->string(self::SETTING);

        return $base === '' ? null : $base;
    }

    /** The order page of the shop the provider sends the visitor back to (same path as the old shop). */
    public function orderPage(WebOrder $order): ?string
    {
        $base = $this->base();

        return $base === null ? null : $base.'bestelling/'.$order->id.'/?betaald=1';
    }

    /** The public webhook of the order: /api/ on the host of the shop. */
    public function webhook(WebOrder $order): ?string
    {
        $base = $this->base();
        if ($base === null) {
            return null;
        }
        $parts = parse_url($base);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$parts['scheme']}://{$parts['host']}{$port}/api/public/webshop/payments/{$order->id}";
    }
}
