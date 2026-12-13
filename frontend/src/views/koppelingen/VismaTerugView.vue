<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { finishVismaConnect } from '@/api/visma'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

import './visma.css'

/**
 * Return page after signing in at Visma (ADR 0051): hands code and state to the API, then back to Beheer > Visma.
 * The code is never kept in the address bar: the page replaces itself right away.
 */

const route = useRoute()
const router = useRouter()
const failure = ref<string | null>(null)

function text(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null
}

onMounted(async () => {
  const state = text(route.query.state)
  const code = text(route.query.code)
  const error = text(route.query.error)
  await router.replace({ name: 'visma-return' })
  if (state === null) {
    failure.value = 'Visma gaf geen geldige aanmelding terug. Probeer opnieuw te verbinden.'
    return
  }
  try {
    await finishVismaConnect({ state, code, error })
    await router.replace({ name: 'visma-settings', query: { visma: 'verbonden' } })
  } catch (caught) {
    failure.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiPageHeader
    title="Verbinden met Visma"
    :subtitle="failure ? undefined : 'Even geduld, de verbinding wordt afgerond.'"
  />
  <div
    v-if="failure"
    class="vm-stack"
  >
    <UiAlert tone="error">
      {{ failure }}
    </UiAlert>
    <p>
      <RouterLink :to="{ name: 'visma-settings' }">
        Terug naar Visma
      </RouterLink>
    </p>
  </div>
</template>
