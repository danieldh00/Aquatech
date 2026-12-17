<script setup lang="ts">
// The price filter form in the side bar of a category page (GET to the same address, keeps the other filters).
defineProps<{ form: { min: string; max: string; hidden: { name: string; value: string }[]; clearHref: string } }>()
</script>

<template>
  <form class="price-filter" action="./" method="get">
  <label>Van <input type="number" name="min" min="0" step="0.01" inputmode="decimal" :value="form.min" placeholder="Min. prijs"></label>
  <label>Tot <input type="number" name="max" min="0" step="0.01" inputmode="decimal" :value="form.max" placeholder="Max. prijs"></label>
  <input v-for="field in form.hidden" :key="field.name" type="hidden" :name="field.name" :value="field.value">
  <button class="button" type="submit">Filter</button><template v-if="form.clearHref">{{ ' ' }}<a :href="form.clearHref">Wis prijs</a></template>
</form>
</template>
