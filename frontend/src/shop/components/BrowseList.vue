<script setup lang="ts">
// The product list of a category page: result line, stock filter, sorting, the cards and the page links.
import ProductCard from './ProductCard.vue'
import type { BrowsePageModel } from '../model'

defineProps<{ list: NonNullable<BrowsePageModel['list']> }>()
</script>

<template>
  <div class="browse-toolbar"><p>{{ list.resultText }}</p>
<p class="stock-filter">Toon: <a :href="list.allHref" :aria-current="list.onlyInStock ? undefined : 'true'">Alles</a> · <a :href="list.stockHref" :aria-current="list.onlyInStock ? 'true' : undefined">Alleen op voorraad</a></p>
<p class="stock-filter">Sorteren: <template v-for="(item, position) in list.sorts" :key="item.label"><template v-if="position"> · </template><a :href="item.href" :aria-current="item.current ? 'true' : undefined">{{ item.label }}</a></template></p></div>
  <p v-if="list.empty" class="muted">Geen producten gevonden met deze filters.</p>
  <div class="product-grid">
    <ProductCard v-for="card in list.cards" :key="card.code" :product="card" />
  </div>
  <nav v-if="list.pages" class="pager" aria-label="Pagina's"><a v-for="link in list.pages.links" :key="link.number" :href="link.href" :aria-current="link.current ? 'page' : undefined">{{ link.number }}</a><a v-if="list.pages.nextHref" :href="list.pages.nextHref">Volgende</a></nav>
</template>
