<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef } from 'vue'
import { useRoute } from 'vue-router'

import {
  disconnectDrive,
  drivePreload,
  fetchDrive,
  fileSize,
  moment,
  saveDrive,
  startDriveConnect,
  syncDrive,
  testDrive,
  type DriveBackup,
  type DriveEvent,
} from '@/api/backups'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Section "Google Drive" of Beheer > Systeem > Back-ups (ADR 0115, TAK-0316; the connection moved here from Beheer >
 * Koppelingen so all back-up management is on one page): a copy of the server back-ups on Google Drive with an own Google
 * app (OAuth, scope drive.file: the app only sees the files it made). Client ID and secret, return address, folder,
 * how long a copy stays on Drive, connecting and disconnecting, "Nu uploaden", a test, what is on Drive and the log.
 * The secret and the token are never shown. As Beheer > Systeem > Back-ups naar Google Drive in the old app.
 */

interface DriveForm {
  enabled: boolean
  client_id: string
  client_secret: string
  redirect_uri: string
  folder_name: string
  keep_days: string
  password: string
}

const route = useRoute()
const section = useTemplateRef<HTMLElement>('section')
const drive = ref<DriveBackup | null>(null)
const form = ref<DriveForm | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const testMessage = ref<{ ok: boolean; text: string } | null>(null)
const saving = useSubmit()
const acting = useSubmit()

const eventColumns = [
  { key: 'at', label: 'Moment', width: 'medium' as const },
  { key: 'kind', label: 'Soort', width: 'small' as const },
  { key: 'ok', label: 'Uitkomst', width: 'small' as const },
  { key: 'message', label: 'Melding' },
]
const uploadColumns = [
  { key: 'name', label: 'Bestand' },
  { key: 'size', label: 'Grootte', align: 'right' as const, width: 'small' as const },
  { key: 'at', label: 'Geüpload', width: 'medium' as const },
]

const connected = computed(() => drive.value?.connected === true)
const busy = computed(() => saving.busy.value || acting.busy.value)

function fill(answer: DriveBackup): void {
  drive.value = answer
  form.value = {
    enabled: answer.enabled,
    client_id: answer.client_id,
    client_secret: '',
    redirect_uri: answer.redirect_uri,
    folder_name: answer.folder_name,
    keep_days: String(answer.keep_days),
    password: '',
  }
}

