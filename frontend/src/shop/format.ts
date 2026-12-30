// Formatting helpers of the shop pages: the same texts as storefront-pages.js in the old storefront (ADR 0154).
// Only formatting and choosing between amounts the view model gives; never a calculation of money (ADR 0016).
import type { Promo, ShopFlags, ShopItem } from './model'

/**
 * An amount in Dutch notation: € 1.234,50.
 * @param amount The amount.
 * @returns The formatted price.
 */
export function formatPrice(amount: number): string {
  return `€ ${amount.toLocaleString('nl-NL', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

/**
 * A file size as short text (1,2 MB or 340 kB).
 * @param bytes The size in bytes.
 * @returns The size in kB or MB.
 */
export function formatFileSize(bytes: number): string {
  const size = Number.isFinite(bytes) ? bytes : 0
  return size >= 1024 * 1024
    ? `${(size / 1024 / 1024).toLocaleString('nl-NL', { maximumFractionDigits: 1 })} MB`
    : `${String(Math.max(1, Math.round(size / 1024)))} kB`
}

/**
 * The phone number as a tel: link (06 becomes +316).
 * @param phone The number as shown.
 * @returns The link, or empty text without digits.
 */
export function phoneLink(phone: string): string {
  const digits = phone.replace(/[^\d+]/g, '')
  if (!/\d/.test(digits)) return ''
  if (digits.startsWith('00')) return `tel:+${digits.slice(2)}`
  return `tel:${digits.startsWith('0') ? `+31${digits.slice(1)}` : digits}`
}

/**
 * The address of a shop file (CSS, image) with the version, so a browser never uses an old file from its cache.
 * @param root Relative path to the shop start page.
 * @param version The version of the shop.
 * @param name File name under assets/.
 * @returns The address.
 */
export function assetUrl(root: string, version: string, name: string): string {
  return `${root}assets/${name}?v=${version}`
}

/**
 * The address of a product image: an own image ('own:<id>') comes from the shop itself, otherwise the https address.
 * @param root Relative path to the shop start page.
 * @param image The catalog value.
 * @param size The small picture for a card or the medium one for the product page (own images only).
 * @returns The address.
 */
export function productImageSrc(root: string, image: string, size: 'miniatuur' | 'middel'): string {
  return image.startsWith('own:') ? `${root}artikelfoto/${image.slice(4)}/${size}` : image
}

/**
 * The price the visitor sees: the business price for a business customer, incl. or excl. VAT by choice.
 * @param shop The flags of the visitor.
 * @param item A product or subartikel.
 * @returns The price to show.
 */
export function shownPrice(shop: ShopFlags, item: ShopItem): number {
  if (shop.business) return shop.exclVat ? item.priceBusiness : item.priceBusinessIncl
  return shop.exclVat ? item.priceExcl : item.priceIncl
}

/**
 * The stock text of an item.
 * @param inStock Whether the item can be ordered.
 * @param quantity The number that can be ordered, or null when unknown.
 * @returns The text.
 */
export function stockText(inStock: boolean, quantity: number | null = null): string {
  if (!inStock) return 'Niet op voorraad'
  return quantity !== null && quantity >= 1 ? `${String(quantity)} op voorraad` : 'Op voorraad'
}

/**
 * The aanbieding a private customer sees next to a lowered price (TAK-0013): the old price and the badge, with the last day.
 * @param shop The flags of the visitor.
 * @param promo The aanbieding of the item.
 * @param withSaving Whether the badge also names the amount saved.
 * @returns The two texts, or null when there is no aanbieding to show.
 */
export function promoText(shop: ShopFlags, promo: Promo | null | undefined, withSaving = false): { old: string; badge: string } | null {
  if (shop.business || !promo || !(promo.percent >= 1)) return null
  const saving = withSaving ? ` (${formatPrice(shop.exclVat ? promo.saveExcl : promo.saveIncl)})` : ''
  const until = promo.until ? ` t/m ${new Date(promo.until).toLocaleDateString('nl-NL', { day: 'numeric', month: 'short', timeZone: 'UTC' })}` : ''
  return { old: formatPrice(shop.exclVat ? promo.regularExcl : promo.regularIncl), badge: `Aanbieding -${String(promo.percent)}%${saving}${until}` }
}
