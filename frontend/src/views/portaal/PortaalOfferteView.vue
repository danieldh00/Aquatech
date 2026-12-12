<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { portalQuoteSource } from '@/api/quotes'

import OpenbareOfferteView from '../offertes/OpenbareOfferteView.vue'
import './portaal.css'

/**
 * A quote in Mijn portaal (ADR 0083): the same page as the public link, with the data of the signed-in customer, so
 * looking, choosing options, agreeing with a signature and the PDF work the same in both places.
 */
const route = useRoute()
const source = computed(() => portalQuoteSource(String(route.params.id)))
</script>

<template>
  <p class="pt-back">
    <RouterLink :to="{ name: 'portal' }">
      Terug naar Mijn portaal
    </RouterLink>
  </p>
  <OpenbareOfferteView
    :key="String(route.params.id)"
    :source="source"
  />
</template>
