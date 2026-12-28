<script setup lang="ts">
// The lowest and highest price a visitor filters on, in the price form or in the one filter form.
defineProps<{ min: string; max: string }>()
</script>

<template>
  <label>Van <input type="number" name="min" min="0" step="0.01" inputmode="decimal" :value="min" placeholder="Min. prijs"></label>
  <label>Tot <input type="number" name="max" min="0" step="0.01" inputmode="decimal" :value="max" placeholder="Max. prijs"></label>
</template>
