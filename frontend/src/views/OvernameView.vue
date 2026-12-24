<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { takeoverPreload, type TakeoverStep } from '@/api/takeover'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'

/**
 * Beheer > Systeem > Overname oude app: per step of the automatic take-over at the first start whether it ran, when and
 * how many rows it took over. Read only: the steps run by themselves and repeat on the next start when they failed.
 */

const columns = [
  { key: 'label', label: 'Onderdeel' },
  { key: 'state', label: 'Status', width: 'small' as const },
  { key: 'at', label: 'Moment', width: 'medium' as const },
  { key: 'counts', label: 'Overgenomen' },
]

const stateText: Record<TakeoverStep['state'], string> = { done: 'Klaar', failed: 'Mislukt', waiting: 'Wacht' }
const stateTone: Record<TakeoverStep['state'], 'success' | 'danger' | 'neutral'> = { done: 'success', failed: 'danger', waiting: 'neutral' }

const steps = ref<TakeoverStep[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

onMounted(async () => {
  try {
    steps.value = await takeoverPreload.take()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

/** The moment in the local time of the browser, or a dash. */
function momentText(step: TakeoverStep): string {
  return step.at === null ? '–' : new Date(step.at).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' })
}

/** The counts as "naam 12, naam 3", only what is above zero. */
function countsText(step: TakeoverStep): string {
  const parts = Object.entries(step.counts).filter(([, count]) => count > 0).map(([name, count]) => `${name} ${count.toLocaleString('nl-NL')}`)
  return parts.length === 0 ? '–' : parts.join(', ')
}
</script>

<template>
  <UiPageHeader
    title="Overname oude app"
    subtitle="Wat er bij de eerste start uit de oude app is overgenomen, in de volgorde waarin het gaat."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De voortgang kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      Voortgang laden…
    </p>
    <UiCard
      v-if="!loading && !loadError"
      title="Voortgang"
    >
      <UiTable
        caption="Overname per onderdeel"
        :columns="columns"
        :rows="steps"
        :row-key="(step) => step.key"
      >
        <template #cell-state="{ row }">
          <UiPill :tone="stateTone[row.state]">
            {{ stateText[row.state] }}
          </UiPill>
        </template>
        <template #cell-at="{ row }">
          {{ momentText(row) }}
        </template>
        <template #cell-counts="{ row }">
          {{ countsText(row) }}
        </template>
      </UiTable>
      <p class="muted">
        Een onderdeel dat wacht, heeft nog geen oude gegevens gevonden of wacht op een eerder onderdeel. Een onderdeel dat mislukte, wordt bij de volgende start opnieuw geprobeerd; wat klaar is, wordt nooit opnieuw overgenomen.
      </p>
    </UiCard>
  </div>
</template>
