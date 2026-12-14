<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { fetchSpecRun, startSpecRun, stopSpecRun, type SpecRun } from '@/api/articleSpecRun'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'

/**
 * Kenmerken opzoeken in bulk on the Import and export page: the AI of the organisation looks the specifications up
 * on the internet for articles that have none, in the background on the server (closing the window does not stop
 * it). Every article is looked up once; the round stops by itself at the daily AI ceiling and carries on next time.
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

const run = ref<SpecRun | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)
let timer: ReturnType<typeof setTimeout> | null = null

const running = computed(() => run.value?.state === 'running')

function message(caught: unknown): string {
  return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
}

async function refresh(): Promise<void> {
  try {
    run.value = await fetchSpecRun()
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

async function act(action: () => Promise<SpecRun>): Promise<void> {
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
  <UiCard title="Kenmerken opzoeken in bulk">
    <p>
      De AI van je organisatie zoekt op internet technische kenmerken voor artikelen zonder specificaties. Alleen wat een gevonden pagina letterlijk bewijst wordt toegevoegd; eigen specificaties blijven zoals ze zijn. Elk artikel wordt één keer opgezocht.
    </p>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <template v-if="run">
      <p class="specrun__count">
        {{ run.pending === 0 ? 'Alle artikelen zonder specificaties zijn al opgezocht.' : `${run.pending} ${run.pending === 1 ? 'artikel wacht' : 'artikelen wachten'} nog op opzoeken.` }}
      </p>
      <p
        v-if="run.state !== 'idle'"
        role="status"
      >
        {{ running ? 'Bezig' : run.state === 'done' ? 'Klaar' : 'Gestopt' }}: {{ run.done }} van {{ run.total }} artikelen opgezocht, {{ run.added }} {{ run.added === 1 ? 'kenmerk' : 'kenmerken' }} toegevoegd<template v-if="run.failed > 0">, {{ run.failed }} niet gelukt</template>.
      </p>
      <UiAlert
        v-if="run.state === 'stopped' && run.reason"
        tone="warning"
      >
        {{ REASONS[run.reason] ?? run.reason }}
      </UiAlert>
    </template>
    <div class="specrun__actions">
      <UiButton
        v-if="running"
        :busy="busy"
        @click="act(stopSpecRun)"
      >
        Stoppen
      </UiButton>
      <UiButton
        v-else
        variant="primary"
        :busy="busy"
        :disabled="run?.pending === 0"
        @click="act(() => startSpecRun())"
      >
        Kenmerken opzoeken
      </UiButton>
    </div>
  </UiCard>
</template>

<style scoped>
.specrun__count {
  margin: 8px 0;
}

.specrun__actions {
  display: flex;
  justify-content: flex-end;
  margin-top: 12px;
}
</style>
