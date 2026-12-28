<script setup lang="ts">
// A main category or category page of the shop (ADR 0154, Melding: TAK-0155): crumbs, side bar with category tree and
// price filter, intro, the blocks of the subcategories and the product list. Draws the view model of the old
// storefront 1-op-1; filtering, sorting and paging are resolved in the model.
import BrowseList from '../components/BrowseList.vue'
import BrowseCrumbs from '../components/BrowseCrumbs.vue'
import CategoryBlocks from '../components/CategoryBlocks.vue'
import PlannerPromo from '../components/PlannerPromo.vue'
import PriceFilter from '../components/PriceFilter.vue'
import ShopLayout from '../components/ShopLayout.vue'
import SideTree from '../components/SideTree.vue'
import SpecFilters from '../components/SpecFilters.vue'
import type { BrowsePageModel } from '../model'
import { provideShop } from '../context'

const props = defineProps<{
  model: BrowsePageModel
  /** Extra relative path when the page is served one or more folders deeper than its real address (the /test/ page). */
  rootPrefix?: string
}>()
const page = props.model
provideShop({ layout: page.layout, root: `${props.rootPrefix ?? ''}${page.root}` })
</script>

<template>
  <ShopLayout wide>
    <BrowseCrumbs :group="page.group" :chain="page.chain" :has-category="page.hasCategory" />
    <div class="wrap browse">
      <aside class="browse-side"><h2>Categorie</h2><SideTree :items="page.sideTree" /><SpecFilters v-if="page.specFilters" :filters="page.specFilters" :price="page.priceForm" /><template v-else-if="page.priceForm"><h2>Prijs</h2><PriceFilter :form="page.priceForm" /></template></aside>
      <section class="browse-main">
        <h1>{{ page.subject.name }}</h1>
        <div class="browse-intro"><template v-for="(part, position) in page.subject.intro" :key="position"><h2 v-if="part.heading">{{ part.text }}</h2><p v-else>{{ part.text }}</p></template></div>
        <PlannerPromo v-if="page.plannerPromo" />
        <CategoryBlocks :blocks="page.blocks" />
        <BrowseList v-if="page.list" :list="page.list" :spec-filters="page.specFilters ?? null" />
      </section>
    </div>
  </ShopLayout>
</template>
