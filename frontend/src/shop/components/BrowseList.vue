<script setup lang="ts">
// The product list of a category page: result line, stock filter, sorting, the cards and the page links.
import ProductCard from './ProductCard.vue'
import SpecFilterChips from './SpecFilterChips.vue'
import StockFilter from './StockFilter.vue'
import type { BrowsePageModel, SpecFiltersModel } from '../model'

defineProps<{ list: NonNullable<BrowsePageModel['list']>; specFilters?: SpecFiltersModel | null }>()
</script>

<template>
  <div class="browse-toolbar"><p>{{ list.resultText }}</p>
<StockFilter :all-href="list.allHref" :stock-href="list.stockHref" :only-in-stock="list.onlyInStock" />
<p class="stock-filter">Sorteren: <template v-for="(item, position) in list.sorts" :key="item.label"><template v-if="position"> · </template><a :href="item.href" :aria-current="item.current ? 'true' : undefined">{{ item.label }}</a></template></p><SpecFilterChips v-if="specFilters" :filters="specFilters" /></div>
  <p v-if="list.empty" class="muted">Geen producten gevonden met deze filters.</p>
  <div class="product-grid">
    <ProductCard v-for="card in list.cards" :key="card.code" :product="card" />
  </div>
  <nav v-if="list.pages" class="pager" aria-label="Pagina's"><a v-for="link in list.pages.links" :key="link.number" :href="link.href" :aria-current="link.current ? 'page' : undefined">{{ link.number }}</a><a v-if="list.pages.nextHref" :href="list.pages.nextHref">Volgende</a></nav>
</template>
