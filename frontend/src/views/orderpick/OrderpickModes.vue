<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { can, moduleOn } from '@/session'

import OrderpickQueue from './OrderpickQueue.vue'

/**
 * The three things the orderpick app does: Picken, Ontvangen and Tellen (as the old app's mode tabs). Each follows its
 * module switch (Beheer > Modules); counting is blind and never shows an expected quantity.
 */
defineProps<{ active: 'pick' | 'receive' | 'count' }>()

const showReceive = computed(() => can('magazijn.inzien|voorraad.inzien') && moduleOn('ontvangst'))
// The mobile app (/pwa) reaches Picken, Ontvangen and Tellen as separate screens from its menu: no switch there.
const inMobileApp = document.body.classList.contains('pwa')
const router = useRouter()
const showCount = computed(() => can('magazijn.inzien|voorraad.inzien') && moduleOn('voorraadtelling') && router.hasRoute('orderpick-count'))
</script>

<template>
  <nav
    v-if="!inMobileApp"
    class="op-modes"
    aria-label="Wat wil je doen?"
  >
    <RouterLink
      :to="{ name: 'orderpick' }"
      class="op-mode"
      :class="{ active: active === 'pick' }"
      :aria-current="active === 'pick' ? 'page' : undefined"
    >
      Picken
    </RouterLink>
    <RouterLink
      v-if="showReceive"
      :to="{ name: 'orderpick-receive' }"
      class="op-mode"
      :class="{ active: active === 'receive' }"
      :aria-current="active === 'receive' ? 'page' : undefined"
    >
      Ontvangen
    </RouterLink>
    <RouterLink
      v-if="showCount"
      :to="{ name: 'orderpick-count' }"
      class="op-mode"
      :class="{ active: active === 'count' }"
      :aria-current="active === 'count' ? 'page' : undefined"
    >
      Tellen
    </RouterLink>
  </nav>
  <OrderpickQueue />
</template>
