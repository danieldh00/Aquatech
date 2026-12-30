<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import {
  backupsPreload,
  downloadRestoreTest,
  fetchBackups,
  fileSize,
  moment,
  runCheck,
  saveCheck,
  WEEKDAYS,
  type BackupsOverview,
  type CheckRun,
  type ServerBackup,
} from '@/api/backups'
import { ApiError } from '@/api/errors'
import BackupRestoreCard from '@/components/backups/BackupRestoreCard.vue'
import BackupScheduleCard from '@/components/backups/BackupScheduleCard.vue'
import DriveSection from '@/components/backups/DriveSection.vue'
import RecordRestoreCard from '@/components/backups/RecordRestoreCard.vue'
import RestoreLossCard from '@/components/backups/RestoreLossCard.vue'
import PullTokenCard from '@/components/backups/PullTokenCard.vue'
import RestoreTestCard from '@/components/backups/RestoreTestCard.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UiTabs from '@/components/ui/UiTabs.vue'
import { useListAddress } from '@/composables/useListAddress'

/**
 * Beheer > Systeem > Back-ups (ADR 0114, 0115, 0156): the back-up schedule (weekly full, daily incremental), the
 * encrypted server dumps, restoring (the whole database or single records, from the server, an upload or Google
 * Drive), the full-system restore test with its timed steps and history, the copy on Google Drive (connection, settings, log; TAK-0316) and its weekly
 * check. The app only asks; the server (servertaken 0007, 0009) does the work.
 */

type Tab = 'overzicht' | 'terugzetten' | 'hersteltest' | 'drive'
const TABS: [Tab, string][] = [
  ['overzicht', 'Overzicht'],
  ['terugzetten', 'Terugzetten'],
  ['hersteltest', 'Hersteltest'],
  ['drive', 'Google Drive'],
]
const route = useRoute()
const router = useRouter()
/** The open tab follows the address hash (#terugzetten, #hersteltest, #drive), so links and the Google return land on the right tab. */
const tab = computed<Tab>(() => TABS.find(([id]) => `#${id}` === route.hash)?.[0] ?? 'overzicht')
function choose(next: Tab): void {
  void router.replace({ name: 'backups', hash: next === 'overzicht' ? '' : `#${next}` })
}

const overview = ref<BackupsOverview | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const schedule = ref<{ enabled: boolean; day: string; time: string } | null>(null)
const saving = useSubmit()
const starting = useSubmit()
const exportingTest = useSubmit()

/** Downloads the last restore test as Excel. */
async function exportRestoreTest(): Promise<void> {
  await exportingTest.run(async () => {
    const result = await downloadRestoreTest()
    saveFile(result.blob, result.filename)
  })
}
let timer: ReturnType<typeof setTimeout> | null = null
let polls = 0

const dayOptions = WEEKDAYS.map((label, index) => ({ value: String(index), label }))

const backupColumns = [
  { key: 'name', label: 'Bestand' },
  { key: 'made', label: 'Gemaakt', sortKey: 'made_at' },
  { key: 'size', label: 'Grootte', align: 'right' as const, width: 'small' as const },
  { key: 'hmac', label: 'Controlebestand', width: 'small' as const },
]
const runColumns = [
  { key: 'at', label: 'Moment', width: 'medium' as const },
  { key: 'trigger', label: 'Aanleiding', width: 'small' as const },
  { key: 'state', label: 'Uitslag', width: 'small' as const },
  { key: 'message', label: 'Toelichting' },
]

const runTone = (state: string): 'success' | 'warning' | 'danger' | 'info' =>
  state === 'geslaagd' ? 'success' : state === 'waarschuwing' ? 'warning' : state === 'mislukt' ? 'danger' : 'info'
const runLabel = (state: string): string =>
  ({ geslaagd: 'Geslaagd', waarschuwing: 'Waarschuwing', mislukt: 'Mislukt', bezig: 'Bezig', overgeslagen: 'Overgeslagen' })[state] ?? state

const server = computed(() => overview.value?.server ?? null)
const serverPage = ref(1)
const serverPageSize = ref(10)
useListAddress({}, { page: serverPage, pageSize: serverPageSize })
const serverRows = computed(() => (server.value?.items ?? []).slice((serverPage.value - 1) * serverPageSize.value, serverPage.value * serverPageSize.value))
const restoreTest = computed(() => overview.value?.restore_test ?? null)
const disk = computed(() => overview.value?.disk ?? null)
const host = computed(() => overview.value?.host ?? null)
const copy = computed(() => overview.value?.copy ?? null)
const records = useTemplateRef<{ refresh: () => void }>('records')

