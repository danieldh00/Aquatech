<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ACTION_LABELS, backupNow, saveSchedule, type BackupHostState } from '@/api/backupRestore'
import { fileSize, moment, WEEKDAYS } from '@/api/backups'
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
 * The back-up schedule (ADR 0156): a full backup once a week, an incremental one every other day, how many weeks are
 * kept, and "Nu back-up maken". The server reads the schedule at its next quarter-hour round. A server with a WAL archive
 * (ADR 0165, the VPS) makes no incremental backups and keeps only the newest full one: there only the moment of the
 * full backup can be chosen, and the card explains what runs (Melding: TAK-0346).
 */

const props = defineProps<{ host: BackupHostState }>()
const emit = defineEmits<{ changed: [] }>()

const form = ref({ fullDay: '0', fullTime: '02:00', incrementalTime: '02:00', keepChains: '4', password: '' })
const saving = useSubmit()
const starting = useSubmit()
const notice = ref<string | null>(null)

watch(
  () => props.host.schedule,
  (schedule) => {
    form.value = { fullDay: String(schedule.fullDay), fullTime: schedule.fullTime, incrementalTime: schedule.incrementalTime, keepChains: String(schedule.keepChains), password: '' }
  },
  { immediate: true },
)

/** Pill of the last run; `overgeslagen` = the host skipped it for lack of disk space (TAK-0186). */
const STATE_TONES: Record<string, 'success' | 'warning' | 'danger'> = { geslaagd: 'success', overgeslagen: 'warning', mislukt: 'danger' }
const STATE_LABELS: Record<string, string> = { geslaagd: 'Geslaagd', overgeslagen: 'Overgeslagen', mislukt: 'Mislukt' }
const space = computed(() => props.host.backups.space)
/** Set on a server with a WAL archive: no incremental chain there. */
const wal = computed(() => props.host.wal ?? null)

/** Minutes as "x minuten", "x uur" or "x dagen". */
function waiting(minutes: number): string {
  if (minutes < 120) return `${String(minutes)} minuten`
  return minutes < 2880 ? `${String(Math.floor(minutes / 60))} uur` : `${String(Math.floor(minutes / 1440))} dagen`
}

const dayOptions = WEEKDAYS.map((label, index) => ({ value: String(index), label }))
const keepOptions = Array.from({ length: 12 }, (_, index) => ({ value: String(index + 1), label: index === 0 ? '1 week' : `${String(index + 1)} weken` }))

const chainColumns = [
  { key: 'start', label: 'Week vanaf' },
  { key: 'count', label: 'Back-ups', align: 'right' as const, width: 'small' as const },
  { key: 'last', label: 'Laatste' },
  { key: 'size', label: 'Grootte', align: 'right' as const, width: 'small' as const },
]
const chains = computed(() => props.host.backups.chains)
const last = computed(() => props.host.backups.last)
const pending = computed(() => props.host.pending)

async function submit(): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    await saveSchedule({
      ...props.host.schedule,
      fullDay: Number(form.value.fullDay),
      fullTime: form.value.fullTime,
      incrementalTime: form.value.incrementalTime,
      keepChains: Number(form.value.keepChains),
      ...(form.value.password === '' ? {} : { password: form.value.password }),
    })
  })
  if (ok) {
    notice.value = 'Het back-upschema is opgeslagen. De server gebruikt het vanaf zijn volgende ronde (binnen een kwartier).'
    emit('changed')
  }
}

async function now(kind: 'volledig' | 'incrementeel'): Promise<void> {
  notice.value = null
  const ok = await starting.run(() => backupNow(kind))
  if (ok) {
    notice.value = kind === 'volledig' ? 'De server maakt nu een volledige back-up (start een nieuwe week).' : 'De server maakt nu een dagelijkse (incrementele) back-up.'
    emit('changed')
  }
}

function chainKey(row: { id: string }): string {
  return row.id
}

/** A chain id `YYYYMMDD-HHMMSS` as a Dutch date. */
function chainDate(id: string): string {
  return `${id.slice(6, 8)}-${id.slice(4, 6)}-${id.slice(0, 4)}`
}
</script>

