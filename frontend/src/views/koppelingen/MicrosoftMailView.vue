<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  cancelGraphSetup,
  fetchMailStatus,
  pollGraphSetup,
  sendTestMail,
  startGraphSetup,
  type GraphLogin,
  type MailSource,
  type MailStatus,
} from '@/api/settings'
import SettingsForm, { type SettingsSection } from '@/components/settings/SettingsForm.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Koppelingen > Microsoft 365 (mail), as the old app (hub/frontend/beheer/mail.js): "Automatisch inrichten"
 * signs the administrator in at Microsoft with a code and a link; the server then creates the app registration, the
 * Mail.Send permission and a client secret itself and stores them. The manual fields stay for an own app registration.
 */

const sections: SettingsSection[] = [
  {
    title: 'Handmatig (eigen app-registratie)',
    fields: [
      { key: 'mailGraphTenantId', label: 'Tenant-id', hint: 'Directory (tenant) ID of domeinnaam van Microsoft Entra.' },
      { key: 'mailGraphClientId', label: 'Client-id', hint: 'Application (client) ID van de app-registratie.' },
      { key: 'mailSender', label: 'Afzender', hint: 'Het postvak waaruit de mail vertrekt, bijv. info@example.nl.' },
      { key: 'mailGraphSecret', label: 'Clientgeheim', hint: 'Wordt versleuteld bewaard. Zonder alle vier geldt de instelling van de server.' },
      { key: 'mailGraphSecretUntil', label: 'Geheim geldig tot', date: true, hint: 'De einddatum die Microsoft Entra bij het geheim toont. Bewaking waarschuwt een maand van tevoren. Bij automatisch inrichten wordt deze ingevuld.' },
    ],
  },
]

const mailStatus = ref<MailStatus | null>(null)
const mailSource = computed<MailSource | null>(() => mailStatus.value?.source ?? null)
const mailNotice = ref<string | null>(null)
const testing = useSubmit()
/** Bumped after the automatic setup so the manual form reloads the new values. */
const formKey = ref(0)

const sender = ref('')
const login = ref<GraphLogin | null>(null)
const busy = ref(false)
const setupError = ref<string | null>(null)
const setupState = ref<string | null>(null)
const setupDone = ref<string | null>(null)
/** Set when the screen closes: the polling loop then stops (the server session expires by itself). */
let closed = false

/** Whether the screen was closed (a function, so the check is read again after every wait). */
function isClosed(): boolean {
  return closed
}

const mailSourceText: Record<MailSource, string> = {
  settings: 'De mail gaat via de gegevens van deze koppeling.',
  environment: 'De mail gaat via de instelling op de server (hier is niet alles ingevuld).',
  none: 'De mail is nog niet ingesteld: er gaat geen mail uit.',
}

/** Until when the secret in use works; a warning in the last month and when the day is unknown, as mail then stops without notice. */
const secretText = computed<{ tone: 'info' | 'warning'; text: string } | null>(() => {
  if (mailStatus.value?.source !== 'settings') return null
  const until = mailStatus.value.secret_until
  if (until === null || until === undefined) return { tone: 'warning', text: 'Tot wanneer het clientgeheim geldig is, is niet bekend. Vul de einddatum hierboven in, dan waarschuwt Bewaking op tijd.' }
  const day = new Date(`${until}T12:00:00`)
  const text = `Het clientgeheim is geldig tot ${day.toLocaleDateString('nl-NL', { dateStyle: 'long' })}.`
  return day.getTime() - Date.now() > 30 * 86_400_000 ? { tone: 'info', text } : { tone: 'warning', text: `${text} Richt de koppeling op tijd opnieuw in: daarna gaat er geen mail meer uit.` }
})

/** One sentence about the automatic take-over from the old app, or nothing when it did not run. */
const importText = computed<string | null>(() => {
  const taken = mailStatus.value?.import
  if (taken === null || taken === undefined) return null
  const when = taken.at === null ? '' : ` op ${new Date(taken.at).toLocaleDateString('nl-NL', { dateStyle: 'medium' })}`
  if (!taken.complete) return `De oude app had geen bruikbare Microsoft Graph-gegevens (gecontroleerd${when}); richt de koppeling hierboven in.`
  if (taken.secret !== 'imported') return `Gegevens overgenomen uit de oude app${when}, maar zonder clientgeheim; richt de koppeling opnieuw in.`
  return `Overgenomen uit de oude app${when}.`
})

async function loadMailStatus(): Promise<void> {
  try {
    mailStatus.value = await fetchMailStatus()
  } catch {
    mailStatus.value = null
  }
}

function wait(seconds: number): Promise<void> {
  return new Promise((resolve) => {
    setTimeout(resolve, seconds * 1000)
  })
}

