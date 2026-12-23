<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import {
  closeRecordSource,
  compareRecord,
  fetchRecordsState,
  restoreRecord,
  searchRecords,
  type RecordCompare,
  type RecordHit,
  type RecordsState,
} from '@/api/backupRestore'
import { moment } from '@/api/backups'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Restoring single records (ADR 0156): while a backup is open next to the live data, search a kind, compare a record
 * with the live one field by field and put it back (with its lines). Locked records (an answered quote) stay as they
 * are. The source closes by itself after four hours.
 */

const state = ref<RecordsState | null>(null)
const kind = ref('klanten')
const query = ref('')
const hits = ref<RecordHit[] | null>(null)
const record = ref<RecordCompare | null>(null)
const notice = ref<string | null>(null)
const asking = ref(false)
const password = ref('')
const loading = useSubmit()
const searching = useSubmit()
const restoring = useSubmit()
const closing = useSubmit()
let timer: ReturnType<typeof setTimeout> | null = null
let polls = 0

const kindOptions = computed(() => (state.value?.kinds ?? []).map((item) => ({ value: item.key, label: item.label })))
const opening = computed(() => state.value?.source.state === 'bezig' || state.value?.pending?.action === 'bron-openen')
const hitColumns = [
  { key: 'title', label: 'Naam of nummer' },
  { key: 'subtitle', label: 'Details' },
  { key: 'live', label: 'Nu in de app', width: 'small' as const },
  { key: 'action', label: '', width: 'small' as const },
]
const fieldColumns = [
  { key: 'field', label: 'Veld', width: 'medium' as const },
  { key: 'backup', label: 'In de back-up' },
  { key: 'current', label: 'Nu' },
]

async function load(): Promise<void> {
  await loading.run(async () => {
    state.value = await fetchRecordsState()
  })
  follow()
}

/** While the server opens the backup, look again every five seconds (at most fifteen minutes). */
function follow(): void {
  if (timer !== null) clearTimeout(timer)
  if (!opening.value || polls >= 180) return
  timer = setTimeout(() => {
    polls++
    void load()
  }, 5000)
}

onMounted(load)
onBeforeUnmount(() => {
  if (timer !== null) clearTimeout(timer)
})

async function search(): Promise<void> {
  record.value = null
  await searching.run(async () => {
    hits.value = await searchRecords(kind.value, query.value)
  })
}

async function open(hit: RecordHit): Promise<void> {
  notice.value = null
  await searching.run(async () => {
    record.value = await compareRecord(kind.value, hit.id)
  })
}

async function restore(): Promise<void> {
  const current = record.value
  if (current === null) return
  const ok = await restoring.run(async () => {
    const answer = await restoreRecord(kind.value, current.id, password.value)
    notice.value = answer.created ? `${current.title} is teruggezet (was verwijderd).` : `${current.title} is teruggezet.`
  })
  if (ok) {
    asking.value = false
    password.value = ''
    record.value = await compareRecord(kind.value, current.id).catch(() => null)
  }
}

async function close(): Promise<void> {
  const ok = await closing.run(() => closeRecordSource())
  if (ok) {
    hits.value = null
    record.value = null
    notice.value = 'De back-up wordt gesloten.'
    await load()
  }
}

/** Called by the view when a backup was just opened in the restore card. */
function refresh(): void {
  polls = 0
  void load()
}

defineExpose({ refresh })

function hitKey(row: RecordHit): string {
  return row.id
}

function fieldKey(row: { field: string }): string {
  return row.field
}
</script>

