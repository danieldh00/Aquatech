<script setup lang="ts">
// One address for both kinds of shipment: `/zendingen/:id` is the inbound (purchase) shipment, `?soort=verkoop` the
// shipment of a sales order (TAK-0034). The main bundle gets no extra route, only this switch.
import { computed, defineAsyncComponent } from 'vue'
import { useRoute } from 'vue-router'

import UiAlert from '@/components/ui/UiAlert.vue'
import { can } from '@/session'

const route = useRoute()
const Purchase = defineAsyncComponent(() => import('./VerzendingView.vue'))
const Sales = defineAsyncComponent(() => import('../webshop/VerkoopzendingView.vue'))
const sales = computed(() => route.query.soort === 'verkoop')
</script>

<template>
  <Sales v-if="sales" />
  <Purchase v-else-if="can('inkoop.inzien')" />
  <UiAlert
    v-else
    tone="error"
  >
    Deze inkoopzending mag je niet openen. Daarvoor is het recht Inkoop nodig.
  </UiAlert>
</template>
