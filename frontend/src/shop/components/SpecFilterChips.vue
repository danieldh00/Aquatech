<script setup lang="ts">
// The active specification filters above the product list (Melding: TAK-0162, new shop only): each with a link that
// takes it off, "Wis filters" and, on a small screen, a link to the filter blocks below the list.
import type { SpecFiltersModel } from '../model'

defineProps<{ filters: SpecFiltersModel }>()
</script>

<template>
  <p class="stock-filter spec-filter-chips"><a class="spec-filter-jump" href="#filters">Filters</a><template v-if="filters.chips.length"><span class="spec-filter-jump"> · </span>Gekozen: <template v-for="(chip, position) in filters.chips" :key="chip.href"><template v-if="position"> · </template><a :href="chip.href" :aria-label="`Filter ${chip.label} weghalen`">{{ chip.label }} ✕</a></template> · <a :href="filters.clearHref">Wis filters</a></template></p>
</template>
