<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchConnections, type Connections } from '@/api/website-connections'
import UiAlert from '@/components/ui/UiAlert.vue'

import ClarityPart from './ClarityPart.vue'
import SearchConsolePart from './SearchConsolePart.vue'

/** The connections that give the figures of Websitecijfers. They load apart, so that the other settings do not wait for them. */
const state = ref<Connections | null>(null)
const error = ref<string | null>(null)

onMounted(async () => {
  try {
    state.value = await fetchConnections()
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiAlert
    v-if="error"
    tone="error"
  >
    De koppelingen konden niet worden geladen: {{ error }}
  </UiAlert>
  <template v-else-if="state">
    <SearchConsolePart
      :state="state.google"
      @change="state = $event"
    />
    <ClarityPart
      :state="state.clarity"
      @change="state = $event"
    />
  </template>
</template>
