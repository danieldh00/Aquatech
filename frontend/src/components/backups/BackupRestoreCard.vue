<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import {
  duration,
  fetchFromDrive,
  fetchRestoreSources,
  openRecordSource,
  removeUpload,
  restoreFull,
  uploadBackup,
  type RestoreSources,
  type SourceChoice,
  type SourceKind,
} from '@/api/backupRestore'
import { fileSize, moment } from '@/api/backups'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Restoring a backup (ADR 0156): choose a backup (a server backup, a week from the schedule, an uploaded file or a
 * file fetched from Google Drive) and either put the whole database back, or open it to restore single records.
 * A full restore asks the password and the word TERUGZETTEN; the server first makes a safety backup and keeps the
 * old data for seven days.
 */

const emit = defineEmits<{ changed: []; opened: [] }>()

const sources = ref<RestoreSources | null>(null)
const loadError = ref<string | null>(null)
const choice = ref('')
const notice = ref<string | null>(null)
const dialog = ref<'volledig' | 'records' | null>(null)
const password = ref('')
const confirmWord = ref('')
const file = ref<File | null>(null)
const hmacFile = ref<File | null>(null)
const sent = ref(0)
const loading = useSubmit()
const uploading = useSubmit()
const fetching = useSubmit()
const restoring = useSubmit()
let timer: ReturnType<typeof setTimeout> | null = null
let polls = 0

const RECENT_SERVER = 10
const PAGE_SIZES = [10, 25, 50] as const
const showAllServer = ref(false)
const drivePage = ref(1)
const drivePageSize = ref(10)
const driveRows = computed(() => (sources.value?.drive.files ?? []).slice((drivePage.value - 1) * drivePageSize.value, drivePage.value * drivePageSize.value))

const options = computed(() => {
  const answer = sources.value
  if (answer === null) return []
  return [
    { value: '', label: 'Kies een back-up…' },
    ...answer.chains.flatMap((chain) =>
      [...chain.backups].reverse().map((backup) => ({ value: `keten|${backup.id}`, label: `Schema: ${moment(backup.made_at)} (${backup.kind}, ${fileSize(backup.size)})` })),
    ),
    // A chosen backup stays in the list when the older ones are hidden again: what goes back is always what the screen shows.
    ...answer.server.filter((backup, index) => showAllServer.value || index < RECENT_SERVER || choice.value === `server|${backup.name}`).map((backup) => ({ value: `server|${backup.name}`, label: `Nachtelijke back-up: ${moment(backup.made_at)} (${fileSize(backup.size)})` })),
    ...answer.uploads.map((upload) => ({ value: `bestand|${upload.name}`, label: `Geüpload: ${upload.label || upload.name} (${fileSize(upload.size)})` })),
  ]
})

const chosen = computed<SourceChoice | null>(() => {
  const [source, ...rest] = choice.value.split('|')
  const name = rest.join('|')
  return source !== undefined && name !== '' && ['server', 'bestand', 'keten'].includes(source) ? { source: source as SourceKind, name } : null
})

/** The chosen backup as the list names it (kind, date and size), for the dialogs. */
const chosenLabel = computed(() => options.value.find((option) => option.value === choice.value)?.label ?? chosen.value?.name ?? '')

const restore = computed(() => sources.value?.restore ?? null)
const busyHost = computed(() => sources.value?.pending != null || restore.value?.state === 'bezig' || sources.value?.drive.fetch?.state === 'bezig')
const driveColumns = [
  { key: 'made', label: 'Gemaakt' },
  { key: 'size', label: 'Grootte', align: 'right' as const, width: 'small' as const },
  { key: 'hmac', label: 'Controlebestand', width: 'small' as const },
  { key: 'action', label: '', width: 'small' as const },
]
const stepColumns = [
  { key: 'name', label: 'Stap' },
  { key: 'time', label: 'Duur', align: 'right' as const, width: 'small' as const },
  { key: 'ok', label: 'Uitslag', width: 'small' as const },
]

async function load(): Promise<void> {
  await loading.run(async () => {
    sources.value = await fetchRestoreSources()
    loadError.value = null
  })
  if (loading.error.value) loadError.value = loading.error.value
  follow()
}

