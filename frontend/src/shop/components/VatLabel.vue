<script setup lang="ts">
// The label behind a card price: incl. or excl. btw, with for a business customer the small line with the price incl. btw.
import type { ShopItem } from '../model'
import { useShop } from '../context'
import { formatPrice } from '../format'

defineProps<{ item: ShopItem }>()
const { layout } = useShop()
</script>

<template>
  <template v-if="!layout.shop.exclVat">incl. btw</template>
  <template v-else-if="!layout.shop.business">excl. btw</template>
  <template v-else>excl. btw<br><small class="price-incl" data-sub-item-incl>incl. btw {{ formatPrice(item.priceBusinessIncl) }}</small></template>
</template>
