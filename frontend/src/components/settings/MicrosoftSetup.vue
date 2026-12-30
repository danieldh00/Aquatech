<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { cancelGraphSetup, pollGraphSetup, startGraphSetup, type GraphLogin, type MicrosoftSetupPath } from '@/api/settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'

/**
 * "Automatisch inrichten" of a link with Microsoft (mail and signing in): the administrator signs in at Microsoft with a
 * code and a link; the server then creates the app registration, its permission and a client secret, and stores them.
 * The slot holds what the screen explains or asks first.
 */
const props = withDefaults(defineProps<{
  path: MicrosoftSetupPath
  /** Sender mailbox to store with it (mail only). */
  from?: string
  /** What to do after it worked. */
  next: string
}>(), { from: '' })
const emit = defineEmits<{ done: [] }>()
defineSlots<{ default(slot: { busy: boolean }): unknown }>()

const login = ref<GraphLogin | null>(null)
const busy = ref(false)
const failure = ref<string | null>(null)
const success = ref<string | null>(null)
/** Set when the screen closes: the polling loop then stops (the server session expires by itself). */
let closed = false

/** Whether the screen was closed (a function, so the check is read again after every wait). */
function isClosed(): boolean {
  return closed
}

function wait(seconds: number): Promise<void> {
  return new Promise((resolve) => {
    setTimeout(resolve, seconds * 1000)
  })
}

/** Starts the sign-in and then asks every few seconds whether it is done, until done, refused or expired. */
async function setUp(): Promise<void> {
  failure.value = null
  success.value = null
  busy.value = true
  let sessionId = ''
  try {
    const started = await startGraphSetup(props.path, props.from.trim())
    sessionId = started.id
    login.value = started
    const deadline = Date.now() + started.expiresIn * 1000
    while (Date.now() < deadline && !isClosed()) {
      await wait(started.interval)
      if (isClosed()) return
      const outcome = await pollGraphSetup(props.path, started.id)
      if (outcome.status === 'pending') continue
      sessionId = ''
      if (outcome.status !== 'done') throw new Error(outcome.message ?? 'De inlog is niet gelukt.')
      const until = outcome.expiresAt === undefined ? '' : `; het geheim is geldig tot ${new Date(outcome.expiresAt).toLocaleDateString('nl-NL', { dateStyle: 'medium' })}`
      success.value = `Ingesteld voor ${outcome.organization ?? 'je organisatie'}${until}. ${props.next}`
      emit('done')
      return
    }
    if (!isClosed()) throw new Error('De code is verlopen. Start opnieuw.')
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : error instanceof Error ? error.message : 'Onbekende fout'
  } finally {
    if (sessionId !== '') void cancelGraphSetup(props.path, sessionId).catch(() => undefined)
    login.value = null
    busy.value = false
  }
}

onBeforeUnmount(() => {
  closed = true
})
</script>

<template>
  <UiCard title="Automatisch inrichten">
    <div class="stack">
      <slot :busy="busy" />
      <div
        v-if="login"
        class="login"
        role="status"
      >
        <p>
          Open
          <a
            :href="login.verificationUri"
            target="_blank"
            rel="noopener noreferrer"
          >{{ login.verificationUri }}</a>
          en vul deze code in:
        </p>
        <p class="code">
          {{ login.userCode }}
        </p>
        <p class="muted">
          Wachten op je inlog bij Microsoft…
        </p>
      </div>
      <UiAlert
        v-if="success"
        tone="success"
      >
        {{ success }}
      </UiAlert>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="primary"
          :busy="busy"
          @click="setUp"
        >
          Automatisch inrichten met Microsoft
        </UiButton>
      </div>
    </div>
  </UiCard>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-end;
}

.login {
  display: grid;
  gap: 8px;
  padding: 12px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  overflow-wrap: anywhere;
}

.code {
  font-family: ui-monospace, monospace;
  font-size: 1.5rem;
  font-weight: 600;
  letter-spacing: 0.1em;
}
</style>
