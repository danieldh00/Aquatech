<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { moment } from '@/api/backups'
import {
  downloadIncidents,
  fetchIncidents,
  monitoringPreload,
  runMonitoring,
  saveMonitoring,
  sendTestNotice,
  type Incident,
  type MonitoringCheck,
  type MonitoringOverview,
  type TestResult,
  type Thresholds,
} from '@/api/monitoring'
import HealthApiCard from '@/components/monitoring/HealthApiCard.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'
import { choiceField, useListAddress } from '@/composables/useListAddress'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'

/**
 * Beheer > Systeem > Bewaking (ADR 0116), as in the old app (hub/frontend/beheer/bewaking.js): a summary, the open
 * problems, the checks with their last outcome (and Dempen), the settings (recipients, webhook, heartbeat, reminders,
 * thresholds), "Nu controleren", a test notice, the health API token (HealthApiCard, Melding: TAK-0314) and the history with
 * Excel export.
 */

interface Form {
  enabled: boolean
  recipients: string
  webhook_url: string
  heartbeat_url: string
  notify_recovery: boolean
  reminder_hours: string
  muted: string[]
  thresholds: Record<keyof Thresholds, string>
}

const THRESHOLD_FIELDS: { key: keyof Thresholds; label: string; hint: string }[] = [
  { key: 'backup_max_hours', label: 'Back-up maximaal (uur)', hint: 'Ouder dan dit is een fout.' },
  { key: 'disk_min_free_pct', label: 'Schijf minimaal vrij (%)', hint: 'Onder de helft hiervan is een fout.' },
  { key: 'disk_min_free_mb', label: 'Schijf minimaal vrij (MB)', hint: 'Onder de helft hiervan is een fout.' },
  { key: 'errors_per_hour', label: 'Mislukte taken per uur', hint: 'Boven drie keer dit is een fout.' },
  { key: 'db_slow_ms', label: 'Database traag vanaf (ms)', hint: 'Een waarschuwing.' },
  { key: 'queue_max_minutes', label: 'Wachtrij maximaal (minuten)', hint: 'Langer wachten is een fout.' },
]

const overview = ref<MonitoringOverview | null>(null)
const form = ref<Form | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const testResult = ref<TestResult | null>(null)
const history = ref<{ items: Incident[]; next: string | null }>({ items: [], next: null })
const historyState = ref('')
const saving = useSubmit()
const running = useSubmit()
const testing = useSubmit()
const loading = useSubmit()

const stateOptions = [
  { value: '', label: 'Alle meldingen' },
  { value: 'open', label: 'Openstaand' },
  { value: 'opgelost', label: 'Opgelost' },
]

const checkColumns = [
  { key: 'title', label: 'Controle' },
  { key: 'state', label: 'Stand', width: 'small' as const },
  { key: 'at', label: 'Laatste controle', width: 'medium' as const },
  { key: 'mute', label: 'Dempen', width: 'small' as const },
]
const historyColumns = [
  { key: 'last', label: 'Laatst gezien', sortKey: 'last_at', width: 'medium' as const },
  { key: 'severity', label: 'Ernst', width: 'small' as const },
  { key: 'state', label: 'Stand', width: 'small' as const },
  { key: 'message', label: 'Melding' },
  { key: 'first', label: 'Begonnen', sortKey: 'first_at', width: 'medium' as const },
  { key: 'resolved', label: 'Opgelost', width: 'medium' as const },
  { key: 'count', label: 'Aantal', align: 'right' as const, width: 'small' as const },
]

const summary = computed(() => {
  const current = overview.value
  if (current === null) return { tone: 'neutral' as const, title: '' }
  if (!current.config.enabled) return { tone: 'neutral' as const, title: 'Bewaking staat uit' }
  const parts: string[] = []
  if (current.open.fout > 0) parts.push(`${String(current.open.fout)} ${current.open.fout === 1 ? 'fout' : 'fouten'}`)
  if (current.open.waarschuwing > 0) parts.push(`${String(current.open.waarschuwing)} ${current.open.waarschuwing === 1 ? 'waarschuwing' : 'waarschuwingen'}`)
  if (parts.length === 0) return { tone: 'success' as const, title: 'Alles in orde' }
  return { tone: current.open.fout > 0 ? ('danger' as const) : ('warning' as const), title: `${parts.join(' en ')} openstaand` }
})