<template>
  <UiCard title="Records terugzetten">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loading.error.value || searching.error.value || closing.error.value"
      tone="error"
    >
      {{ loading.error.value ?? searching.error.value ?? closing.error.value }}
    </UiAlert>
    <template v-if="state !== null">
      <p
        v-if="opening"
        class="muted"
      >
        De server opent de back-up… Dit duurt een paar minuten.
      </p>
      <UiAlert
        v-else-if="state.source.state === 'mislukt'"
        tone="error"
      >
        Openen van de back-up is mislukt: {{ state.source.message }}
      </UiAlert>
      <p
        v-else-if="!state.available"
        class="muted"
      >
        Er is geen back-up geopend. Kies hierboven een back-up en klik op "Openen om records terug te zetten".
      </p>
      <template v-else>
        <p class="muted">
          Geopend: {{ state.source.backup }} (tot {{ moment(state.source.expires_at) }}).
          <template v-if="state.source.note !== ''">
            {{ state.source.note }}
          </template>
        </p>
        <form
          novalidate
          @submit.prevent="search"
        >
          <UiFormGrid :columns="3">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Soort"
            >
              <UiSelect
                :id="id"
                v-model="kind"
                :options="kindOptions"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Zoeken"
              hint="Naam, nummer, code of e-mailadres."
              :error="searching.fieldError('q')"
            >
              <UiInput
                :id="id"
                v-model="query"
                type="search"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <div class="actions">
              <UiButton
                type="submit"
                variant="primary"
                :busy="searching.busy.value"
              >
                Zoeken
              </UiButton>
              <UiButton
                :busy="closing.busy.value"
                @click="close"
              >
                Back-up sluiten
              </UiButton>
            </div>
          </UiFormGrid>
        </form>
        <UiTable
          v-if="hits !== null"
          :columns="hitColumns"
          :rows="hits"
          :row-key="hitKey"
          caption="Gevonden in de back-up"
          empty="Niets gevonden in de back-up."
        >
          <template #cell-live="{ row }">
            <UiPill :tone="row.live ? 'success' : 'warning'">
              {{ row.live ? 'Ja' : 'Verwijderd' }}
            </UiPill>
          </template>
          <template #cell-action="{ row }">
            <UiButton
              variant="ghost"
              @click="open(row)"
            >
              Vergelijken
            </UiButton>
          </template>
        </UiTable>

        <div
          v-if="record !== null"
          class="compare flow"
        >
          <h3 class="sub">
            {{ record.title }}
          </h3>
          <UiAlert
            v-if="record.locked !== ''"
            tone="warning"
          >
            {{ record.locked }}
          </UiAlert>
          <p
            v-if="!record.live"
            class="muted"
          >
            Dit record staat niet meer in de app; terugzetten maakt het opnieuw aan.
          </p>
          <p
            v-for="child in record.children"
            :key="child.label"
            class="muted"
          >
            {{ child.label }}: {{ child.backup }} in de back-up, {{ child.current }} nu (worden samen teruggezet).
          </p>
          <UiTable
            :columns="fieldColumns"
            :rows="record.fields"
            :row-key="fieldKey"
            caption="Verschillen met de back-up"
            empty="Geen verschillen in de velden."
          />
          <div class="actions">
            <UiButton
              variant="danger"
              :disabled="record.locked !== ''"
              @click="asking = true"
            >
              Terugzetten
            </UiButton>
          </div>
        </div>
      </template>
    </template>

    <UiDialog
      :open="asking"
      title="Record terugzetten"
      @update:open="(value) => { asking = value }"
    >
      <form
        novalidate
        @submit.prevent="restore"
      >
        <p class="muted">
          De huidige gegevens van {{ record?.title }} worden overschreven door die uit de back-up.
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
        </UiFormGrid>
        <div class="actions">
          <UiButton @click="asking = false">
            Annuleren
          </UiButton>
          <UiButton
            type="submit"
            variant="danger"
            :busy="restoring.busy.value"
            :disabled="password === ''"
          >
            Terugzetten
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

.sub {
  margin: 20px 0 8px;
  font-size: 1rem;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: end;
  justify-content: flex-end;
  margin: 12px 0;
}

.compare {
  overflow-wrap: anywhere;
}
</style>
