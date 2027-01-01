<script setup lang="ts">
// The filters in the side bar of a category or search page (Melding: TAK-0162): the price (category page only) and every
// specification under its own heading, in one GET form with one button that stays in view (Melding: TAK-0546).
import PriceFields from './PriceFields.vue'
import SpecHelp from './SpecHelp.vue'
import type { BrowsePageModel, SpecFiltersModel } from '../model'

const props = defineProps<{ filters: SpecFiltersModel; price?: BrowsePageModel['priceForm'] }>()

/** The names of the fields the visitor sees in the form. */
const shown = new Set([
  ...(props.price ? ['min', 'max'] : []),
  ...props.filters.groups.flatMap((group) => (group.kind === 'range' ? [group.fromName, group.toName] : [group.fieldName])),
])
/** What the form keeps without showing it: stock, sorting, search term and a choice that has no group on this page. */
const kept = [...props.filters.hidden, ...props.filters.params].filter((field) => !shown.has(field.name))
</script>

<template>
  <span id="filters"></span>
  <form class="filter-form" action="./" method="get">
    <template v-if="price">
      <h2>Prijs</h2>
      <div class="price-filter" role="group" aria-label="Prijs"><PriceFields :min="price.min" :max="price.max" /><a v-if="price.clearHref" :href="price.clearHref">Wis prijs</a></div>
    </template>
    <template v-for="group in filters.groups" :key="group.key">
      <h2>{{ group.name }}<template v-if="group.unit"> ({{ group.unit }})</template><SpecHelp v-if="group.help" :id="`uitleg-filter-${group.key}`" :name="group.name" :text="group.help" /></h2>
      <div class="price-filter spec-filter" role="group" :aria-label="group.name">
        <template v-if="group.kind === 'range'">
          <label>Van <input type="text" :name="group.fromName" inputmode="decimal" :value="group.from" :placeholder="group.min"></label>
          <label>Tot <input type="text" :name="group.toName" inputmode="decimal" :value="group.to" :placeholder="group.max"></label>
        </template>
        <label v-else-if="group.kind === 'contains'">Nodig <input type="text" :name="group.fieldName" inputmode="decimal" :value="group.value" :placeholder="group.min === group.max ? group.min : `${group.min} tot ${group.max}`"></label>
        <template v-else>
          <label v-for="option in group.options" :key="option.value" class="spec-option"><input type="checkbox" :name="group.fieldName" :value="option.value" :checked="option.checked"> {{ option.label }} <span class="muted">({{ option.count }})</span></label>
        </template>
      </div>
    </template>
    <input v-for="field in kept" :key="`${field.name}=${field.value}`" type="hidden" :name="field.name" :value="field.value">
    <div class="filter-apply"><button class="button" type="submit">Filter</button></div>
  </form>
</template>
