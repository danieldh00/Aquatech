<script setup lang="ts">
// The specification filters in the side bar of a category or search page (Melding: TAK-0162, new shop only). Every
// filter is a heading plus a small GET form in the style of the price filter; a form keeps all other filters.
import type { SpecFilterGroup, SpecFiltersModel } from '../model'

const props = defineProps<{ filters: SpecFiltersModel }>()

/** The fields a filter's form keeps: the other filters, without its own values. */
const keptFor = (group: SpecFilterGroup): { name: string; value: string }[] => {
  const own = group.kind === 'range' ? [group.fromName, group.toName] : [group.fieldName]
  return [...props.filters.hidden, ...props.filters.params.filter((field) => !own.includes(field.name))]
}
</script>

<template>
  <span id="filters"></span>
  <template v-for="group in filters.groups" :key="group.key">
    <h2>{{ group.name }}<template v-if="group.unit"> ({{ group.unit }})</template></h2>
    <form class="price-filter spec-filter" action="./" method="get">
      <template v-if="group.kind === 'range'">
        <label>Van <input type="text" :name="group.fromName" inputmode="decimal" :value="group.from" :placeholder="group.min"></label>
        <label>Tot <input type="text" :name="group.toName" inputmode="decimal" :value="group.to" :placeholder="group.max"></label>
      </template>
      <template v-else>
        <label v-for="option in group.options" :key="option.value" class="spec-option"><input type="checkbox" :name="group.fieldName" :value="option.value" :checked="option.checked"> {{ option.label }} <span class="muted">({{ option.count }})</span></label>
      </template>
      <input v-for="field in keptFor(group)" :key="`${field.name}=${field.value}`" type="hidden" :name="field.name" :value="field.value">
      <button class="button" type="submit">Filter</button>
    </form>
  </template>
</template>