/** Starts the sign-in and then asks every few seconds whether it is done, until done, refused or expired. */
async function setUp(): Promise<void> {
  setupError.value = null
  setupState.value = null
  setupDone.value = null
  busy.value = true
  let sessionId = ''
  try {
    const started = await startGraphSetup(sender.value.trim())
    sessionId = started.id
    login.value = started
    setupState.value = 'Wachten op je inlog bij Microsoft…'
    const deadline = Date.now() + started.expiresIn * 1000
    while (Date.now() < deadline && !isClosed()) {
      await wait(started.interval)
      if (isClosed()) return
      const outcome = await pollGraphSetup(started.id)
      if (outcome.status === 'pending') continue
      if (outcome.status === 'done') {
        sessionId = ''
        const until = outcome.expiresAt === undefined ? '' : `; het geheim is geldig tot ${new Date(outcome.expiresAt).toLocaleDateString('nl-NL', { dateStyle: 'medium' })}`
        setupDone.value = `Ingesteld voor ${outcome.organization ?? 'je organisatie'}${until}. Stuur nu een testmail.`
        formKey.value += 1
        void loadMailStatus()
        return
      }
      sessionId = ''
      throw new Error(outcome.message ?? 'De inlog is niet gelukt.')
    }
    if (!isClosed()) throw new Error('De code is verlopen. Start opnieuw.')
  } catch (error) {
    setupError.value = error instanceof ApiError ? error.userMessage : error instanceof Error ? error.message : 'Onbekende fout'
  } finally {
    if (sessionId !== '') void cancelGraphSetup(sessionId).catch(() => undefined)
    login.value = null
    setupState.value = null
    busy.value = false
  }
}

async function testMail(): Promise<void> {
  mailNotice.value = null
  await testing.run(async () => {
    mailNotice.value = await sendTestMail()
  })
}

onMounted(() => {
  void loadMailStatus()
})

onBeforeUnmount(() => {
  closed = true
})

</script>

<template>
  <UiPageHeader
    title="Microsoft 365 (mail)"
    subtitle="De app verstuurt mail via Microsoft Graph uit een postvak van je eigen Microsoft 365-omgeving."
  />

  <div class="stack">
    <UiCard title="Automatisch inrichten">
      <div class="stack">
        <p class="muted">
          Log in met een Microsoft-beheerdersaccount (Globale beheerder). De app maakt dan zelf de app-registratie
          "AquaTech Hub mail", de machtiging Mail.Send en een clientgeheim aan en slaat ze versleuteld op. Je inlog wordt
          alleen hiervoor gebruikt en niet bewaard.
        </p>
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy }"
            class="full"
            label="Afzender"
            hint="Het postvak waaruit de mail vertrekt, bijv. info@example.nl. Leeg = de huidige afzender houden."
          >
            <UiInput
              :id="id"
              v-model="sender"
              type="email"
              inputmode="email"
              autocomplete="off"
              :described-by="describedBy"
              :disabled="busy"
            />
          </UiField>
        </UiFormGrid>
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
          <p
            v-if="setupState"
            class="muted"
          >
            {{ setupState }}
          </p>
        </div>
        <UiAlert
          v-if="setupDone"
          tone="success"
        >
          {{ setupDone }}
        </UiAlert>
        <UiAlert
          v-if="setupError"
          tone="error"
        >
          {{ setupError }}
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

    <SettingsForm
      :key="formKey"
      :sections="sections"
      @saved="loadMailStatus"
    />

    <UiCard title="Testmail">
      <div class="stack">
        <p class="muted">
          {{ mailSource === null ? 'Stuur een testmail naar je eigen adres om de mail te controleren.' : mailSourceText[mailSource] }}
          Stuur eerst een testmail voordat je gebruikers uitnodigt.
        </p>
        <p
          v-if="importText"
          class="muted"
        >
          {{ importText }}
        </p>
        <UiAlert
          v-if="secretText"
          :tone="secretText.tone"
        >
          {{ secretText.text }}
        </UiAlert>
        <UiAlert
          v-if="mailStatus?.delivery === 'log'"
          tone="warning"
        >
          De server verstuurt nu geen mail: alles wordt alleen in het serverlogboek geschreven (mailer <code>log</code>). Een testmail komt dus niet aan.
        </UiAlert>
        <UiAlert
          v-if="mailNotice"
          tone="success"
        >
          {{ mailNotice }}
        </UiAlert>
        <UiAlert
          v-if="testing.error.value"
          tone="error"
        >
          {{ testing.error.value }}
        </UiAlert>
        <div class="actions">
          <UiButton
            :busy="testing.busy.value"
            :disabled="mailSource === 'none'"
            @click="testMail"
          >
            Testmail sturen
          </UiButton>
        </div>
      </div>
    </UiCard>
  </div>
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
