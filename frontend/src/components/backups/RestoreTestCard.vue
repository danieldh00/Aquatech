<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { duration, restoreTestNow, saveSchedule, type BackupHostState } from '@/api/backupRestore'
import { moment, WEEKDAYS, type RestoreTestRun } from '@/api/backups'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * The full-system restore test (ADR 0156): the server starts the newest backup as a complete, separate system
 * (database, app, web, queue) without internet, measures how long it takes from blank to live and checks that it
 * works. Shows the schedule, the timed steps of the last run and the history.
 */

const props = defineProps<{ host: BackupHostState | null; run: RestoreTestRun | null; history: RestoreTestRun[] }>()
const emit = defineEmits<{ changed: [] }>()

const form = ref({ enabled: true, day: '0', time: '04:30' })
const saving = useSubmit()
const starting = useSubmit()
const notice = ref<string | null>(null)

watch(
  () => props.host?.schedule,
  (schedule) => {
    if (schedule !== undefined) form.value = { enabled: schedule.testEnabled, day: String(schedule.testDay), time: schedule.testTime }
  },
  { immediate: true },
)

const dayOptions = WEEKDAYS.map((label, index) => ({ value: String(index), label }))
const stepColumns = [
  { key: 'name', label: 'Stap' },
  { key: 'time', label: 'Duur', align: 'right' as const, width: 'small' as const },
  { key: 'ok', label: 'Uitslag', width: 'small' as const },
]
const historyColumns = [
  { key: 'at', label: 'Moment', width: 'medium' as const },
  { key: 'state', label: 'Uitslag', width: 'small' as const },
  { key: 'total', label: 'Tijd tot live', align: 'right' as const, width: 'small' as const },
  { key: 'message', label: 'Toelichting' },
]

/** A server with a WAL archive (ADR 0165) has no room for the test: it runs on the Proxmox at home, on its own timer. */
const remote = computed(() => (props.host?.wal ?? null) !== null)
const steps = computed(() => props.run?.steps ?? [])
const running = computed(() => props.run?.state === 'bezig')

const tone = (state: string): 'success' | 'warning' | 'danger' | 'info' =>
  state === 'geslaagd' ? 'success' : state === 'waarschuwing' || state === 'overgeslagen' ? 'warning' : state === 'mislukt' ? 'danger' : 'info'
const label = (state: string): string =>
  ({ geslaagd: 'Geslaagd', waarschuwing: 'Waarschuwing', mislukt: 'Mislukt', bezig: 'Loopt', overgeslagen: 'Overgeslagen' })[state] ?? state

function setEnabled(event: Event): void {
  form.value = { ...form.value, enabled: (event.target as HTMLInputElement).checked }
}

async function submit(): Promise<void> {
  const host = props.host
  if (host === null) return
  notice.value = null
  const ok = await saving.run(() => saveSchedule({ ...host.schedule, testEnabled: form.value.enabled, testDay: Number(form.value.day), testTime: form.value.time }))
  if (ok) {
    notice.value = 'Het schema van de hersteltest is opgeslagen.'
    emit('changed')
  }
}

async function testNow(): Promise<void> {
  notice.value = null
  const ok = await starting.run(() => restoreTestNow())
  if (ok) {
    notice.value = 'De hersteltest is gestart. Dat duurt meestal een paar minuten; de uitslag verschijnt hier.'
    emit('changed')
  }
}

function stepKey(row: { name: string }): string {
  return row.name
}

function runKey(row: RestoreTestRun): string {
  return `${row.started_at}-${row.state}`
}
</script>

<template>
  <form
    novalidate
    @submit.prevent="submit"
  >
    <UiCard title="Hersteltest: van kaal tot live">
      <p
        v-if="remote"
        class="muted"
      >
        De hersteltest draait elke zondag om 05:30 op de Proxmox, niet op deze server. Die haalt de nieuwste
        back-ups op, zet ze terug in een los systeem zonder internet en meldt de uitslag hier.
      </p>
      <p
        v-else
        class="muted"
      >
        De server zet de nieuwste back-up terug in een volledig los systeem (database, app, webserver en wachtrij) zonder
        internet, meet hoe lang het duurt tot alles gezond draait en controleert of inloggen en de winkel werken.
        Daarna wordt alles weer opgeruimd.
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
      <template v-if="run !== null">
        <p>
          <UiPill :tone="tone(run.state)">
            {{ label(run.state) }}
          </UiPill>
          <strong
            v-if="(run.total_seconds ?? 0) > 0"
            class="total"
          >
            Tijd tot live: {{ duration(run.total_seconds ?? 0) }}
          </strong>
        </p>
        <p class="muted">
          {{ moment(run.started_at) }}<template v-if="run.backup_name !== ''">
            , back-up {{ run.backup_name }}
          </template>
          <template v-if="run.trigger === 'handmatig'">
            (handmatig gestart)
          </template>.
          <template v-if="run.message !== ''">
            {{ run.message }}
          </template>
        </p>
        <UiTable
          v-if="steps.length > 0"
          :columns="stepColumns"
          :rows="steps"
          :row-key="stepKey"
          caption="Stappen van de laatste hersteltest"
          empty="Geen stappen."
        >
          <template #cell-time="{ row }">
            {{ duration(row.seconds) || '< 1 s' }}
          </template>
          <template #cell-ok="{ row }">
            {{ row.ok ? '✓ Goed' : '✗ Fout' }}
          </template>
        </UiTable>
      </template>
      <p
        v-else
        class="muted"
      >
        Nog niet gedraaid.
      </p>

      <UiFormGrid
        v-if="host !== null && !remote"
        :columns="3"
      >
        <label class="toggle">
          <input
            type="checkbox"
            name="testEnabled"
            :checked="form.enabled"
            @change="setEnabled"
          >
          <span>Elke week testen</span>
        </label>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Dag"
          :error="saving.fieldError('testDay')"
        >
          <UiSelect
            :id="id"
            v-model="form.day"
            :options="dayOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Tijd"
          hint="Nederlandse tijd."
          :error="saving.fieldError('testTime')"
        >
          <UiInput
            :id="id"
            v-model="form.time"
            type="time"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <div
        v-if="host !== null && !remote"
        class="actions"
      >
        <UiButton
          :busy="starting.busy.value"
          :disabled="running || host.pending !== null"
          @click="testNow"
        >
          {{ running ? 'Test loopt…' : 'Nu testen' }}
        </UiButton>
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>

      <UiTable
        :columns="historyColumns"
        :rows="history"
        :row-key="runKey"
        caption="Eerdere hersteltests"
        empty="Nog geen eerdere tests."
      >
        <template #cell-at="{ row }">
          {{ moment(row.started_at) }}
        </template>
        <template #cell-state="{ row }">
          <UiPill :tone="tone(row.state)">
            {{ label(row.state) }}
          </UiPill>
        </template>
        <template #cell-total="{ row }">
          {{ duration(row.total_seconds ?? 0) }}
        </template>
      </UiTable>
    </UiCard>
  </form>
</template>

<style scoped>
.muted {
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.total {
  margin-left: 8px;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
  margin: 12px 0;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8). */
.toggle input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}
</style>