onMounted(async () => {
  // The router does not scroll to a hash: after the Google return or an old bookmark, bring this section into view
  // (also when the load fails, so the error shows).
  if (route.hash === '#drive') {
    await nextTick()
    section.value?.scrollIntoView()
  }
  if (route.query.drive === 'verbonden') notice.value = 'Verbonden met Google Drive.'
  try {
    fill(await drivePreload.take())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

function setEnabled(event: Event): void {
  if (form.value !== null) form.value = { ...form.value, enabled: (event.target as HTMLInputElement).checked }
}

async function submit(): Promise<void> {
  const current = form.value
  if (current === null) return
  notice.value = null
  testMessage.value = null
  const ok = await saving.run(async () => {
    fill(await saveDrive({
      enabled: current.enabled,
      client_id: current.client_id.trim(),
      client_secret: current.client_secret.trim(),
      redirect_uri: current.redirect_uri.trim(),
      folder_name: current.folder_name.trim(),
      keep_days: Number(current.keep_days),
      ...(current.password === '' ? {} : { password: current.password }),
    }))
  })
  if (ok) notice.value = 'De instellingen van de Drive-kopie zijn opgeslagen.'
}

async function connect(): Promise<void> {
  notice.value = null
  await acting.run(async () => {
    const { url } = await startDriveConnect()
    window.location.assign(url)
  })
}

async function disconnect(): Promise<void> {
  notice.value = null
  testMessage.value = null
  const ok = await acting.run(async () => {
    const answer = await disconnectDrive(form.value?.password ?? '')
    fill(answer.drive)
    notice.value = answer.revoked
      ? 'Verbinding verbroken en de toestemming bij Google ingetrokken. De back-ups op Drive blijven staan.'
      : 'Verbinding verbroken. De toestemming bij Google kon niet worden ingetrokken: doe dat zelf in je Google-account.'
  })
  if (!ok) notice.value = null
}

async function uploadNow(): Promise<void> {
  notice.value = null
  const ok = await acting.run(async () => {
    await syncDrive()
  })
  if (ok) notice.value = 'Het uploaden is gestart. Ververs het logboek straks om de uitkomst te zien.'
}

async function check(): Promise<void> {
  notice.value = null
  testMessage.value = null
  await acting.run(async () => {
    try {
      const answer = await testDrive()
      fill(answer.drive)
      testMessage.value = { ok: answer.ok, text: answer.message }
    } catch (error) {
      if (error instanceof ApiError && error.status === 422) {
        fill(await fetchDrive())
        testMessage.value = { ok: false, text: error.userMessage }
        return
      }
      throw error
    }
  })
}

async function refresh(): Promise<void> {
  await acting.run(async () => {
    fill(await fetchDrive())
  })
}

function eventKey(row: DriveEvent): string {
  return `${row.at}-${row.kind}-${row.message}`
}

function uploadKey(row: { name: string }): string {
  return row.name
}

const kinds: Record<string, string> = {
  upload: 'Upload', opruimen: 'Opruimen', test: 'Test', verbinden: 'Verbinden', verbreken: 'Verbreken', overname: 'Overname',
}
</script>

<template>
  <section
    id="drive"
    ref="section"
    class="stack"
    aria-labelledby="drive-title"
  >
    <h2
      id="drive-title"
      class="section-title"
    >
      Google Drive
    </h2>
    <p class="muted">
      Een kopie van de versleutelde serverback-ups op Google Drive, met een eigen Google-app.
    </p>

    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De koppeling kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="drive === null">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value || acting.error.value"
      tone="error"
    >
      {{ saving.error.value ?? acting.error.value }}
    </UiAlert>

    <template v-if="drive !== null && form !== null">
      <UiAlert
        v-if="drive.state.redirect_changed"
        tone="warning"
      >
        Het terugkeeradres is veranderd met de nieuwe app. Zet in de Google Cloud Console bij deze app het adres
        <code class="address">{{ drive.effective_redirect }}</code> bij de toegestane redirect URI's. De verbinding
        zelf blijft werken; bij opnieuw verbinden is het nieuwe adres nodig.
      </UiAlert>
      <UiAlert
        v-if="drive.state.needs_reconnect"
        tone="warning"
      >
        De verbinding met Google is verlopen of ingetrokken: verbind opnieuw.
      </UiAlert>
      <UiAlert
        v-if="testMessage"
        :tone="testMessage.ok ? 'success' : 'error'"
      >
        {{ testMessage.text }}
      </UiAlert>

      <UiCard title="Verbinding">
        <p>
          <UiPill :tone="connected ? (drive.state.needs_reconnect ? 'danger' : 'success') : 'neutral'">
            {{ connected ? (drive.state.needs_reconnect ? 'Opnieuw verbinden' : 'Verbonden') : 'Niet verbonden' }}
          </UiPill>
          <span
            v-if="connected && drive.state.account"
            class="muted"
          > met {{ drive.state.account }}</span>
        </p>
        <p
          v-if="connected && drive.state.connected_at"
          class="muted"
        >
          Sinds {{ moment(drive.state.connected_at) }}{{ drive.state.connected_by ? ` door ${drive.state.connected_by}` : '' }}.
          Map op Drive: {{ drive.state.folder_name || drive.folder_name }}.
        </p>
        <p
          v-if="drive.state.last_ok_at || drive.state.last_fail_at"
          class="muted"
        >
          <span v-if="drive.state.last_ok_at">Laatst gelukt: {{ moment(drive.state.last_ok_at) }}. </span>
          <span v-if="drive.state.last_fail_at">Laatst mislukt: {{ moment(drive.state.last_fail_at) }}.</span>
        </p>
        <div class="actions">
          <UiButton
            v-if="connected"
            :busy="acting.busy.value"
            :disabled="busy"
            @click="check"
          >
            Verbinding testen
          </UiButton>
          <UiButton
            v-if="connected"
            :disabled="busy"
            @click="uploadNow"
          >
            Nu uploaden
          </UiButton>
          <UiButton
            v-if="connected"
            variant="danger"
            :disabled="busy"
            @click="disconnect"
          >
            Verbinding verbreken
          </UiButton>
          <UiButton
            v-if="!connected || drive.state.needs_reconnect"
            variant="primary"
            :disabled="busy || !drive.configured"
            @click="connect"
          >
            {{ connected ? 'Opnieuw verbinden' : 'Verbinden met Google' }}
          </UiButton>
        </div>
        <p
          v-if="!drive.configured"
          class="muted"
        >
          Vul eerst hieronder de gegevens van de Google-app in en sla ze op.
        </p>
      </UiCard>

      <form
        class="settings"
        novalidate
        @submit.prevent="submit"
      >
        <UiCard title="Instellingen">
          <UiFormGrid>
            <label class="toggle full">
              <input
                type="checkbox"
                name="enabled"
                :checked="form.enabled"
                @change="setEnabled"
              >
              <span class="toggle-label">Elk uur nieuwe back-ups naar Google Drive kopiëren</span>
            </label>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Client ID"
              hint="Uit de Google Cloud Console (OAuth-client, type webapplicatie)."
              :error="saving.fieldError('client_id')"
            >
              <UiInput
                :id="id"
                v-model="form.client_id"
                :described-by="describedBy"
                :invalid="invalid"
                :disabled="connected"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Client secret"
              :hint="drive.secret_set ? 'Ingesteld. Leeg laten om het te houden.' : 'Nog niet ingesteld.'"
              :error="saving.fieldError('client_secret')"
            >
              <UiInput
                :id="id"
                v-model="form.client_secret"
                type="password"
                :described-by="describedBy"
                :invalid="invalid"
                :disabled="connected"
                autocomplete="new-password"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Redirect URI"
              :hint="`Leeg = ${drive.default_redirect || 'het openbare adres van de app (Beheer > Instellingen)'}. Zet dit adres ook in de Google Cloud Console.`"
              :error="saving.fieldError('redirect_uri')"
            >
              <UiInput
                :id="id"
                v-model="form.redirect_uri"
                type="url"
                :described-by="describedBy"
                :invalid="invalid"
                :disabled="connected"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Map op Google Drive"
              :error="saving.fieldError('folder_name')"
            >
              <UiInput
                :id="id"
                v-model="form.folder_name"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Bewaartermijn op Drive (dagen)"
              hint="Oudere kopieën worden op Drive gewist; de nieuwste drie per database blijven altijd staan."
              :error="saving.fieldError('keep_days')"
            >
              <UiInput
                :id="id"
                v-model="form.keep_days"
                type="number"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Wachtwoord"
              hint="Nodig om de kopie uit te zetten, minder dagen te bewaren, de Google-app of map te wijzigen terwijl de kopie aan staat, of de verbinding te verbreken."
              :error="saving.fieldError('password') ?? acting.fieldError('password')"
            >
              <UiInput
                :id="id"
                v-model="form.password"
                type="password"
                autocomplete="current-password"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
          <p
            v-if="connected"
            class="muted"
          >
            Client ID, secret en redirect URI wijzig je pas na het verbreken van de verbinding.
          </p>
          <div class="actions">
            <UiButton
              type="submit"
              variant="primary"
              :busy="saving.busy.value"
            >
              Opslaan
            </UiButton>
          </div>
        </UiCard>
      </form>

      <UiCard title="Op Google Drive gezet">
        <UiTable
          :columns="uploadColumns"
          :rows="drive.state.uploaded"
          :row-key="uploadKey"
          caption="Op Google Drive gezet"
          empty="Nog niets geüpload."
        >
          <template #cell-size="{ row }">
            {{ fileSize(row.size) }}
          </template>
          <template #cell-at="{ row }">
            {{ moment(row.at) }}
          </template>
        </UiTable>
      </UiCard>

      <UiCard title="Logboek">
        <template #actions>
          <UiButton
            variant="ghost"
            :disabled="busy"
            @click="refresh"
          >
            Verversen
          </UiButton>
        </template>
        <UiTable
          :columns="eventColumns"
          :rows="drive.state.events"
          :row-key="eventKey"
          caption="Logboek van de Drive-kopie"
          empty="Nog geen gebeurtenissen."
        >
          <template #cell-at="{ row }">
            {{ moment(row.at) }}
          </template>
          <template #cell-kind="{ row }">
            {{ kinds[row.kind] ?? row.kind }}
          </template>
          <template #cell-ok="{ row }">
            <UiPill :tone="row.ok ? 'success' : 'danger'">
              {{ row.ok ? 'Gelukt' : 'Mislukt' }}
            </UiPill>
          </template>
        </UiTable>
      </UiCard>

    </template>
  </section>
</template>

<style scoped>
.stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.section-title {
  margin: 8px 0 0;
  font-size: 1.25rem;
}

.muted {
  color: var(--color-text-muted);
}

.address {
  overflow-wrap: anywhere;
}

/* A long address in a hint (the redirect URI) wraps instead of widening the page on a phone. */
.settings :deep(.ui-field__hint) {
  overflow-wrap: anywhere;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
  margin-top: 12px;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

.full {
  grid-column: 1 / -1;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.toggle input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.toggle-label {
  font-weight: 500;
}
</style>
