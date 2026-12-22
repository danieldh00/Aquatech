<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'

import UiAlert from '@/components/ui/UiAlert.vue'
import { can, moduleOn } from '@/session'

/*
 * Ontvangst in the mobile app (Melding: TAK-0036, screen proposal 4). The app shows the receipt screens of the orderpick
 * app itself (scan the EAN with the camera or type the code, check the quantity per line, see the deviation, book), so
 * there is one receipt and not a second copy; this page only adds the gate of the part Mobiele app: ontvangst. The
 * photos of the packing slip, the CMR and damage are a block on the receipt screen.
 */
const props = defineProps<{ screen: 'list' | 'order' }>()

const ReceiptList = defineAsyncComponent(() => import('@/views/orderpick/OrderpickReceiveView.vue'))
const ReceiptOrder = defineAsyncComponent(() => import('@/views/orderpick/OrderpickReceiveOrderView.vue'))

const allowed = computed(() => can('voorraad.bewerken+mobiel.magazijn|mobiel.voorraad') && moduleOn('orderpick') && moduleOn('ontvangst'))
</script>

<template>
  <UiAlert
    v-if="!allowed"
    tone="warning"
  >
    Je rol heeft geen toegang tot ontvangst in de mobiele app.
  </UiAlert>
  <ReceiptList v-else-if="props.screen === 'list'" />
  <ReceiptOrder v-else />
</template>
