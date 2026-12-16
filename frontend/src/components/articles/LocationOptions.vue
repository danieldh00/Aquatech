<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { fetchWarehouseLocations } from '@/api/warehouseLocations'

/**
 * A datalist with the warehouse location codes in route order (Melding: TAK-0049), for a location input on the article
 * screen. A failed load leaves the list empty: the input stays free text.
 */

defineProps<{ id: string }>()

const codes = ref<string[]>([])

onMounted(async () => {
  try {
    codes.value = (await fetchWarehouseLocations()).map((location) => location.code)
  } catch {
    codes.value = []
  }
})
</script>

<template>
  <datalist :id="id">
    <option
      v-for="code in codes"
      :key="code"
      :value="code"
    />
  </datalist>
</template>