const MAX_POLLS = 360

/** While the server works on something, look again every five seconds (at most half an hour). */
function follow(): void {
  if (timer !== null) clearTimeout(timer)
  if (!busyHost.value || polls >= MAX_POLLS) return
  timer = setTimeout(() => {
    polls++
    void fetchRestoreSources()
      .then((answer) => {
        const wasRestoring = restore.value?.state === 'bezig'
        sources.value = answer
        if (wasRestoring && answer.restore?.state !== 'bezig') emit('changed')
      })
      // A failed check is expected while a restore stops the app: keep looking.
      .catch(() => undefined)
      .finally(follow)
  }, 5000)
}

onMounted(load)
onBeforeUnmount(() => {
  polls = MAX_POLLS // a check that is still running plans no next one
  if (timer !== null) clearTimeout(timer)
})

function pickFile(event: Event, target: 'dump' | 'hmac'): void {
  const picked = (event.target as HTMLInputElement).files?.[0] ?? null
  if (target === 'dump') file.value = picked
  else hmacFile.value = picked
}

async function upload(): Promise<void> {
  const picked = file.value
  if (picked === null) return
  notice.value = null
  sent.value = 0
  const ok = await uploading.run(async () => {
    const done = await uploadBackup(picked, hmacFile.value, (bytes) => {
      sent.value = bytes
    })
    await load()
    choice.value = `bestand|${done.name}`
  })
  if (ok) notice.value = 'De back-up is geüpload en staat klaar om terug te zetten.'
}

async function fetchDrive(fileId: string): Promise<void> {
  notice.value = null
  const ok = await fetching.run(async () => {
    await fetchFromDrive(fileId)
    await load()
  })
  if (ok) notice.value = 'De back-up wordt van Google Drive opgehaald. Daarna staat hij in de keuzelijst als "Geüpload".'
}

async function forget(name: string): Promise<void> {
  await fetching.run(async () => {
    await removeUpload(name)
    if (choice.value === `bestand|${name}`) choice.value = ''
    await load()
  })
}

function ask(kind: 'volledig' | 'records'): void {
  password.value = ''
  confirmWord.value = ''
  dialog.value = kind
}

async function confirm(): Promise<void> {
  const picked = chosen.value
  const kind = dialog.value
  if (picked === null || kind === null) return
  const ok = await restoring.run(() => (kind === 'volledig' ? restoreFull(picked, password.value, confirmWord.value) : openRecordSource(picked, password.value)))
  if (ok) {
    dialog.value = null
    password.value = ''
    notice.value =
      kind === 'volledig'
        ? 'Het terugzetten is gestart. De app is een paar minuten in onderhoud en daarna weer gewoon te gebruiken.'
        : 'De back-up wordt geopend. Daarna kun je hieronder records zoeken en terugzetten.'
    polls = 0
    await load()
    if (kind === 'records') emit('opened')
  }
}

function driveKey(row: { id: string }): string {
  return row.id
}

function stepKey(row: { name: string }): string {
  return row.name
}
</script>