/** Reloads the overview after a change the server will pick up (schedule, back-up now, restore). */
async function reload(): Promise<void> {
  try {
    fill(await fetchBackups())
  } catch {
    // The cards keep their last state; the next load shows the error.
  }
}
/** Megabytes as MB or GB, for the disk card. */
const megabytes = (value: number): string => (value >= 1024 ? `${(value / 1024).toFixed(1).replace('.', ',')} GB` : `${String(value)} MB`)

/** Whether a key at home is the one this server uses, next to its fingerprint (Melding: TAK-0581). */
function keyMatch(match: string): { label: string; tone: 'success' | 'danger' | 'neutral' } {
  if (match === 'gelijk') return { label: 'Gelijk aan de Proxmox', tone: 'success' }
  if (match === 'anders') return { label: 'Verschilt van de Proxmox', tone: 'danger' }
  return { label: 'Nog niet gemeld door de Proxmox', tone: 'neutral' }
}
const runs = computed<CheckRun[]>(() => overview.value?.check.runs ?? [])
const checking = computed(() => runs.value[0]?.state === 'bezig')

function fill(answer: BackupsOverview): void {
  overview.value = answer
  schedule.value = { enabled: answer.check.enabled, day: String(answer.check.day), time: answer.check.time }
}

/** While a check runs, look again every five seconds (at most ten minutes). */
function follow(): void {
  if (timer !== null) clearTimeout(timer)
  if (!checking.value || polls >= 120) return
  timer = setTimeout(() => {
    polls++
    void fetchBackups()
      .then((answer) => {
        overview.value = answer
        follow()
      })
      .catch(() => undefined)
  }, 5000)
}

