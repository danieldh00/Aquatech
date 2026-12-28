<script setup lang="ts">
// The aanbieding next to a lowered price (TAK-0013): the old price struck through and a badge. Consumers only.
import type { Promo } from '../model'
import { useShop } from '../context'
import { promoText } from '../format'

const props = defineProps<{ promo?: Promo | null }>()
const { layout } = useShop()
const promo = promoText(layout.shop, props.promo, true)
</script>

<template>
  <template v-if="promo">{{ ' ' }}<s class="price-old">{{ promo.old }}</s>{{ ' ' }}<span class="badge-promo">{{ promo.badge }}</span></template>
</template>
