<script setup lang="ts">
// The block shown when a search finds nothing: advice, the main categories and the phone number.
import { useShop } from '../context'
import type { SearchPageModel } from '../model'

defineProps<{ block: NonNullable<SearchPageModel['noResults']> }>()
const { root } = useShop()
</script>

<template>
  <div class="no-results"><p><strong>Niets gevonden.</strong> Probeer een korter woord, een andere schrijfwijze of het artikelnummer.</p><template v-if="block.groups.length"><p>Of kijk in een van onze categorieën:</p><ul class="no-results-groups"><li v-for="group in block.groups" :key="group.slug"><a :href="`${root}groep/${group.slug}/`">{{ group.name }}</a></li></ul></template><p v-if="block.phone">Zoek je iets specifieks? Bel ons voor advies: <a :href="block.phoneHref">{{ block.phone }}</a>.</p></div>
</template>
