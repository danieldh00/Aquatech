<script setup lang="ts">
// The aanbieding next to a lowered price (TAK-0013): the old price struck through and a badge. Consumers only.
import type { Promo } from '../model'
import { useShop } from '../context'
import { formatPrice } from '../format'

const props = defineProps<{ promo?: Promo | null }>()
const { layout } = useShop()
const promo = !layout.shop.business && props.promo && props.promo.percent >= 1 ? props.promo : null
const excl = layout.shop.exclVat
</script>

<template>
  <template v-if="promo">{{ ' ' }}<s class="price-old">{{ formatPrice(excl ? promo.regularExcl : promo.regularIncl) }}</s>{{ ' ' }}<span class="badge-promo">Aanbieding -{{ promo.percent }}% ({{ formatPrice(excl ? promo.saveExcl : promo.saveIncl) }})</span></template>
</template>
