<script setup lang="ts">
// A grid of product cards: the first four visible, the rest behind "Bekijk meer" (a details block, so without script).
import ProductCard from './ProductCard.vue'
import type { CardItem } from '../model'

const props = defineProps<{ products: CardItem[] }>()
/** How many cards are visible directly. */
const VISIBLE = 4
const first = props.products.slice(0, VISIBLE)
const rest = props.products.slice(VISIBLE)
</script>

<template>
  <div class="product-grid">
    <ProductCard v-for="product in first" :key="product.code" :product="product" />
  </div>
  <details v-if="rest.length" class="related-more"><summary class="button secondary">Bekijk meer ({{ rest.length }})</summary><div class="product-grid">
    <ProductCard v-for="product in rest" :key="product.code" :product="product" />
  </div></details>
</template>
