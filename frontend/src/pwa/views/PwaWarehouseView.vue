<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'

import UiAlert from '@/components/ui/UiAlert.vue'
import { can, moduleOn } from '@/session'

import { screenAllowed } from '../pwa-screens'

/*
 * Magazijn in the mobile app (Melding: TAK-0036): Picken, Ontvangen and Tellen show the screens of the orderpick app
 * itself inside the app (one pick, receipt and count, no second copy). This page only adds the gate of the screen;
 * the orderpick screens link to each other by route name, and the app's router has those names under /pwa/.
 */
type Screen = 'pick' | 'pick-order' | 'receive' | 'receive-order' | 'count'
const props = defineProps<{ screen: Screen }>()

const VIEWS = {
  pick: defineAsyncComponent(() => import('@/views/orderpick/OrderpickView.vue')),
  'pick-order': defineAsyncComponent(() => import('@/views/orderpick/OrderpickOrderView.vue')),
  receive: defineAsyncComponent(() => import('@/views/orderpick/OrderpickReceiveView.vue')),
  'receive-order': defineAsyncComponent(() => import('@/views/orderpick/OrderpickReceiveOrderView.vue')),
  count: defineAsyncComponent(() => import('@/views/orderpick/OrderpickCountView.vue')),
}
const MENU_PATH: Record<Screen, string> = { pick: '/picken', 'pick-order': '/picken', receive: '/ontvangst', 'receive-order': '/ontvangst', count: '/tellen' }

const allowed = computed(() => screenAllowed(MENU_PATH[props.screen], can, moduleOn))
const view = computed(() => VIEWS[props.screen])
</script>

<template>
  <UiAlert
    v-if="!allowed"
    tone="warning"
  >
    Je rol heeft geen toegang tot dit scherm in de mobiele app.
  </UiAlert>
  <component
    :is="view"
    v-else
  />
</template>
