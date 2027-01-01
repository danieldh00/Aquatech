<script setup lang="ts">
// The card of a product in a list: image, name, (for an artikelgroep) the choice of subartikel, price, stock and the
// cart form. Without script the visitor chooses with Kies; with subartikelen.js the code, price and stock switch directly.
import OrderForm from './OrderForm.vue'
import SpecHelp from './SpecHelp.vue'
import VatLabel from './VatLabel.vue'
import type { CardItem, ShopItem } from '../model'
import { useShop } from '../context'
import { isLeadTime, leadHelp, unbrokenRange } from '../lead-time'
import { useId } from 'vue'
import { formatPrice, productImageSrc, promoText, shownPrice } from '../format'

const props = defineProps<{ product: CardItem }>()
const { layout, root } = useShop()
const subItems = props.product.subItems ?? []
const selected: ShopItem = subItems.find((subItem) => subItem.inStock) ?? subItems[0] ?? props.product
const slug = props.product.slug ?? ''
const hrefOf = (subItem: ShopItem | null): string => `${root}product/${slug}/${subItem ? `?v=${encodeURIComponent(subItem.code)}` : ''}`
const href = hrefOf(subItems.length ? selected : (props.product.variantCode ? props.product : null))
const businessExcl = layout.shop.business && layout.shop.exclVat
// The Verpakking choice (list pages only; an article with subartikelen has none).
const stockOf = (item: ShopItem): { text: string; state: string } => item.stockLabel ?? { text: item.inStock ? 'Op voorraad' : 'Niet op voorraad', state: item.inStock ? 'in' : 'out' }
// The aanbieding of the shown article; subartikelen.js switches it with the choice, so the line is there when any choice has one.
const promoOf = (item: ShopItem): { old: string; badge: string } | null => promoText(layout.shop, item.promo)
const promo = promoOf(selected)
const hasPromo = promo !== null || subItems.some((subItem) => promoOf(subItem) !== null)
const packagings = subItems.length ? [] : (props.product.packagings ?? [])
// The "?" is there when any choice has a lead time; subartikelen.js hides it with a choice without one.
const hasLead = [selected, ...subItems].some((item) => isLeadTime(stockOf(item).text)) || packagings.some((packaging) => isLeadTime(packaging.stockLabel ?? ''))
const helpId = `uitleg-levertijd-${useId()}`
</script>

<template>
  <article class="product-card" :data-sub-item-row="subItems.length ? '' : undefined" :data-pack-row="packagings.length ? '' : undefined">
    <a class="product-image" :href="href" data-sub-item-link tabindex="-1" aria-hidden="true"><img v-if="product.image" :src="productImageSrc(root, product.image, 'miniatuur')" alt="" width="480" height="480" loading="lazy"><span v-else class="no-image" aria-hidden="true"></span></a>
    <a class="product-name" :href="href" data-sub-item-link :title="product.name">{{ product.name }}</a>
    <template v-if="subItems.length"><form class="sub-item-pick" method="get" :action="`${root}product/${slug}/`">
      <label>{{ product.attributeName }}<select name="v" data-sub-item-select><option v-for="subItem in subItems" :key="subItem.code" :value="subItem.code" :data-code="subItem.code" :data-meta="subItem.meta ?? ''" :data-price="formatPrice(shownPrice(layout.shop, subItem))" :data-price-incl="businessExcl ? formatPrice(subItem.priceBusinessIncl) : undefined" :data-stock="subItem.inStock ? 'in' : 'out'" :data-stock-label="unbrokenRange(stockOf(subItem).text)" :data-stock-state="stockOf(subItem).state" :data-promo-old="promoOf(subItem)?.old" :data-promo-badge="promoOf(subItem)?.badge" :data-value="String(shownPrice(layout.shop, subItem))" :data-label="subItem.label ?? ''" :data-href="hrefOf(subItem)" :selected="subItem === selected">{{ subItem.label }}</option></select></label>
      <span class="sub-item-count">{{ subItems.length }} subartikelen</span>
      <button class="button secondary sub-item-go" type="submit">Kies</button>
    </form>
    <p class="sub-item-meta">Artikelnr.: <span data-sub-item-code>{{ selected.code }}</span><span data-sub-item-meta>{{ selected.meta ? ` | ${selected.meta}` : '' }}</span></p></template>
    <form v-else-if="packagings.length" class="sub-item-pick" method="get" :action="`${root}product/${slug}/`">
    <label>Verpakking<select name="p" data-pack-select><option value="" :data-code="product.code" :data-price="formatPrice(shownPrice(layout.shop, product))" :data-stock="product.inStock ? 'in' : 'out'" :data-stock-label="unbrokenRange(stockOf(product).text)" :data-stock-state="stockOf(product).state" selected>Per {{ product.unit }} – {{ formatPrice(shownPrice(layout.shop, product)) }}</option><option v-for="packaging in packagings" :key="packaging.packCode" :value="packaging.packCode" :data-code="packaging.cartCode" :data-price="formatPrice(packaging.price)" :data-per="packaging.note.per" :data-benefit="packaging.note.benefit" :data-stock="packaging.inStock ? 'in' : 'out'" :data-stock-label="packaging.stockLabel && unbrokenRange(packaging.stockLabel)" :disabled="packaging.staffOnly">{{ packaging.name }} ({{ packaging.factor }} {{ product.unit }}) – {{ formatPrice(packaging.price) }}</option></select></label>
    <button class="button secondary sub-item-go" type="submit">Kies</button>
  </form>
    <p v-else class="card-sku">Artikelnr. {{ product.code }}</p>
    <p :class="`stock ${stockOf(selected).state}`" data-sub-item-stock><template v-if="hasLead"><span data-stock-text>{{ unbrokenRange(stockOf(selected).text) }}</span><span class="stock-help" data-stock-help :hidden="!isLeadTime(stockOf(selected).text)"><SpecHelp :id="helpId" name="de levertijd" :text="leadHelp(layout)" /></span></template><template v-else>{{ stockOf(selected).text }}</template></p>
    <div class="product-foot">
      <p class="product-price"><strong data-sub-item-price data-pack-price>{{ formatPrice(shownPrice(layout.shop, selected)) }}</strong> <small><VatLabel :item="selected" /></small></p>
      <p v-if="hasPromo" class="product-promo" data-promo :hidden="promo === null"><s class="price-old" data-promo-old>{{ promo?.old }}</s>{{ ' ' }}<span class="badge-promo" data-promo-badge>{{ promo?.badge }}</span></p>
      <p v-if="packagings.length" class="pack-note" data-pack-note hidden><span data-pack-per></span> <span class="pack-benefit" data-pack-benefit></span></p>
      <OrderForm :code="selected.code" :in-stock="selected.inStock" form-class="card-order" :item="product.analyticsItem" />
    </div>
  </article>
</template>
