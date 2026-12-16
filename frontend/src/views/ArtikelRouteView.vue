<script setup lang="ts">
import { defineAsyncComponent } from 'vue'
import { useRoute } from 'vue-router'

/**
 * Route screen of `/artikelen/artikel/:id`: the id `nieuw` is the new-article page (TAK-0082), anything else the article
 * screen. One route keeps the main bundle small; both screens load as their own chunk.
 */
const ArtikelView = defineAsyncComponent(() => import('./ArtikelView.vue'))
const ArtikelNieuwView = defineAsyncComponent(() => import('./ArtikelNieuwView.vue'))
const route = useRoute()
</script>

<template>
  <ArtikelNieuwView v-if="route.params.id === 'nieuw'" />
  <ArtikelView
    v-else
    :key="String(route.params.id)"
  />
</template>
