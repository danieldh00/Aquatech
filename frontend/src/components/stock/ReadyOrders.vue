<script setup lang="ts">
import { RouterLink } from 'vue-router'

import type { ReadyOrder } from '@/api/receipts'
import UiAlert from '@/components/ui/UiAlert.vue'
import { can } from '@/session'

/**
 * After a receipt: the waiting orders that are complete now, each with a link to pick it (Melding: TAK-0543).
 */
defineProps<{ orders: readonly ReadyOrder[] | undefined }>()
</script>

<template>
  <UiAlert
    v-if="orders !== undefined && orders.length > 0"
    tone="success"
  >
    <p
      v-for="order in orders"
      :key="order.id"
      class="ready"
    >
      Order {{ order.number }} is nu compleet.
      <RouterLink
        v-if="can('magazijn.inzien')"
        :to="{ name: 'orderpick-order', params: { id: order.id } }"
      >
        {{ order.number }} picken
      </RouterLink>
    </p>
  </UiAlert>
</template>

<style scoped>
.ready {
  margin: 0;
}

.ready + .ready {
  margin-top: 6px;
}
</style>
