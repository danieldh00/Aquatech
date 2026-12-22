<script setup lang="ts">
import type { PickLine } from '@/api/orderpick'
import { formatQuantity } from '@/utils/quantity'

/**
 * What to fetch for the pieces of a composed product that are not assembled yet, with where it lies (Melding: TAK-0373).
 * Shows nothing for a normal article or when every piece is on the shelf.
 */
defineProps<{ line: PickLine }>()
</script>

<template>
  <div
    v-if="(line.parts ?? []).length > 0"
    class="parts"
  >
    <p class="parts__title">
      Nog {{ line.to_make }} {{ line.unit }} samenstellen. Pak hiervoor:
    </p>
    <ul class="parts__list">
      <li
        v-for="part in line.parts"
        :key="part.code"
      >
        <strong>{{ part.location || 'geen locatie' }}</strong>
        · {{ formatQuantity(part.quantity) }} {{ part.unit }} · {{ part.code }} {{ part.name }}
        <span
          v-if="!part.enough"
          class="parts__short"
        >(te weinig voorraad)</span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.parts {
  margin: 8px 0;
  text-align: left;
}

.parts__title {
  margin: 0 0 4px;
  font-weight: 600;
}

.parts__list {
  margin: 0;
  padding-left: 20px;
}

.parts__short {
  color: var(--color-danger);
}
</style>
