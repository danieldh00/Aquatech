<script setup lang="ts">
// One address for both kinds of shipment: `/zendingen/:id` is the inbound (purchase) shipment, `?soort=verkoop` the
// shipment of a sales order (TAK-0034). The main bundle gets no extra route, only this switch.
import { computed, defineAsyncComponent } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const Purchase = defineAsyncComponent(() => import('./VerzendingView.vue'))
const Sales = defineAsyncComponent(() => import('../webshop/VerkoopzendingView.vue'))
const sales = computed(() => route.query.soort === 'verkoop')
</script>

<template>
  <Sales v-if="sales" />
  <Purchase v-else />
</template>
