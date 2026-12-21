<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { moment } from '@/api/backups'
import { createHealthToken, fetchHealthToken, type HealthTokenStatus } from '@/api/monitoring'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Health API for the owner's dashboard (Melding: TAK-0314): makes or replaces the bearer token. The token is shown
 * once, here, right after it is made; the server keeps only its hash. Shows the two addresses the dashboard calls.
 */

const status = ref<HealthTokenStatus | null>(null)
const token = ref<string | null>(null)
const copied = ref(false)
const copyFailed = ref(false)
const loading = useSubmit()
const making = useSubmit()

const origin = window.location.origin
const healthUrl = `${origin}/health`
const logsUrl = `${origin}/health/logs`

const stateText = computed(() => {
  const current = status.value
  if (current === null) return ''
  if (!current.set) return 'Nog geen token: de health-API weigert elke aanvraag.'
  return current.set_at === null ? 'Er is een token ingesteld.' : `Token ingesteld ${moment(current.set_at)}.`
})

onMounted(async () => {
  await loading.run(async () => {
    status.value = await fetchHealthToken()
  })
})

async function make(): Promise<void> {
  copied.value = false
  copyFailed.value = false
  await making.run(async () => {
    const answer = await createHealthToken()
    token.value = answer.token
    status.value = { set: answer.set, set_at: answer.set_at }
  })
}

async function copy(): Promise<void> {
  if (token.value === null) return
  try {
    await navigator.clipboard.writeText(token.value)
    copied.value = true
    copyFailed.value = false
  } catch {
    // No permission or no secure context: the token stays visible for manual selection.
    copyFailed.value = true
  }
}
</script>

<template>
  <UiCard title="Health-API (statusmonitor)">
    <p>
      Het dashboard controleert elke 15 minuten <code>{{ healthUrl }}</code> en leest dringende logregels via
      <code>{{ logsUrl }}</code>, met dit token als <code>Authorization: Bearer</code>.
    </p>
    <UiAlert
      v-if="loading.error.value || making.error.value"
      tone="error"
    >
      {{ loading.error.value ?? making.error.value }}
    </UiAlert>
    <p
      v-if="status !== null"
      class="muted"
    >
      {{ stateText }}
    </p>
    <div
      v-if="token !== null"
      class="token"
    >
      <UiAlert tone="warning">
        Kopieer dit token nu en plak het in het dashboard. Het wordt niet opnieuw getoond; de server bewaart alleen een
        hash.
      </UiAlert>
      <code
        class="value"
        aria-label="Nieuw token"
      >{{ token }}</code>
      <p
        v-if="copyFailed"
        class="form-error"
        role="alert"
      >
        Kopiëren lukte niet, selecteer het token handmatig.
      </p>
    </div>
    <div class="actions">
      <UiButton
        v-if="token !== null"
        @click="copy"
      >
        {{ copied ? 'Gekopieerd' : 'Kopiëren' }}
      </UiButton>
      <UiButton
        :busy="making.busy.value"
        :disabled="status === null"
        @click="make"
      >
        {{ status?.set ? 'Token vervangen' : 'Token aanmaken' }}
      </UiButton>
    </div>
    <p
      v-if="status?.set && token === null"
      class="muted"
    >
      Vervangen maakt het huidige token direct ongeldig.
    </p>
  </UiCard>
</template>

<style scoped>
p {
  margin: 0 0 12px;
}

code {
  overflow-wrap: anywhere;
}

.token {
  display: grid;
  gap: 12px;
  margin-bottom: 12px;
}

.value {
  display: block;
  padding: 8px 12px;
  border-radius: var(--radius-sm);
  background: var(--color-column);
  font-size: 0.875rem;
  user-select: all;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
  margin-bottom: 12px;
}

.muted {
  color: var(--color-text-muted);
}
</style>
