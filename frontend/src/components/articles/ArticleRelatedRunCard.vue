<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { fetchRelatedRun, startRelatedRun, stopRelatedRun, type RelatedRun } from '@/api/articleRelatedRun'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'

/**
 * "Past bij" opzoeken in bulk on the Import and export page (module gerelateerde-artikelen): the AI of the
 * organisation looks up on the internet which articles fit with articles that have no links yet, in the background on
 * the server (closing the window does not stop it). Only links that a found page proves and that exist in the
 * assortment are saved; every article is looked up once, and the round stops at the daily ceiling.
 */

const REASONS: Record<string, string> = {
  daily_limit: 'Het dagelijkse maximum voor AI-verzoeken is bereikt. De rest volgt bij de volgende ronde.',
  disabled: 'Opzoeken met AI staat uit (Beheer > Koppelingen > AI-sleutel).',
  not_configured: 'Er is geen API-sleutel ingesteld (Beheer > Koppelingen > AI-sleutel).',
  auth: 'De API-sleutel wordt geweigerd.',
  no_credit: 'Het API-tegoed bij Anthropic is op.',
  stopped: 'De ronde is gestopt.',
}
const POLL_MS = 3000

const run = ref<RelatedRun | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)
let timer: ReturnType<typeof setTimeout> | null = null

const running = computed(() => run.value?.state === 'running')

function message(caught: unknown): string {
  return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
}

async function refresh(): Promise<void> {
  try {
    run.value = await fetchRelatedRun()
    error.value = null
  } catch (caught) {
    error.value = message(caught)
  }
  schedule()
}

function schedule(): void {
  if (timer !== null) clearTimeout(timer)
  timer = running.value ? setTimeout(() => { void refresh() }, POLL_MS) : null
}

async function act(action: () => Promise<RelatedRun>): Promise<void> {
  busy.value = true
  error.value = null
  try {
    run.value = await action()
  } catch (caught) {
    error.value = message(caught)
  } finally {
    busy.value = false
  }
  schedule()
}

onMounted(() => { void refresh() })
onBeforeUnmount(() => {
  if (timer !== null) clearTimeout(timer)
})
</script>

<template>
  <UiCard title="Past bij opzoeken in bulk">
    <p>
      De AI van je organisatie zoekt op internet welke artikelen er passen bij artikelen zonder Past bij-koppelingen. Alleen artikelen die een gevonden pagina noemt en die in het assortiment staan worden gekoppeld; eigen koppelingen blijven zoals ze zijn. Elk artikel wordt één keer opgezocht.
    </p>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <template v-if="run">
      <p class="relatedrun__count">
        {{ run.pending === 0 ? 'Alle artikelen zonder koppelingen zijn al opgezocht.' : `${run.pending} ${run.pending === 1 ? 'artikel wacht' : 'artikelen wachten'} nog op opzoeken.` }}
      </p>
      <p
        v-if="run.state !== 'idle'"
        role="status"
      >
        {{ running ? 'Bezig' : run.state === 'done' ? 'Klaar' : 'Gestopt' }}: {{ run.done }} van {{ run.total }} artikelen opgezocht, {{ run.added }} {{ run.added === 1 ? 'koppeling' : 'koppelingen' }} toegevoegd<template v-if="run.failed > 0">, {{ run.failed }} niet gelukt</template>.
      </p>
      <UiAlert
        v-if="run.state === 'stopped' && run.reason"
        tone="warning"
      >
        {{ REASONS[run.reason] ?? run.reason }}
      </UiAlert>
    </template>
    <div class="relatedrun__actions">
      <UiButton
        v-if="running"
        :busy="busy"
        @click="act(stopRelatedRun)"
      >
        Stoppen
      </UiButton>
      <UiButton
        v-else
        variant="primary"
        :busy="busy"
        :disabled="run?.pending === 0"
        @click="act(startRelatedRun)"
      >
        Past bij opzoeken
      </UiButton>
    </div>
  </UiCard>
</template>

<style scoped>
.relatedrun__count {
  margin: 8px 0;
}

.relatedrun__actions {
  display: flex;
  justify-content: flex-end;
  margin-top: 12px;
}
</style>
