<script setup lang="ts">
// The end of a landing or place page: the linked products and the articles about the same subject.
import ProductCard from './ProductCard.vue'
import type { CmsPageContent } from '../model'
import { useShop } from '../context'

defineProps<{ page: Extract<CmsPageContent, { kind: 'landing' | 'place' }> }>()
const { root } = useShop()
</script>

<template>
  <section v-if="page.products.length" class="cms-products"><h2>Populaire producten</h2><div class="product-grid"><ProductCard v-for="card in page.products" :key="card.code" :product="card" /></div></section>
  <section v-if="page.reads.length" class="kb-read"><h2>Lees ook</h2><ul><li v-for="article in page.reads" :key="article.path"><a :href="`${root}${article.path}`">{{ article.title }}</a></li></ul></section>
</template>
