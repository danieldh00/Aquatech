<script setup lang="ts">
// The product page of the shop (ADR 0154, Melding: TAK-0151): image, name, choice of subartikel and packaging, stock,
// price, cart, trust strip, description, related items and knowledge base articles. Draws the view model of the old
// storefront 1-op-1; everything that is decided (prices, stock, packaging) comes resolved in the model.
import OrderForm from '../components/OrderForm.vue'
import ProductDetails from '../components/ProductDetails.vue'
import ProductPhotos from '../components/ProductPhotos.vue'
import PromoNote from '../components/PromoNote.vue'
import ReadMore from '../components/ReadMore.vue'
import RelatedSections from '../components/RelatedSections.vue'
import ShopCrumbs from '../components/ShopCrumbs.vue'
import ShopLayout from '../components/ShopLayout.vue'
import StockAlertForm from '../components/StockAlertForm.vue'
import LeadTime from '../components/LeadTime.vue'
import TrustStrip from '../components/TrustStrip.vue'
import type { ProductPageModel } from '../model'
import { provideShop } from '../context'
import { formatPrice, productImageSrc, shownPrice, stockText } from '../format'

const props = defineProps<{
  model: ProductPageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const page = props.model
const root = `${props.rootPrefix ?? ''}${page.root}`
provideShop({ layout: page.layout, root })
const shop = page.layout.shop
const { product, shown, pack, chosen, ownStock } = page
const inStock = pack ? pack.inStock : shown.inStock
const available = ownStock ? ownStock.available : inStock
const stockLine = ownStock ? ownStock.text : stockText(inStock, pack ? null : page.stockQty)
const unitText = pack ? `${pack.name} (${String(pack.factor)} ${product.unit})` : product.unit
const vatWord = shop.exclVat ? 'excl.' : 'incl.'
// The packaging hrefs from the model are relative to the real address: the prefix keeps them right on the /test/ page.
const hrefOf = (href: string): string => `${props.rootPrefix ?? ''}${href}`
</script>

<template>
  <ShopLayout>
    <ShopCrumbs :group="page.group" :category="{ slug: product.categorySlug, name: product.categoryName }" :current="page.shownName" />
    <article class="product-detail">
      <ProductPhotos v-if="page.images" :images="page.images" :name="product.name" :root="root" />
      <div v-else class="product-image large"><img v-if="page.image" :src="productImageSrc(root, page.image, 'middel')" :alt="product.name" width="1100" height="1100" fetchpriority="high"><span v-else class="no-image" aria-hidden="true"></span></div>
      <div class="product-info">
        <h1>{{ page.shownName }}</h1>
        <form v-if="chosen" class="sub-item-pick" method="get" action="">
          <label>{{ product.attributeName }} <span class="sub-item-count">({{ page.subItems.length }} subartikelen)</span><select name="v" data-autosubmit><option v-for="subItem in page.subItems" :key="subItem.code" :value="subItem.code" :selected="subItem.code === chosen.code">{{ subItem.label }}</option></select></label>
          <button class="button secondary sub-item-go" type="submit">Kies</button>
        </form>
        <p class="sku">Artikelnummer: {{ shown.code }}{{ chosen && chosen.meta ? ` | ${chosen.meta}` : '' }}</p>
        <p v-if="page.layout.can.stock && shown.itemId" class="product-edit"><a class="button secondary" :href="`${root}app/artikelen/artikel/${encodeURIComponent(shown.itemId)}`" title="Dit artikel bewerken in het beheer">Bewerken in beheer</a></p>
        <form v-if="page.packagings.length" class="sub-item-pick" method="get" action="">
          <input v-if="chosen" type="hidden" name="v" :value="chosen.code">
          <label>Verpakking<select name="p" data-autosubmit><option value="" :data-href="hrefOf(page.unitHref)">Per {{ product.unit }} – {{ formatPrice(shownPrice(shop, shown)) }}</option><option v-for="packaging in page.packagings" :key="packaging.packCode" :value="packaging.packCode" :data-href="hrefOf(packaging.href)" :selected="pack !== null && packaging.packCode === pack.packCode" :disabled="packaging.staffOnly">{{ packaging.name }} ({{ packaging.factor }} {{ product.unit }}) – {{ formatPrice(packaging.price) }}</option></select></label>
          <button class="button secondary sub-item-go" type="submit">Kies</button>
        </form>
        <p :class="`stock ${available ? 'in' : 'out'}`"><LeadTime :text="stockLine" /></p>
        <p class="price">{{ formatPrice(pack ? pack.price : shownPrice(shop, shown)) }}<PromoNote v-if="!pack" :promo="shown.promo" /> <small>{{ vatWord }} {{ shown.vatRate }}% btw · per {{ unitText }}<template v-if="shop.business && shop.exclVat"><br><span class="price-incl">incl. btw {{ formatPrice(pack ? pack.priceIncl : shown.priceBusinessIncl) }}</span></template></small></p>
        <p v-if="page.packNote" class="pack-note">{{ page.packNote.per }}<template v-if="page.packNote.benefit"> <span class="pack-benefit">{{ page.packNote.benefit }}</span></template></p>
        <p v-if="page.leadText" class="lead-time"><LeadTime :text="page.leadText" /></p>
        <p v-if="page.deliveryNote" class="delivery-note note">Bezorging: {{ page.deliveryNote }}</p>
        <OrderForm v-if="shop.ordering" :code="pack ? pack.cartCode : shown.code" :in-stock="inStock" form-class="product-order" :item="page.viewedItem" />
        <template v-else><button class="button" type="button" disabled>In winkelwagen</button>
        <p class="note">Online bestellen volgt binnenkort.</p></template>
        <StockAlertForm v-if="page.stockAlert && !inStock" :code="shown.code" :status="page.stockAlert.status" />
        <p v-if="product.articleGroupSlug" class="note"><a :href="`${root}product/${product.articleGroupSlug}/?v=${encodeURIComponent(shown.code)}`">Alle uitvoeringen van {{ product.parentName }}</a></p>
        <TrustStrip :free-from="page.trust.freeFrom" :online="page.trust.online" />
      </div>
    </article>
    <ProductDetails :details="page.details" />
    <RelatedSections v-if="page.related" :related="page.related" />
    <ReadMore :articles="page.readMore" />
  </ShopLayout>
</template>
