<script setup lang="ts">
// A small product line (photo, name, price) in the columns of the home page (productRow in the old storefront).
import PromoNote from './PromoNote.vue'
import type { HomeRow } from '../model'
import { useShop } from '../context'
import { formatPrice, productImageSrc, shownPrice } from '../format'

const props = defineProps<{ product: HomeRow }>()
const { layout, root } = useShop()
const shop = layout.shop
const from = (props.product.subItems?.length ?? 0) > 1
</script>

<template>
  <a class="product-row" :href="`${root}product/${product.slug}/`"><span class="product-image"><img :src="productImageSrc(root, product.image ?? '', 'miniatuur')" alt="" width="480" height="480" loading="lazy"></span><span class="product-row-text"><span class="product-name" :title="product.name">{{ product.name }}</span><span class="product-price">{{ from ? 'Vanaf ' : '' }}{{ formatPrice(shownPrice(shop, product)) }}<template v-if="shop.business || shop.exclVat">{{ ' ' }}<small class="price-vat">{{ shop.exclVat ? 'excl.' : 'incl.' }} btw</small></template><template v-if="shop.business && shop.exclVat">{{ ' ' }}<small class="price-incl">(incl. btw {{ formatPrice(product.priceBusinessIncl) }})</small></template><PromoNote :promo="product.promo" /></span><span v-if="(product.subItems?.length ?? 0) > 1" class="sub-item-badge">{{ product.subItems?.length }} subartikelen</span><span :class="`stock ${product.stockLabel.state}`">{{ product.stockLabel.text }}</span></span></a>
</template>
