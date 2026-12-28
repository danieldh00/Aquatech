<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import type { MovementDocument } from '@/api/stock'
import { can } from '@/session'

/**
 * Link to the document behind a stock movement or a reservation (Melding: TAK-0543); plain text for whoever may not open it.
 */
const props = defineProps<{ document: MovementDocument }>()

const SCREENS: Record<MovementDocument['type'], { label: string; route: string; right: string }> = {
  purchase_order: { label: 'Inkooporder', route: 'purchase-order', right: 'inkoop.inzien' },
  order: { label: 'Order', route: 'order', right: 'verkooporders.inzien' },
  work_order: { label: 'Werkorder', route: 'workorder', right: 'werkorders.inzien' },
  stock_count: { label: 'Telling', route: 'stock-count', right: 'voorraad.inzien' },
  return: { label: 'Retour', route: 'return', right: 'verkooporders.inzien' },
  invoice: { label: 'Factuur', route: 'invoice', right: 'facturen.inzien' },
}
const screen = computed(() => SCREENS[props.document.type])
const text = computed(() => (props.document.number === null ? screen.value.label : `${screen.value.label} ${props.document.number}`))
</script>

<template>
  <RouterLink
    v-if="can(screen.right)"
    :to="{ name: screen.route, params: { id: document.id } }"
  >
    {{ text }}
  </RouterLink>
  <template v-else>
    {{ text }}
  </template>
</template>
