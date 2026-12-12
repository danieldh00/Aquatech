<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'

import BestellingenView from './BestellingenView.vue'
import BestellingView from './BestellingView.vue'
import './web-orders.css'

/**
 * One route for the order list and one order (`/bestellingen/:id?`): keeps the main bundle within budget
 * (ADR 0014), both views travel in this lazy chunk.
 */
const route = useRoute()
const showsOrder = computed(() => typeof route.params.id === 'string' && route.params.id !== '')
</script>

<template>
  <BestellingView v-if="showsOrder" />
  <BestellingenView v-else />
</template>