function toForm(answer: MonitoringOverview): Form {
  const config = answer.config
  const thresholds = Object.fromEntries(THRESHOLD_FIELDS.map((field) => [field.key, String(config.thresholds[field.key])])) as Record<keyof Thresholds, string>
  return {
    enabled: config.enabled,
    recipients: config.recipients.join(', '),
    webhook_url: config.webhook_url,
    heartbeat_url: config.heartbeat_url,
    notify_recovery: config.notify_recovery,
    reminder_hours: String(config.reminder_hours),
    muted: [...config.muted],
    thresholds,
  }
}

function fill(answer: MonitoringOverview, keepForm = false): void {
  overview.value = answer
  // The answer holds the first page of every state.
  if (historyState.value === '') history.value = { items: answer.history.incidents, next: answer.history.next }
  else void loadHistory(false)
  if (!keepForm || form.value === null) form.value = toForm(answer)
}

onMounted(async () => {
  try {
    fill(await monitoringPreload.take())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

function checked(event: Event): boolean {
  return (event.target as HTMLInputElement).checked
}

function setFlag(field: 'enabled' | 'notify_recovery', event: Event): void {
  if (form.value !== null) form.value = { ...form.value, [field]: checked(event) }
}

function setMuted(key: string, event: Event): void {
  if (form.value === null) return
  const rest = form.value.muted.filter((item) => item !== key)
  form.value = { ...form.value, muted: checked(event) ? [...rest, key] : rest }
}

async function submit(): Promise<void> {
  const current = form.value
  if (current === null) return
  notice.value = null
  const thresholds = Object.fromEntries(THRESHOLD_FIELDS.map((field) => [field.key, Number(current.thresholds[field.key])])) as Thresholds
  const ok = await saving.run(async () => {
    fill(await saveMonitoring({
      enabled: current.enabled,
      recipients: current.recipients.split(/[\s,;]+/).map((address) => address.trim()).filter((address) => address !== ''),
      webhook_url: current.webhook_url.trim(),
      heartbeat_url: current.heartbeat_url.trim(),
      notify_recovery: current.notify_recovery,
      reminder_hours: Number(current.reminder_hours),
      muted: current.muted,
      thresholds,
    }))
  })
  if (ok) notice.value = 'De instellingen van de bewaking zijn opgeslagen.'
}

async function checkNow(): Promise<void> {
  notice.value = null
  const ok = await running.run(async () => {
    fill(await runMonitoring(), true)
  })
  if (ok) notice.value = 'Alle controles zijn uitgevoerd.'
}

async function sendTest(): Promise<void> {
  testResult.value = null
  await testing.run(async () => {
    testResult.value = await sendTestNotice()
  })
}

useListAddress({ toon: choiceField(historyState, stateOptions) }, { load: () => loadHistory(false) })

async function loadHistory(more: boolean): Promise<void> {
  await loading.run(async () => {
    const page = await fetchIncidents(historyState.value, more ? history.value.next : null)
    history.value = { items: more ? [...history.value.items, ...page.incidents] : page.incidents, next: page.next }
  })
}

async function exportHistory(): Promise<void> {
  await loading.run(async () => {
    const file = await downloadIncidents()
    saveFile(file.blob, file.filename)
  })
}

function checkTone(check: MonitoringCheck): 'success' | 'warning' | 'danger' | 'neutral' {
  if (check.status === 'open') return check.severity === 'fout' ? 'danger' : 'warning'
  return check.status === 'ok' ? 'success' : 'neutral'
}

function checkLabel(check: MonitoringCheck): string {
  if (check.status === 'open') return check.severity === 'fout' ? 'Fout' : 'Waarschuwing'
  return ({ ok: 'In orde', overgeslagen: 'Niet ingesteld' } as Record<string, string>)[check.status] ?? 'Nog niet gecontroleerd'
}

function outcomeText(outcome: { ok: boolean; message: string; skipped: boolean }): string {
  return outcome.skipped ? `Overgeslagen: ${outcome.message}` : outcome.message
}

function checkKey(row: MonitoringCheck): string {
  return row.key
}

function incidentKey(row: Incident): string {
  return row.id
}
</script>

<template>
  <UiPageHeader
    title="Bewaking"
    subtitle="Controles op de server, de back-ups en de koppelingen, met een melding per mail of webhook als er iets misgaat."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De bewaking kon niet worden geladen: {{ loadError }}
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
      v-if="saving.error.value || running.error.value || testing.error.value || loading.error.value"
      tone="error"
    >
      {{ saving.error.value ?? running.error.value ?? testing.error.value ?? loading.error.value }}
    </UiAlert>

    <template v-if="overview !== null && form !== null">
      <UiAlert
        v-if="overview.round_stale && overview.config.enabled"
        tone="warning"
      >
        {{ overview.last_round_at === '' ? 'De bewaking heeft nog niet gecontroleerd.' : `De laatste ronde was ${moment(overview.last_round_at)}.` }}
        De controles draaien elke 5 minuten via de planner van de server; staat die stil, dan komt er geen melding.
      </UiAlert>
      <UiAlert
        v-if="!overview.mail_configured"
        tone="warning"
      >
        Er is geen mail ingesteld (Beheer > Koppelingen > Microsoft 365): meldingen per mail komen niet aan.
      </UiAlert>

      <UiCard title="Stand">
        <p>
          <UiPill :tone="summary.tone">
            {{ summary.title }}
          </UiPill>
        </p>
        <p class="muted">
          Laatste controle: {{ overview.last_round_at === '' ? 'nog niet' : moment(overview.last_round_at) }}.
          {{ overview.config.recipients.length > 0 ? `Meldingen gaan naar ${overview.config.recipients.length} ${overview.config.recipients.length === 1 ? 'adres' : 'adressen'}.` : 'Nog geen ontvangers ingesteld.' }}
        </p>
        <p
          v-if="overview.heartbeat !== null"
          class="muted"
        >
          Heartbeat {{ moment(overview.heartbeat.at) }}: {{ overview.heartbeat.ok ? (overview.heartbeat.failed ? 'storing doorgegeven' : 'verstuurd') : overview.heartbeat.message }}
        </p>
        <ul
          v-if="testResult !== null"
          class="notes"
        >
          <li>Mail: {{ outcomeText(testResult.mail) }}</li>
          <li>Webhook: {{ outcomeText(testResult.webhook) }}</li>
          <li>Heartbeat: {{ outcomeText(testResult.heartbeat) }}</li>
        </ul>
        <div class="actions">
          <UiButton
            v-if="can('systeem.bewerken')"
            :busy="testing.busy.value"
            @click="sendTest"
          >
            Testmelding versturen
          </UiButton>
          <UiButton
            v-if="can('systeem.bewerken')"
            :busy="running.busy.value"
            @click="checkNow"
          >
            Nu controleren
          </UiButton>
        </div>
      </UiCard>

      <div
        v-if="overview.open_incidents.length > 0"
        class="cards"
      >
        <UiCard
          v-for="incident in overview.open_incidents"
          :key="incident.id"
          :title="incident.title"
        >
          <p>
            <UiPill :tone="incident.severity === 'fout' ? 'danger' : 'warning'">
              {{ incident.severity === 'fout' ? 'Fout' : 'Waarschuwing' }}
            </UiPill>
          </p>
          <p class="message">
            {{ incident.message }}
          </p>
          <p class="muted">
            Sinds {{ moment(incident.first_at) }} · laatst gezien {{ moment(incident.last_at) }}{{ incident.occurrences > 1 ? ` · ${incident.occurrences}×` : '' }}
          </p>
          <p
            v-if="incident.notify_error !== ''"
            class="error-text"
          >
            Melding versturen mislukt: {{ incident.notify_error }}
          </p>
        </UiCard>
      </div>

      <UiEditArea right="systeem.bewerken" note>
      <form
        novalidate
        @submit.prevent="submit"
      >
        <div class="stack">
          <UiCard title="Controles">
            <UiTable
              :columns="checkColumns"
              :rows="overview.checks"
              :row-key="checkKey"
              caption="Controles"
              empty="Nog geen controles. Ze starten een paar minuten na het opstarten van de server."
            >
              <template #cell-title="{ row }">
                <strong>{{ row.title }}</strong>
                <span
                  v-if="(row.status === 'open' || row.status === 'ok') && row.message !== ''"
                  class="muted block"
                >{{ row.message }}</span>
              </template>
              <template #cell-state="{ row }">
                <UiPill :tone="checkTone(row)">
                  {{ checkLabel(row) }}
                </UiPill>
              </template>
              <template #cell-at="{ row }">
                {{ row.last_run_at === '' ? '–' : moment(row.last_run_at) }}
              </template>
              <template #cell-mute="{ row }">
                <label class="toggle">
                  <input
                    type="checkbox"
                    :checked="form.muted.includes(row.key)"
                    :aria-label="`${row.title} dempen`"
                    @change="setMuted(row.key, $event)"
                  >
                </label>
              </template>
            </UiTable>
            <p class="muted">
              Een gedempte controle houdt zijn melding in de lijst, maar verstuurt geen mail of webhook. Dempen wordt bewaard met Opslaan.
            </p>
          </UiCard>

          <UiCard title="Meldingen">
            <UiFormGrid>
              <label class="toggle">
                <input
                  type="checkbox"
                  name="enabled"
                  :checked="form.enabled"
                  @change="setFlag('enabled', $event)"
                >
                <span class="toggle-label">Meldingen versturen</span>
              </label>
              <label class="toggle">
                <input
                  type="checkbox"
                  name="notify_recovery"
                  :checked="form.notify_recovery"
                  @change="setFlag('notify_recovery', $event)"
                >
                <span class="toggle-label">Ook melden als het weer in orde is</span>
              </label>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="Ontvangers"
                hint="Hoogstens 5 e-mailadressen, gescheiden door een komma."
                :error="saving.fieldError('recipients') ?? saving.fieldError('recipients.0')"
              >
                <UiInput
                  :id="id"
                  v-model="form.recipients"
                  inputmode="email"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="Herinnering na (uur)"
                hint="Zolang een storing openstaat; 0 = geen herinnering."
                :error="saving.fieldError('reminder_hours')"
              >
                <UiInput
                  :id="id"
                  v-model="form.reminder_hours"
                  type="number"
                  inputmode="numeric"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                :label="`Webhook (${overview.webhook_hosts.join(', ')})`"
                hint="De melding gaat als JSON naar dit adres. Alleen toegestane adressen: de app mag niet naar willekeurige sites."
                :error="saving.fieldError('webhook_url')"
              >
                <UiInput
                  :id="id"
                  v-model="form.webhook_url"
                  type="url"
                  inputmode="url"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                :label="`Heartbeat (${overview.heartbeat_hosts.join(', ')})`"
                hint="Na elke ronde een ping; de dienst waarschuwt als de pings uitblijven. Bij een fout gaat er /fail achter."
                :error="saving.fieldError('heartbeat_url')"
              >
                <UiInput
                  :id="id"
                  v-model="form.heartbeat_url"
                  type="url"
                  inputmode="url"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
            </UiFormGrid>
          </UiCard>

          <UiCard title="Drempels">
            <UiFormGrid :columns="3">
              <UiField
                v-for="field in THRESHOLD_FIELDS"
                :key="field.key"
                v-slot="{ id, describedBy, invalid }"
                :label="field.label"
                :hint="field.hint"
                :error="saving.fieldError(`thresholds.${field.key}`)"
              >
                <UiInput
                  :id="id"
                  v-model="form.thresholds[field.key]"
                  type="number"
                  inputmode="numeric"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
            </UiFormGrid>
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
        </div>
      </form>
      </UiEditArea>

      <UiEditArea right="systeem.bewerken">
      <HealthApiCard />
      </UiEditArea>

      <UiCard title="Geschiedenis">
        <template #actions>
          <UiButton
            :busy="loading.busy.value"
            @click="exportHistory"
          >
            Exporteer naar Excel
          </UiButton>
        </template>
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy }"
            label="Tonen"
          >
            <UiSelect
              :id="id"
              v-model="historyState"
              :options="stateOptions"
              :described-by="describedBy"
            />
          </UiField>
        </UiFormGrid>
        <UiTable
          :columns="historyColumns"
          :rows="history.items"
          :row-key="incidentKey"
          caption="Geschiedenis van de bewaking"
          empty="Nog geen meldingen."
        >
          <template #cell-last="{ row }">
            {{ moment(row.last_at) }}
          </template>
          <template #cell-severity="{ row }">
            <UiPill :tone="row.severity === 'fout' ? 'danger' : 'warning'">
              {{ row.severity === 'fout' ? 'Fout' : 'Waarschuwing' }}
            </UiPill>
          </template>
          <template #cell-state="{ row }">
            {{ row.state === 'open' ? 'Openstaand' : 'Opgelost' }}
          </template>
          <template #cell-message="{ row }">
            <strong>{{ row.title }}</strong>
            <span class="muted block">{{ row.message }}</span>
          </template>
          <template #cell-first="{ row }">
            {{ moment(row.first_at) }}
          </template>
          <template #cell-resolved="{ row }">
            {{ row.state === 'opgelost' ? moment(row.resolved_at) : '–' }}
          </template>
          <template #cell-count="{ row }">
            {{ row.occurrences }}
          </template>
        </UiTable>
        <div
          v-if="history.next !== null"
          class="actions"
        >
          <UiButton
            :busy="loading.busy.value"
            @click="loadHistory(true)"
          >
            Meer laden
          </UiButton>
        </div>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr));
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.block {
  display: block;
  overflow-wrap: anywhere;
}

.message {
  overflow-wrap: anywhere;
}

.error-text {
  color: var(--color-danger);
  overflow-wrap: anywhere;
}

.notes {
  margin: 4px 0 0;
  padding-left: 18px;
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
