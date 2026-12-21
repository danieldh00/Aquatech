<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { finishDriveConnect } from '@/api/backups'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

/**
 * Return page after signing in at Google (ADR 0115): hands code and state to the API, then back to
 * Beheer > Systeem > Back-ups (Google Drive section). The code never stays in the address bar: the page replaces itself right away.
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
  await router.replace({ name: 'google-drive-return' })
  if (state === null) {
    failure.value = 'Google gaf geen geldige aanmelding terug. Probeer opnieuw te verbinden.'
    return
  }
  try {
    await finishDriveConnect({ state, code, error })
    await router.replace({ name: 'backups', query: { drive: 'verbonden' }, hash: '#drive' })
  } catch (caught) {
    failure.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiPageHeader
    title="Verbinden met Google Drive"
    :subtitle="failure ? undefined : 'Even geduld, de verbinding wordt afgerond.'"
  />
  <template v-if="failure">
    <UiAlert tone="error">
      {{ failure }}
    </UiAlert>
    <p>
      <RouterLink :to="{ name: 'backups', hash: '#drive' }">
        Terug naar Back-ups
      </RouterLink>
    </p>
  </template>
</template>