<template>
  <UiCard title="Back-up terugzetten">
    <p class="muted">
      Kies een back-up en zet de hele database terug, of open hem om losse klanten, artikelen, leveranciers, offertes
      of werkorders terug te zetten. Bij volledig terugzetten maakt de server eerst een veiligheidsback-up en bewaart
      hij de huidige gegevens nog zeven dagen. Daarna draait alles weer zonder dat er iets aangepast hoeft te worden.
    </p>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="uploading.error.value || fetching.error.value"
      tone="error"
    >
      {{ uploading.error.value ?? fetching.error.value }}
    </UiAlert>

    <template v-if="sources !== null">
      <UiAlert
        v-if="!sources.configured"
        tone="warning"
      >
        Terugzetten vanuit de app is op deze server nog niet ingericht (servertaak 0009).
      </UiAlert>

      <div
        v-if="restore !== null"
        class="restore-state"
      >
        <p>
          Laatste keer volledig teruggezet:
          <UiPill :tone="restore.state === 'geslaagd' ? 'success' : restore.state === 'bezig' ? 'info' : 'danger'">
            {{ { bezig: 'Bezig', geslaagd: 'Geslaagd', mislukt: 'Mislukt', geweigerd: 'Geweigerd' }[restore.state] ?? restore.state }}
          </UiPill>
          <span class="muted"> {{ moment(restore.started_at) }}, {{ restore.backup }}.</span>
        </p>
        <p v-if="restore.message !== ''">
          {{ restore.message }}
        </p>
        <p
          v-if="restore.safety_backup !== ''"
          class="muted"
        >
          Veiligheidsback-up van daarvoor: {{ restore.safety_backup }}.
        </p>
        <UiTable
          v-if="restore.steps.length > 0"
          :columns="stepColumns"
          :rows="restore.steps"
          :row-key="stepKey"
          caption="Stappen van het terugzetten"
          empty="Geen stappen."
        >
          <template #cell-time="{ row }">
            {{ duration(row.seconds) || '< 1 s' }}
          </template>
          <template #cell-ok="{ row }">
            {{ row.ok ? '✓ Goed' : '✗ Fout' }}
          </template>
        </UiTable>
      </div>

      <UiFormGrid :columns="1">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Back-up"
          hint="Schema = de wekelijkse en dagelijkse back-ups; nachtelijk = de extra back-up per nacht; geüpload = zelf toegevoegd of van Google Drive."
        >
          <UiSelect
            :id="id"
            v-model="choice"
            :options="options"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <label
          v-if="sources.server.length > RECENT_SERVER"
          class="toggle"
        >
          <input
            v-model="showAllServer"
            type="checkbox"
          >
          <span class="toggle-label">Alle {{ sources.server.length }} nachtelijke back-ups tonen (nu de nieuwste {{ RECENT_SERVER }})</span>
        </label>
      </UiFormGrid>
      <div class="actions">
        <UiButton
          :disabled="chosen === null || busyHost || !sources.configured"
          @click="ask('records')"
        >
          Openen om records terug te zetten
        </UiButton>
        <UiButton
          variant="danger"
          :disabled="chosen === null || busyHost || !sources.configured"
          @click="ask('volledig')"
        >
          Volledig terugzetten…
        </UiButton>
      </div>

      <h3 class="sub">
        Back-up uploaden
      </h3>
      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy }"
          label="Back-upbestand (.dump.enc)"
          hint="Bijvoorbeeld gedownload van Google Drive. Hoogstens 4 GB."
        >
          <input
            :id="id"
            :aria-describedby="describedBy"
            class="file"
            type="file"
            accept=".enc"
            @change="pickFile($event, 'dump')"
          >
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Controlebestand (.hmac, optioneel)"
          hint="Hiermee controleert de server dat het bestand onderweg niet veranderd is."
        >
          <input
            :id="id"
            :aria-describedby="describedBy"
            class="file"
            type="file"
            accept=".hmac"
            @change="pickFile($event, 'hmac')"
          >
        </UiField>
      </UiFormGrid>
      <div class="actions">
        <span
          v-if="uploading.busy.value && file !== null"
          class="muted"
        >
          {{ fileSize(sent) }} van {{ fileSize(file.size) }}…
        </span>
        <UiButton
          :busy="uploading.busy.value"
          :disabled="file === null || !sources.configured"
          @click="upload"
        >
          Uploaden
        </UiButton>
      </div>
      <ul
        v-if="sources.uploads.length > 0"
        class="uploads"
      >
        <li
          v-for="item in sources.uploads"
          :key="item.name"
        >
          {{ item.label || item.name }} ({{ fileSize(item.size) }}, {{ item.hmac ? 'met controlebestand' : 'zonder controlebestand' }})
          <UiButton
            variant="danger"
            @click="forget(item.name)"
          >
            Verwijderen
          </UiButton>
        </li>
      </ul>

      <h3 class="sub">
        Van Google Drive
      </h3>
      <p
        v-if="!sources.drive.connected"
        class="muted"
      >
        Google Drive is niet gekoppeld.
      </p>
      <UiAlert
        v-else-if="sources.drive.error !== ''"
        tone="error"
      >
        {{ sources.drive.error }}
      </UiAlert>
      <template v-else>
        <p
          v-if="sources.drive.fetch !== null"
          class="muted"
        >
          Ophalen van {{ sources.drive.fetch.label }}:
          {{ { bezig: 'bezig…', klaar: 'klaar.', mislukt: `mislukt. ${sources.drive.fetch.message}` }[sources.drive.fetch.state] ?? sources.drive.fetch.state }}
        </p>
        <UiTable
          :columns="driveColumns"
          :rows="driveRows"
          :row-key="driveKey"
          caption="Back-ups op Google Drive"
          empty="Geen back-ups op Google Drive."
        >
          <template #cell-made="{ row }">
            {{ moment(row.made_at) || row.name }}
          </template>
          <template #cell-size="{ row }">
            {{ fileSize(row.size) }}
          </template>
          <template #cell-hmac="{ row }">
            {{ row.hmac ? 'Ja' : 'Ontbreekt' }}
          </template>
          <template #cell-action="{ row }">
            <UiButton
              variant="ghost"
              :busy="fetching.busy.value"
              :disabled="busyHost"
              @click="fetchDrive(row.id)"
            >
              Ophalen
            </UiButton>
          </template>
        </UiTable>
        <UiPager
          v-model:page="drivePage"
          v-model:page-size="drivePageSize"
          :total="sources.drive.files.length"
          :page-sizes="PAGE_SIZES"
        />
      </template>
    </template>

    <UiDialog
      :open="dialog !== null"
      :title="dialog === 'volledig' ? 'Hele database terugzetten' : 'Back-up openen voor records'"
      @update:open="(value) => { if (!value) dialog = null }"
    >
      <form
        novalidate
        @submit.prevent="confirm"
      >
        <p class="chosen">
          Gekozen back-up: <strong>{{ chosenLabel }}</strong>
        </p>
        <UiAlert
          v-if="dialog === 'volledig'"
          tone="warning"
        >
          Alle gegevens gaan terug naar de stand van deze back-up. Wat daarna is ingevoerd, staat dan niet meer in de
          app (de server bewaart het nog zeven dagen). De app is een paar minuten in onderhoud.
        </UiAlert>
        <p
          v-else
          class="muted"
        >
          De server opent de back-up vier uur lang naast de huidige gegevens. Er verandert niets tot je een record
          terugzet.
        </p>
        <UiAlert
          v-if="restoring.error.value"
          tone="error"
        >
          {{ restoring.error.value }}
        </UiAlert>
        <UiFormGrid :columns="1">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Je wachtwoord"
            :error="restoring.fieldError('password')"
          >
            <UiInput
              :id="id"
              v-model="password"
              type="password"
              autocomplete="current-password"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-if="dialog === 'volledig'"
            v-slot="{ id, describedBy, invalid }"
            label="Typ TERUGZETTEN"
            :error="restoring.fieldError('confirm')"
          >
            <UiInput
              :id="id"
              v-model="confirmWord"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </UiFormGrid>
        <div class="actions">
          <UiButton @click="dialog = null">
            Annuleren
          </UiButton>
          <UiButton
            type="submit"
            :variant="dialog === 'volledig' ? 'danger' : 'primary'"
            :busy="restoring.busy.value"
            :disabled="password === '' || (dialog === 'volledig' && confirmWord !== 'TERUGZETTEN')"
          >
            {{ dialog === 'volledig' ? 'Terugzetten' : 'Openen' }}
          </UiButton>
        </div>
      </form>
    </UiDialog>
  </UiCard>
</template>

<style scoped>
.muted {
  color: var(--color-text-muted);
}

.chosen {
  margin: 0 0 12px;
  overflow-wrap: anywhere;
}

.sub {
  margin: 20px 0 8px;
  font-size: 1rem;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: flex-end;
  margin: 12px 0;
}

.file {
  min-height: var(--target-min);
  max-width: 100%;
}

.uploads {
  margin: 0;
  padding: 0;
  list-style: none;
  overflow-wrap: anywhere;
}

.restore-state {
  margin-bottom: 12px;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

.toggle input {
  min-height: var(--target-min);
  max-width: 100%;
}
</style>
