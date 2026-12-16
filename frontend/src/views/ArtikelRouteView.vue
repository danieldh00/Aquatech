<script setup lang="ts">
import { defineAsyncComponent } from 'vue'
import { useRoute } from 'vue-router'

/**
 * Route screen of `/artikelen/artikel/:id`. The id `nieuw` opens the same article screen with an empty article
 * (TAK-0138), so a new and an existing article always show the same blocks. The key remounts the screen when the id changes.
 */
const ArtikelView = defineAsyncComponent(() => import('./ArtikelView.vue'))
const route = useRoute()
</script>

<template>
  <ArtikelView :key="String(route.params.id)" />
</template>
