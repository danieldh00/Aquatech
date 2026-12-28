<script setup lang="ts">
import { computed } from 'vue'

import type { MovementDocument, Reservation } from '@/api/stock'

import DocumentLink from './DocumentLink.vue'

/**
 * Who a reservation is for: the work order or order (link), its customer, and the composed product a part is held for.
 */
const props = defineProps<{ reservation: Reservation }>()

const document = computed<MovementDocument | null>(() => (props.reservation.owner_id === null || (props.reservation.owner_number ?? null) === null
  ? null
  : { type: props.reservation.owner === 'werkorder' ? 'work_order' : 'order', id: props.reservation.owner_id, number: props.reservation.owner_number ?? null }))
</script>

<template>
  <DocumentLink
    v-if="document"
    :document="document"
  />
  <template v-else>
    {{ reservation.owner === 'werkorder' ? 'Werkorder' : 'Order' }}
  </template>
  <template v-if="reservation.customer">
    · {{ reservation.customer }}
  </template>
  <template v-if="reservation.part_of">
    (onderdeel van {{ reservation.part_of }})
  </template>
</template>
