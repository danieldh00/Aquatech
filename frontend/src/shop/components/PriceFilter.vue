<script setup lang="ts">
// The price filter form in the side bar of a category page without specification filters (GET to the same address).
import PriceFields from './PriceFields.vue'

defineProps<{ form: { min: string; max: string; hidden: { name: string; value: string }[]; clearHref: string } }>()
</script>

<template>
  <form class="price-filter" action="./" method="get">
  <PriceFields :min="form.min" :max="form.max" />
  <input v-for="field in form.hidden" :key="field.name" type="hidden" :name="field.name" :value="field.value">
  <button class="button" type="submit">Filter</button><template v-if="form.clearHref">{{ ' ' }}<a :href="form.clearHref">Wis prijs</a></template>
</form>
</template>