<template>
  <form
    novalidate
    @submit.prevent="submit"
  >
    <UiCard title="Back-upschema">
      <template v-if="wal !== null">
        <p class="muted">
          Elke week één volledige back-up, elke nacht een extra dump en de hele dag door de wijzigingen (WAL, uiterlijk
          elk kwartier). Zo kan de database terug naar elk moment sinds de volledige back-up. Op de server blijft
          ongeveer één dag staan. Een ouder bestand gaat pas weg als het op Google Drive staat; van de nachtelijke dumps
          blijven er zonder Google Drive hooguit drie.
        </p>
        <p
          v-if="wal.not_on_drive > 0"
          class="muted"
        >
          Nog niet op Google Drive: {{ wal.not_on_drive.toLocaleString('nl-NL') }}
          {{ wal.not_on_drive === 1 ? 'bestand' : 'bestanden' }} (oudste {{ waiting(wal.not_on_drive_oldest_minutes) }}).
          Die blijven op de server staan tot ze gekopieerd zijn.
        </p>
      </template>
      <p
        v-else
        class="muted"
      >
        Elke week één volledige back-up, de andere dagen alleen de wijzigingen (incrementeel). Samen vormen ze een
        week; elke back-up in de lijst kan worden teruggezet.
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
      <UiAlert
        v-if="wal === null && !host.backups.summarize_wal && host.backups.checked_at !== ''"
        tone="warning"
      >
        Dagelijkse (incrementele) back-ups staan op de server nog niet aan. Dan wordt elke back-up volledig gemaakt.
      </UiAlert>
      <UiFormGrid :columns="wal === null ? 4 : 2">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Volledige back-up op"
          :error="saving.fieldError('fullDay')"
        >
          <UiSelect
            :id="id"
            v-model="form.fullDay"
            :options="dayOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Om"
          hint="Nederlandse tijd."
          :error="saving.fieldError('fullTime')"
        >
          <UiInput
            :id="id"
            v-model="form.fullTime"
            type="time"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-if="wal === null"
          v-slot="{ id, describedBy, invalid }"
          label="Dagelijkse back-up om"
          hint="Op de andere dagen."
          :error="saving.fieldError('incrementalTime')"
        >
          <UiInput
            :id="id"
            v-model="form.incrementalTime"
            type="time"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-if="wal === null"
          v-slot="{ id, describedBy, invalid }"
          label="Bewaren"
          hint="Aantal weken."
          :error="saving.fieldError('keepChains')"
        >
          <UiSelect
            :id="id"
            v-model="form.keepChains"
            :options="keepOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-if="wal === null"
          v-slot="{ id, describedBy, invalid }"
          label="Wachtwoord"
          hint="Alleen nodig als je minder weken bewaart dan nu."
          :error="saving.fieldError('password')"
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
        v-if="last !== null"
        class="muted"
      >
        Laatste run: {{ moment(last.at) }},
        {{ last.kind === 'volledig' ? 'volledig' : 'incrementeel' }},
        <UiPill :tone="STATE_TONES[last.state] ?? 'danger'">
          {{ STATE_LABELS[last.state] ?? 'Mislukt' }}
        </UiPill>
        {{ last.message }}
      </p>
      <p
        v-if="space !== null"
        class="muted"
      >
        Schijf van de server: {{ space.free_mb.toLocaleString('nl-NL') }} MB vrij van {{ space.total_mb.toLocaleString('nl-NL') }} MB.
        Volgende volledige back-up ongeveer {{ space.next_full_mb.toLocaleString('nl-NL') }} MB<template v-if="wal === null">, incrementeel ongeveer {{ space.next_incremental_mb.toLocaleString('nl-NL') }} MB</template>.
      </p>
      <p
        v-if="pending !== null"
        class="muted"
      >
        Wacht op de server: {{ ACTION_LABELS[pending.action] ?? pending.action }} (gevraagd {{ moment(pending.requested_at) }}).
      </p>
      <div class="actions">
        <UiButton
          v-if="wal === null"
          :busy="starting.busy.value"
          :disabled="pending !== null"
          @click="now('incrementeel')"
        >
          Nu dagelijkse back-up
        </UiButton>
        <UiButton
          :busy="starting.busy.value"
          :disabled="pending !== null"
          @click="now('volledig')"
        >
          Nu volledige back-up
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
        :columns="chainColumns"
        :rows="chains"
        :row-key="chainKey"
        :caption="wal === null ? 'Bewaarde weken' : 'Volledige back-up op de server'"
        empty="Nog geen volledige back-up gemaakt."
      >
        <template #cell-start="{ row }">
          {{ chainDate(row.id) }}
        </template>
        <template #cell-count="{ row }">
          {{ row.backups.length }}
        </template>
        <template #cell-last="{ row }">
          {{ moment(row.backups[row.backups.length - 1]?.made_at ?? '') }}
        </template>
        <template #cell-size="{ row }">
          {{ fileSize(row.backups.reduce((sum, backup) => sum + backup.size, 0)) }}
        </template>
      </UiTable>
    </UiCard>
  </form>
</template>

<style scoped>
.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
  margin: 12px 0;
}
</style>
