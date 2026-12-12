<script setup lang="ts">
import { defineAsyncComponent, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { statusPreload, type ApiStatus } from '@/api/status'
import { can, moduleOn } from '@/session'

// Block Vandaag (ADR 0081) in its own chunk: only installers and planners with module Werkorders load it.
const TodayBlock = defineAsyncComponent(() => import('./werkorders/VandaagBlok.vue'))
const showToday = can('werkorders') && moduleOn('werkorders')

const apiStatus = ref<ApiStatus | null>(null)
const error = ref<string | null>(null)

onMounted(async () => {
  try {
    apiStatus.value = await statusPreload.take()
  } catch (e) {
    error.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <h1>Overzicht</h1>
  <TodayBlock v-if="showToday" />
  <p v-if="apiStatus">
    API bereikbaar, versie {{ apiStatus.version }}.
  </p>
  <p
    v-else-if="error"
    role="alert"
  >
    API niet bereikbaar: {{ error }}
  </p>
  <p v-else>
    API controleren…
  </p>
</template>
