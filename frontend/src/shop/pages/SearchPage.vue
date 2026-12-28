<script setup lang="ts">
// The search page of the shop (ADR 0154, Melding: TAK-0158): result line, stock filter, the no-results block and the
// product cards. Draws the view model of the old storefront 1-op-1; searching and ranking happen in the model's source.
import ProductCard from '../components/ProductCard.vue'
import SearchNoResults from '../components/SearchNoResults.vue'
import ShopLayout from '../components/ShopLayout.vue'
import SpecFilterChips from '../components/SpecFilterChips.vue'
import SpecFilters from '../components/SpecFilters.vue'
import StockFilter from '../components/StockFilter.vue'
import type { SearchPageModel } from '../model'
import { provideShop } from '../context'

const props = defineProps<{
  model: SearchPageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const page = props.model
provideShop({ layout: page.layout, root: `${props.rootPrefix ?? ''}${page.root}` })
</script>

<template>
  <ShopLayout :query="page.query">
    <h1>Zoeken</h1>
    <p v-if="page.summary" class="muted">{{ page.summary.countText }} voor “{{ page.query }}”<template v-if="page.summary.truncated"> (de eerste {{ page.summary.truncated }} getoond)</template>.</p>
    <p v-else class="muted">Typ een productnaam of artikelnummer.</p>
    <p v-if="page.widened" class="muted search-widened">Geen exacte treffers: we zochten ook op verwante woorden en andere schrijfwijzen.</p>
    <StockFilter v-if="page.stockFilter" :all-href="page.stockFilter.allHref" :stock-href="page.stockFilter.stockHref" :only-in-stock="page.stockFilter.onlyInStock" />
    <SearchNoResults v-if="page.noResults" :block="page.noResults" />
    <div v-if="page.specFilters" class="browse search-browse">
      <aside class="browse-side"><SpecFilters :filters="page.specFilters" /></aside>
      <section class="browse-main">
        <SpecFilterChips :filters="page.specFilters" />
        <p v-if="!page.cards.length" class="muted">Geen producten gevonden met deze filters.</p>
        <div class="product-grid">
          <ProductCard v-for="card in page.cards" :key="card.code" :product="card" />
        </div>
      </section>
    </div>
    <div v-else class="product-grid">
      <ProductCard v-for="card in page.cards" :key="card.code" :product="card" />
    </div>
    <nav v-if="page.pages" class="pager" aria-label="Pagina's"><a v-for="link in page.pages.links" :key="link.number" :href="link.href" :aria-current="link.current ? 'page' : undefined">{{ link.number }}</a><a v-if="page.pages.nextHref" :href="page.pages.nextHref">Volgende</a></nav>
  </ShopLayout>
</template>