onMounted(async () => {
  try {
    fill(await backupsPreload.take())
    follow()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

onBeforeUnmount(() => {
  if (timer !== null) clearTimeout(timer)
})

function setEnabled(event: Event): void {
  if (schedule.value !== null) schedule.value = { ...schedule.value, enabled: (event.target as HTMLInputElement).checked }
}

async function submit(): Promise<void> {
  const current = schedule.value
  const answer = overview.value
  if (current === null || answer === null) return
  notice.value = null
  const ok = await saving.run(async () => {
    const check = await saveCheck({ enabled: current.enabled, day: Number(current.day), time: current.time })
    fill({ ...answer, check })
  })
  if (ok) notice.value = 'Het schema van de controle is opgeslagen.'
}

async function checkNow(): Promise<void> {
  notice.value = null
  const ok = await starting.run(async () => {
    await runCheck()
    fill(await fetchBackups())
  })
  if (ok) {
    notice.value = 'De controle is gestart. De uitslag verschijnt hieronder.'
    polls = 0
    follow()
  }
}

function backupKey(row: ServerBackup): string {
  return row.name
}

function runKey(row: CheckRun): string {
  return `${row.started_at}-${row.state}`
}

function age(hours: number | null): string {
  if (hours === null) return ''
  return hours < 48 ? `${String(hours)} uur geleden` : `${String(Math.floor(hours / 24))} dagen geleden`
}

function fileNotes(run: CheckRun): string[] {
  return run.files.map((file) => `${file.name}: ${file.message}`)
}
</script>

<template>
  <UiPageHeader
    title="Back-ups"
    subtitle="Alles over back-ups op één plek: schema, terugzetten, hersteltest en de kopie op Google Drive."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De back-ups konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="overview === null">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value || starting.error.value"
      tone="error"
    >
      {{ saving.error.value ?? starting.error.value }}
    </UiAlert>

    <template v-if="overview !== null && server !== null && schedule !== null">
      <UiAlert
        v-if="!server.configured"
        tone="warning"
      >
        Er is geen back-upmap gekoppeld aan de app. De beheerder van de server zet die klaar (servertaak 0005).
      </UiAlert>
      <UiAlert
        v-else-if="!server.readable"
        tone="error"
      >
        De back-upmap kan niet worden gelezen. Controleer servertaak 0005 op de server.
      </UiAlert>
      <UiAlert
        v-else-if="server.stale"
        tone="warning"
      >
        {{ server.latest_at === '' ? 'Er is nog geen back-up gevonden.' : `De nieuwste back-up is ouder dan ${server.stale_hours} uur.` }}
        Controleer de nachtelijke back-up op de server.
      </UiAlert>
      <UiAlert
        v-if="overview.drive.needs_reconnect"
        tone="warning"
      >
        De verbinding met Google Drive is verlopen of ingetrokken.
        <RouterLink :to="{ name: 'backups', hash: '#drive' }">
          Verbind opnieuw
        </RouterLink>
      </UiAlert>

      <UiTabs
        label="Onderdelen van Back-ups"
        :tabs="TABS"
        :current="tab"
        @choose="choose"
      />

      <div
        v-show="tab === 'overzicht'"
        class="tab-panel"
      >
      <div class="cards">
        <UiCard title="Laatste back-up">
          <p v-if="server.latest_at !== ''">
            <strong>{{ moment(server.latest_at) }}</strong>
            <span class="muted"> ({{ age(server.age_hours) }})</span>
          </p>
          <p
            v-else
            class="muted"
          >
            Nog geen back-up.
          </p>
          <p>
            <UiPill :tone="server.stale ? 'warning' : 'success'">
              {{ server.stale ? 'Te oud' : 'Actueel' }}
            </UiPill>
          </p>
          <p
            v-if="server.last_success_at !== ''"
            class="muted"
          >
            Laatste geslaagde run: {{ moment(server.last_success_at) }}.
          </p>
        </UiCard>

        <UiCard title="Kopie op Google Drive">
          <p>
            <UiPill :tone="!overview.drive.connected ? 'neutral' : overview.drive.failing || overview.drive.needs_reconnect ? 'danger' : overview.drive.enabled ? 'success' : 'warning'">
              {{ !overview.drive.connected ? 'Niet gekoppeld' : overview.drive.needs_reconnect ? 'Opnieuw verbinden' : overview.drive.failing ? 'Laatste upload mislukt' : overview.drive.enabled ? 'Aan' : 'Uit' }}
            </UiPill>
          </p>
          <p
            v-if="!overview.drive.connected"
            class="muted"
          >
            Er gaat nu geen kopie naar Google Drive.
          </p>
          <p
            v-else-if="overview.drive.last_ok_at !== ''"
            class="muted"
          >
            Laatst gelukt: {{ moment(overview.drive.last_ok_at) }}.
          </p>
          <p>
            <RouterLink :to="{ name: 'backups', hash: '#drive' }">
              Instellingen van de Drive-kopie
            </RouterLink>
          </p>
        </UiCard>

        <UiCard
          v-if="copy !== null || host?.wal"
          title="Kopie op de Proxmox"
        >
          <template v-if="copy !== null">
            <p>
              <UiPill :tone="copy.overdue ? 'danger' : copy.state === 'ok' ? 'success' : 'warning'">
                {{ copy.overdue ? 'Te oud' : copy.state === 'ok' ? 'Actueel' : 'Laatste ronde mislukt' }}
              </UiPill>
            </p>
            <p class="muted">
              {{ copy.last_ok_at === '' ? 'Nog nooit gelukt.' : `Laatste goede kopie: ${moment(copy.last_ok_at)}.` }}
            </p>
            <p v-if="copy.state !== 'ok' && copy.message !== ''">
              {{ copy.message }}
            </p>
            <p class="muted">
              Bewaard: {{ copy.dumps }} nachtelijke en {{ copy.bases }} volledige back-ups, {{ megabytes(copy.used_mb) }}. Nog {{ megabytes(copy.free_mb) }} vrij.
            </p>
          </template>
          <p
            v-else
            class="muted"
          >
            Nog niet ingericht (servertaak 0026 op de VM van de hersteltest).
          </p>
        </UiCard>

        <UiCard title="Hersteltest van de back-up">
          <template v-if="restoreTest !== null">
            <p>
              <UiPill :tone="restoreTest.state === 'geslaagd' ? 'success' : restoreTest.state === 'mislukt' ? 'danger' : 'warning'">
                {{ restoreTest.state === 'bezig' ? 'Loopt' : runLabel(restoreTest.state) }}
              </UiPill>
            </p>
            <p
              v-if="restoreTest.finished_at !== ''"
              class="muted"
            >
              Laatste test: {{ moment(restoreTest.finished_at) }}<template v-if="restoreTest.backup_name !== ''"> ({{ restoreTest.backup_name }})</template>.
            </p>
            <details
              v-if="restoreTest.message !== '' || restoreTest.checks.length > 0"
              class="more"
            >
              <summary>Details</summary>
              <p v-if="restoreTest.message !== ''">
                {{ restoreTest.message }}
              </p>
              <ul
                v-if="restoreTest.checks.length > 0"
                class="restore-checks"
              >
                <li
                  v-for="item in restoreTest.checks"
                  :key="item.name"
                >
                  {{ item.ok ? '✓' : '✗' }} {{ item.name }}
                </li>
              </ul>
            </details>
            <UiAlert
              v-if="exportingTest.error.value"
              tone="error"
            >
              {{ exportingTest.error.value }}
            </UiAlert>
            <div class="actions">
              <UiButton
                type="button"
                :busy="exportingTest.busy.value"
                @click="exportRestoreTest"
              >
                Exporteer naar Excel
              </UiButton>
            </div>
          </template>
          <p
            v-else
            class="muted"
          >
            Nog niet gedraaid. De wekelijkse test start vanzelf zodra servertaak 0009 op de server staat.
          </p>
        </UiCard>

        <UiCard title="Schijfruimte van de server">
          <template v-if="disk !== null">
            <p>
              <UiPill :tone="disk.free_pct === null ? 'info' : disk.free_pct < 20 ? 'danger' : disk.free_pct < 30 ? 'warning' : 'success'">
                {{ disk.free_pct === null ? 'Onbekend' : `${String(disk.free_pct)}% vrij` }}
              </UiPill>
            </p>
            <p
              v-if="disk.free_pct !== null && disk.free_pct < 30"
              class="muted"
            >
              Updates stoppen onder 20% vrij (servertaak 0008 ruimt ongebruikte images op).
            </p>
            <meter
              v-if="disk.total_mb > 0"
              class="disk-meter"
              :value="disk.used_mb"
              :max="disk.total_mb"
              :aria-label="`${megabytes(disk.used_mb)} van ${megabytes(disk.total_mb)} in gebruik`"
            />
            <p class="muted">
              {{ megabytes(disk.used_mb) }} van {{ megabytes(disk.total_mb) }} in gebruik, {{ disk.images }} images. Stand: {{ disk.checked_at === '' ? 'onbekend' : moment(disk.checked_at) }}.
            </p>
            <details
              v-if="disk.parts.length > 0"
              class="more"
            >
              <summary>Waar de ruimte heen gaat</summary>
              <ul class="restore-checks">
                <li
                  v-for="part in disk.parts"
                  :key="part.name"
                >
                  {{ part.name }}: {{ megabytes(part.mb) }}
                </li>
              </ul>
            </details>
          </template>
          <p
            v-else
            class="muted"
          >
            Nog geen meting. Een beheerder van de server zet de dagelijkse meting aan met servertaak 0008 (--installeren).
          </p>
        </UiCard>

        <UiCard
          v-if="host?.keys"
          title="Sleutels voor herstel"
        >
          <p class="muted">
            Zonder deze twee sleutels is een back-up onbruikbaar. Vergelijk de vingerafdruk met die in de wachtwoordkluis.
          </p>
          <dl class="keys">
            <dt>Hoofdsleutel (opent de back-up)</dt>
            <dd>
              {{ host.keys.master || 'Nog niet gemeld door de server' }}
              <UiPill v-if="host.keys_home" :tone="keyMatch(host.keys_home.master).tone">
                {{ keyMatch(host.keys_home.master).label }}
              </UiPill>
            </dd>
            <dt>App-sleutel (opent opgeslagen instellingen)</dt>
            <dd>
              {{ host.keys.app || 'Ontbreekt' }}
              <UiPill v-if="host.keys_home" :tone="keyMatch(host.keys_home.app).tone">
                {{ keyMatch(host.keys_home.app).label }}
              </UiPill>
            </dd>
          </dl>
        </UiCard>
      </div>

      <UiEditArea v-if="host !== null" right="systeem.bewerken" note>
      <BackupScheduleCard
        :host="host"
        @changed="reload"
      />
      </UiEditArea>

      <UiCard title="Back-ups op de server">
        <p class="muted">
          De extra back-up die de server elke nacht maakt (naast het schema hierboven). Terugzetten kan op de tab
          <RouterLink :to="{ name: 'backups', hash: '#terugzetten' }">Terugzetten</RouterLink>.
        </p>
        <UiTable
          :columns="backupColumns"
          :rows="serverRows"
          :row-key="backupKey"
          caption="Back-ups op de server"
          empty="Geen back-ups gevonden."
        >
          <template #cell-made="{ row }">
            {{ moment(row.made_at) }}
          </template>
          <template #cell-size="{ row }">
            {{ fileSize(row.size) }}
          </template>
          <template #cell-hmac="{ row }">
            {{ row.hmac ? 'Ja' : 'Ontbreekt' }}
          </template>
        </UiTable>
        <UiPager
          v-model:page="serverPage"
          v-model:page-size="serverPageSize"
          :total="server.items.length"
          :page-sizes="[10, 25, 50]"
        />
      </UiCard>
      </div>

      <div
        v-show="tab === 'terugzetten'"
        class="tab-panel"
      >
      <RestoreLossCard :restore="host?.restore ?? null" />
      <UiEditArea right="beheer" note>
      <BackupRestoreCard
        @changed="reload"
        @opened="records?.refresh()"
      />
      </UiEditArea>

      <UiEditArea right="beheer">
      <RecordRestoreCard ref="records" />
      </UiEditArea>
      </div>

      <div
        v-show="tab === 'hersteltest'"
        class="tab-panel"
      >
      <UiEditArea right="systeem.bewerken" note>
      <RestoreTestCard
        :host="host"
        :run="restoreTest"
        :history="overview.restore_test_history ?? []"
        @changed="reload"
      />
      </UiEditArea>
      <UiEditArea right="beheer">
      <PullTokenCard />
      </UiEditArea>
      </div>

      <div
        v-if="tab === 'drive'"
        class="tab-panel"
      >
        <UiEditArea right="systeem.bewerken" note>
        <DriveSection />
        </UiEditArea>

      <form
        novalidate
        @submit.prevent="submit"
      >
        <UiEditArea right="systeem.bewerken">
        <UiCard title="Controle van de Drive-kopie">
          <p class="muted">
            Op het gekozen moment haalt de app de nieuwste kopie van Google Drive op en vergelijkt hem met de back-up
            op de server (grootte en controlesom). Het opgehaalde bestand wordt daarna altijd gewist.
          </p>
          <UiFormGrid :columns="3">
            <label class="toggle">
              <input
                type="checkbox"
                name="enabled"
                :checked="schedule.enabled"
                @change="setEnabled"
              >
              <span class="toggle-label">Elke week controleren</span>
            </label>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Dag"
              :error="saving.fieldError('day')"
            >
              <UiSelect
                :id="id"
                v-model="schedule.day"
                :options="dayOptions"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Tijd"
              hint="Nederlandse tijd."
              :error="saving.fieldError('time')"
            >
              <UiInput
                :id="id"
                v-model="schedule.time"
                type="time"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
          <p
            v-if="overview.check.next_at"
            class="muted"
          >
            Volgende controle: {{ moment(overview.check.next_at) }}.
          </p>
          <div class="actions">
            <UiButton
              :busy="starting.busy.value"
              :disabled="!overview.drive.connected || checking"
              @click="checkNow"
            >
              {{ checking ? 'Controle loopt…' : 'Nu controleren' }}
            </UiButton>
            <UiButton
              type="submit"
              variant="primary"
              :busy="saving.busy.value"
            >
              Opslaan
            </UiButton>
          </div>
        </UiCard>
        </UiEditArea>
      </form>

      <UiCard title="Uitslagen van de controle">
        <UiTable
          :columns="runColumns"
          :rows="runs"
          :row-key="runKey"
          caption="Uitslagen van de controle"
          empty="Nog geen controle gedaan."
        >
          <template #cell-at="{ row }">
            {{ moment(row.finished_at || row.started_at) }}
          </template>
          <template #cell-trigger="{ row }">
            {{ row.trigger === 'handmatig' ? 'Handmatig' : 'Schema' }}
          </template>
          <template #cell-state="{ row }">
            <UiPill :tone="runTone(row.state)">
              {{ runLabel(row.state) }}
            </UiPill>
          </template>
          <template #cell-message="{ row }">
            <span>{{ row.message }}</span>
            <ul
              v-if="row.files.length > 0"
              class="notes"
            >
              <li
                v-for="note in fileNotes(row)"
                :key="note"
              >
                {{ note }}
              </li>
            </ul>
          </template>
        </UiTable>
      </UiCard>
      </div>
    </template>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.tab-panel {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: 16px;
  /* Each card is as tall as its own content: no stretched empty blocks next to a long card (TAK-0320). */
  align-items: start;
  /* A backup file name has no spaces: it wraps inside its card (Melding: TAK-0346). */
  overflow-wrap: anywhere;
}

.more {
  margin-top: 8px;
}

.more summary {
  min-height: 24px;
  cursor: pointer;
  color: var(--color-accent);
  font-weight: 600;
}

.keys {
  margin: 0;
}

.keys dt {
  color: var(--color-text-muted);
}

.keys dd {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  align-items: center;
  margin: 0 0 8px;
  font-weight: 600;
}

.disk-meter {
  width: 100%;
  height: 10px;
}

.muted {
  color: var(--color-text-muted);
}

.notes {
  margin: 4px 0 0;
  padding-left: 18px;
  color: var(--color-text-muted);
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

/* One short line per restore-test check. */
.restore-checks {
  margin: 0;
  padding: 0;
  list-style: none;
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
