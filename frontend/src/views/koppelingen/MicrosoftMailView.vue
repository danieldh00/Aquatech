<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { fetchMailStatus, sendTestMail, type MailSource, type MailStatus } from '@/api/settings'
import MicrosoftSetup from '@/components/settings/MicrosoftSetup.vue'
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

/** The setup stored new values: the manual form reloads them. */
function onSetUp(): void {
  formKey.value += 1
  void loadMailStatus()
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
</script>

<template>
  <UiPageHeader
    title="Microsoft 365 (mail)"
    subtitle="De app verstuurt mail via Microsoft Graph uit een postvak van je eigen Microsoft 365-omgeving."
  />

  <div class="stack">
    <MicrosoftSetup
      v-slot="{ busy }"
      path="/api/admin/mail/graph-setup"
      :from="sender"
      next="Stuur nu een testmail."
      @done="onSetUp"
    >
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
    </MicrosoftSetup>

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
          v-if="mailStatus?.delivery === 'test'"
          tone="info"
        >
          Dit is een testomgeving. Alleen mail die iemand zelf met een knop verstuurt, gaat echt weg. Mail die het systeem uit zichzelf verstuurt, komt alleen in het serverlogboek.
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
</style>
