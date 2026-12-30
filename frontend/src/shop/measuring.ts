// Which services for measuring and advertising the shop has on (Melding: TAK-0596). An ID is only there when its module is on.
import type { ShopFlags } from './model'

/**
 * Whether the page carries events for Google (Google Analytics, Google Ads or Tag Manager).
 * @param shop The flags of this visitor.
 * @returns true when at least one of them is on.
 */
export function sendsEvents(shop: ShopFlags): boolean {
  return Boolean(shop.analytics || shop.ads || shop.tagManager)
}

/**
 * Whether the shop has anything that needs consent: then the banner and "Cookie-instellingen" are there.
 * @param shop The flags of this visitor.
 * @returns true when a measuring or advertising service is on.
 */
export function asksConsent(shop: ShopFlags): boolean {
  return Boolean(shop.clarity) || sendsEvents(shop)
}
