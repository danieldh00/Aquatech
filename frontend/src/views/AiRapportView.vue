<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

import { downloadAiReport } from '@/api/ai-connector'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { saveFile } from '@/utils/save-file'

/**
 * Download page for an Excel report of the AI connection (/app/ai-rapport/<token>). The AI app only passes on this
 * link; the page fetches the file with the session of the signed-in user (the session cookie is SameSite strict, so a
 * direct API link from the AI app would arrive without it) and hands it to the save dialog.
 */

const route = useRoute()
const loading = ref(true)
const error = ref<string | null>(null)
const file = ref<{ blob: Blob; filename: string } | null>(null)

const GONE = 'Dit rapport is verlopen (een rapport staat 15 minuten klaar) of is voor een ander account gemaakt. Vraag de AI-app om het rapport opnieuw te maken.'

function failureText(failure: unknown): string {
  if (failure instanceof ApiError) return failure.status === 404 ? GONE : failure.userMessage
  return 'Onbekende fout.'
}

function save(): void {
  if (file.value !== null) saveFile(file.value.blob, file.value.filename)
}

onMounted(async () => {
  const token = typeof route.params.token === 'string' ? route.params.token : ''
  if (!/^[A-Za-z0-9_-]{43}$/.test(token)) {
    error.value = GONE
    loading.value = false
    return
  }
  try {
    file.value = await downloadAiReport(token)
    save()
  } catch (failure) {
    error.value = failureText(failure)
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <UiPageHeader
    title="Rapport van de AI-koppeling"
    subtitle="Een Excel-bestand dat je AI-app voor je heeft klaargezet."
  />

  <div class="stack">
    <UiCard v-if="loading">
      <UiEmpty>Rapport ophalen…</UiEmpty>
    </UiCard>
    <UiAlert
      v-else-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <UiCard
      v-else-if="file"
      :title="file.filename"
    >
      <p>De download is gestart. Komt er niets binnen, download het bestand dan hier.</p>
      <UiButton
        variant="primary"
        @click="save"
      >
        Opnieuw downloaden
      </UiButton>
    </UiCard>
  </div>
</template>
