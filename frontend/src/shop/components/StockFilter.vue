<script setup lang="ts">
// The "Toon: Alles · Alleen op voorraad" line shared by the category page and the search page.
defineProps<{ allHref: string; stockHref: string; onlyInStock: boolean }>()
</script>

<template>
  <p class="stock-filter">Toon: <a :href="allHref" :aria-current="onlyInStock ? undefined : 'true'">Alles</a> · <a :href="stockHref" :aria-current="onlyInStock ? 'true' : undefined">Alleen op voorraad</a></p>
</template>
