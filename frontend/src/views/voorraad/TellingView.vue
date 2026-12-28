<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  cancelCount,
  closeCount,
  COUNT_LINES_PER_PAGE,
  fetchCount,
  fetchCountLines,
  markRecount,
  recordCount,
  type CloseCountInput,
  type CountDetail,
  type CountLine,
  type LineFilter,
} from '@/api/stock-counts'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { backToList } from '@/composables/listReturn'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'
import { formatQuantity, inputToQuantity } from '@/utils/quantity'
import { can } from '@/session'
import { shortDay } from '@/utils/day'
import type { SortState } from '@/components/ui/sort'
import { choiceField, idField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'

/**
 * Artikelen > Telling > one count: totals, the lines with expected quantity, counted quantity and difference (live
 * while counting), entering a count, marking lines for recount, closing (books the differences) and cancelling.
 */

const route = useRoute()
const countId = computed(() => String(route.params.id))

const count = ref<CountDetail | null>(null)
const lines = ref<CountLine[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const filter = ref<LineFilter>('alle')
const location = ref('')
const search = ref('')
const page = ref(1)
const pageSize = ref(COUNT_LINES_PER_PAGE)
const sort = ref<SortState | undefined>(undefined)

const running = computed(() => count.value?.status === 'tellen')
const columns = computed(() => [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'location', label: 'Locatie' },
  { key: 'expected', label: 'Verwacht', sortKey: 'expected_qty', align: 'right' as const },
  { key: 'counted', label: 'Geteld', align: 'right' as const },
  { key: 'off_shelf', label: 'Uit schap', align: 'right' as const },
  { key: 'difference', label: 'Verschil', align: 'right' as const },
  { key: 'value', label: 'Waarde verschil', right: 'gegevens.inkoopprijzen', align: 'right' as const },
  ...(running.value ? [{ key: 'actions', label: 'Acties', align: 'right' as const }] : []),
])
const filterOptions = [
  { value: 'alle', label: 'Alle regels' },
  { value: 'open', label: 'Niet geteld' },
  { value: 'verschillen', label: 'Met verschil' },
  { value: 'hertellen', label: 'Hertellen' },
]
const locationOptions = computed(() => [
  { value: '', label: 'Alle locaties' },
  ...(count.value?.location_list ?? []).map((item) => ({ value: item.location === '' ? '-' : item.location, label: item.location === '' ? 'Zonder locatie' : item.location })),
])

const kpis = computed(() => {
  const totals = count.value?.totals
  if (totals === undefined) return []
  return [
    { label: 'Geteld', value: `${String(totals.counted)} van ${String(totals.lines)}` },
    { label: 'Met verschil', value: String(totals.with_difference) },
    { label: 'Hertellen', value: String(totals.recount + totals.recount_needed) },
    { label: 'Waarde verschil', value: formatCents(totals.difference_cents) },
  ]
})

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

let requestNumber = 0

async function loadLines(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchCountLines(countId.value, {
      filter: filter.value,
      location: location.value === '' ? null : location.value === '-' ? '' : location.value,
      search: search.value,
      page: page.value,
      perPage: pageSize.value,
    })
    if (current !== requestNumber) return
    lines.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

async function loadAll(): Promise<void> {
  try {
    const [detail] = await Promise.all([fetchCount(countId.value), loadLines()])
    count.value = detail
  } catch (error) {
    loadError.value = errorText(error)
  }
}

useListAddress({
  zoek: textField(search),
  toon: choiceField(filter, filterOptions),
  locatie: idField(location),
  sorteer: rowSortField(sort, () => columns.value),
}, { page, pageSize, load: loadLines })

onMounted(() => {
  void loadAll()
})

// Entering a count.
const action = useSubmit()
const countDialog = ref(false)
const countLine = ref<CountLine | null>(null)
const countQuantity = ref('')
const countClientId = ref('')
const countError = ref<string | undefined>(undefined)

function openCount(line: CountLine): void {
  countLine.value = line
  countQuantity.value = ''
  // One key per input: a repeated tap on Opslaan never counts twice.
  countClientId.value = crypto.randomUUID()
  countError.value = undefined
  action.error.value = null
  countDialog.value = true
}

async function saveCount(): Promise<void> {
  const line = countLine.value
  if (line === null) return
  const quantity = inputToQuantity(countQuantity.value)
  if (quantity === null || quantity === undefined) {
    countError.value = 'Geef het getelde aantal (0 of meer).'
    return
  }
  const ok = await action.run(() => recordCount(countId.value, line.id, quantity, countClientId.value))
  if (!ok) return
  countDialog.value = false
  notice.value = `${line.code}: ${formatQuantity(quantity)} geteld.`
  await loadAll()
}

async function recountOverThreshold(): Promise<void> {
  const result: { marked: number } = { marked: 0 }
  const ok = await action.run(async () => {
    result.marked = (await markRecount(countId.value, { over_threshold: true })).marked
  })
  if (!ok) {
    loadError.value = action.error.value
    return
  }
  notice.value = result.marked === 0 ? 'Geen regels boven de drempel.' : `${String(result.marked)} regels staan op hertellen.`
  await loadAll()
}

async function recountLine(line: CountLine): Promise<void> {
  const ok = await action.run(() => markRecount(countId.value, { line_ids: [line.id] }))
  if (!ok) {
    loadError.value = action.error.value
    return
  }
  notice.value = `${line.code} staat op hertellen.`
  await loadAll()
}

// Closing and cancelling.
const closeDialog = ref(false)
const closeForm = ref<{ open: CloseCountInput['open']; acceptRecounts: boolean; password: string }>({ open: null, acceptRecounts: false, password: '' })
const openOptions = [
  { value: '', label: 'Kies…' },
  { value: 'ongewijzigd', label: 'Voorraad ongewijzigd laten' },
  { value: 'nul', label: 'Tellen als 0' },
]
const confirmCancel = ref(false)

function openClose(): void {
  closeForm.value = { open: null, acceptRecounts: false, password: '' }
  action.error.value = null
  action.fieldErrors.value = {}
  closeDialog.value = true
  void refreshCount()
}

/** Only numbers fetched for this window are shown: closing cannot be undone, so old ones would mislead. */
const writeOffState = ref<'loading' | 'ready' | 'failed'>('loading')

/** Counters may have gone on since the page was opened: the window shows what is not counted now. */
async function refreshCount(): Promise<void> {
  writeOffState.value = 'loading'
  try {
    count.value = await fetchCount(countId.value)
    writeOffState.value = 'ready'
  } catch (error) {
    writeOffState.value = 'failed'
    action.error.value = errorText(error)
  }
}

/** What "Tellen als 0" writes off, in one sentence. */
const writeOffText = computed(() => {
  if (writeOffState.value === 'loading') return 'Bezig met ophalen wat "Tellen als 0" afboekt…'
  if (writeOffState.value === 'failed') return 'Niet bekend wat "Tellen als 0" afboekt: het ophalen is mislukt. Sluit dit venster en open het opnieuw.'
  const writeOff = count.value?.write_off
  if (writeOff === undefined || writeOff.lines === 0) return 'Geen van deze regels heeft voorraad. "Tellen als 0" boekt dus niets af.'
  const one = writeOff.lines === 1
  const priceless = writeOff.no_cost_lines === 0 ? '' : ` (${String(writeOff.no_cost_lines)} zonder inkoopprijs)`
  const value = can('gegevens.inkoopprijzen') ? `, samen ${formatCents(writeOff.value_cents)}${priceless}` : ''
  return `${String(writeOff.lines)} van deze regels ${one ? 'heeft' : 'hebben'} voorraad${value}. "Tellen als 0" boekt die voorraad af.`
})

async function submitClose(): Promise<void> {
  const ok = await action.run(() => closeCount(countId.value, { open: closeForm.value.open, accept_recounts: closeForm.value.acceptRecounts, password: closeForm.value.password }))
  closeForm.value.password = ''
  if (!ok) return
  closeDialog.value = false
  notice.value = 'De telling is afgesloten en de verschillen zijn geboekt.'
  await loadAll()
}

async function onCancel(): Promise<void> {
  if (!confirmCancel.value) {
    confirmCancel.value = true
    return
  }
  const ok = await action.run(() => cancelCount(countId.value))
  confirmCancel.value = false
  if (!ok) {
    loadError.value = action.error.value
    return
  }
  notice.value = 'De telling is geannuleerd; er is niets geboekt.'
  await loadAll()
}

function differenceTone(line: CountLine): 'danger' | 'warning' | 'neutral' {
  if (line.status === 'hertellen' || line.recount_needed) return 'warning'
  return line.difference !== null && line.difference !== '0' ? 'danger' : 'neutral'
}
</script>

<template>
  <UiPageHeader
    :title="count ? `Telling ${count.number}` : 'Telling'"
    :subtitle="count ? `Peildatum ${shortDay(count.reference_date)}${count.locations.length > 0 ? ` · ${count.locations.map((item) => item === '' ? 'zonder locatie' : item).join(', ')}` : ''}` : undefined"
  >
    <template #actions>
      <RouterLink :to="backToList('stock-counts')">
        Alle tellingen
      </RouterLink>
      <template v-if="count">
        <a
          :href="`/api/stock-counts/${count.id}/statement.pdf`"
          download
          data-test="statement"
        >Telstaat (PDF)</a>
        <a
          :href="`/api/stock-counts/${count.id}/statement.pdf?only=differences`"
          download
          data-test="statement-differences"
        >Alleen verschillen (PDF)</a>
        <a
          :href="`/api/stock-counts/${count.id}/form.pdf`"
          download
          data-test="form"
        >Telformulier (PDF)</a>
        <a
          :href="`/api/stock-counts/${count.id}/report.xlsx`"
          download
          data-test="report"
        >Telrapport (Excel)</a>
      </template>
      <template v-if="running">
        <UiButton
          v-if="can('voorraad.bewerken')"
          :busy="action.busy.value"
          @click="recountOverThreshold"
        >
          Hertellen boven drempel
        </UiButton>
        <UiButton
          v-if="can('voorraad.bewerken')"
          :variant="confirmCancel ? 'danger' : 'secondary'"
          :busy="action.busy.value"
          @click="onCancel"
        >
          {{ confirmCancel ? 'Ja, annuleren' : 'Annuleren' }}
        </UiButton>
        <UiButton
          v-if="can('voorraad.correctie')"
          variant="primary"
          @click="openClose"
        >
          Afsluiten
        </UiButton>
      </template>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="confirmCancel"
      tone="warning"
    >
      De telling stopt zonder iets te boeken. Klik nogmaals om te bevestigen.
    </UiAlert>

    <UiStats
      v-if="kpis.length > 0"
      :items="kpis"
    />

    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoeken"
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            :described-by="describedBy"
            placeholder="Code of omschrijving"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Toon"
        >
          <UiSelect
            :id="id"
            :model-value="filter"
            :described-by="describedBy"
            :options="filterOptions"
            @update:model-value="filter = $event as LineFilter"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Locatie"
        >
          <UiSelect
            :id="id"
            v-model="location"
            :described-by="describedBy"
            :options="locationOptions"
          />
        </UiField>
      </UiFormGrid>

      <p class="muted">
        Uit schap: ligt bij een werkorder zonder definitieve nacalculatie of bij een order in picking en is nog niet afgeboekt. Dit telt mee als aanwezig.
      </p>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="lines"
          :row-key="(line) => line.id"
          caption="Telregels"
          :empty="loading ? 'Regels laden…' : 'Geen regels gevonden.'"
        >
          <template #cell-name="{ row }">
            <span class="name">{{ row.name }}</span>
          </template>
          <template #cell-location="{ row }">
            {{ row.location === '' ? '–' : row.location }}
          </template>
          <template #cell-expected="{ row }">
            {{ formatQuantity(row.expected_qty) }} {{ row.unit }}
          </template>
          <template #cell-counted="{ row }">
            {{ formatQuantity(row.counted_qty) }}
            <UiPill
              v-if="row.status === 'hertellen'"
              tone="warning"
            >
              Hertellen
            </UiPill>
          </template>
          <template #cell-off_shelf="{ row }">
            <template v-if="row.off_shelf.length > 0">
              {{ formatQuantity(row.off_shelf_qty) }}
              <span
                v-for="goods in row.off_shelf"
                :key="goods.id"
                class="sub"
              >{{ goods.type === 'job' ? 'Werkorder' : 'Order' }} {{ goods.number }}: {{ formatQuantity(goods.quantity) }}</span>
            </template>
            <span v-else>–</span>
          </template>
          <template #cell-difference="{ row }">
            <span v-if="row.corrected">Daarna al gecorrigeerd</span>
            <UiPill
              v-else-if="row.difference !== null"
              :tone="differenceTone(row)"
            >
              {{ formatQuantity(row.difference) }}
            </UiPill>
            <span v-else>–</span>
          </template>
          <template #cell-value="{ row }">
            {{ row.unit_cost_cents === null ? 'geen prijs' : formatCents(row.difference_cents) }}
          </template>
          <template #cell-actions="{ row }">
            <div class="row-actions">
              <UiButton
                v-if="can('voorraad.bewerken')"
                variant="ghost"
                :aria-label="`${row.code} tellen`"
                @click="openCount(row)"
              >
                Tellen
              </UiButton>
              <UiButton
                v-if="row.status === 'geteld' && can('voorraad.bewerken')"
                variant="ghost"
                :aria-label="`${row.code} op hertellen zetten`"
                @click="recountLine(row)"
              >
                Hertellen
              </UiButton>
            </div>
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
          :page-sizes="[50, 100, 200, 500]"
        />
      </div>
    </UiCard>
  </div>

  <UiDialog
    v-model:open="countDialog"
    :title="countLine ? `${countLine.code} tellen` : 'Tellen'"
  >
    <form
      id="count-line-form"
      novalidate
      @submit.prevent="saveCount"
    >
      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          :label="countLine ? `Geteld aantal (${countLine.unit})` : 'Geteld aantal'"
          :error="countError ?? action.fieldError('quantity')"
        >
          <UiInput
            :id="id"
            v-model="countQuantity"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiAlert
          v-if="action.error.value"
          class="full"
          tone="error"
        >
          {{ action.error.value }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="countDialog = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="count-line-form"
        :busy="action.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="closeDialog"
    title="Telling afsluiten"
  >
    <form
      id="close-count-form"
      novalidate
      @submit.prevent="submitClose"
    >
      <UiFormGrid :columns="2">
        <p class="full muted">
          Afsluiten boekt elk verschil als voorraadmutatie en zet de telling vast. Dat kan niet ongedaan worden gemaakt.
        </p>
        <p class="full muted">
          Registreer eerst al het materiaal dat al bij een werkorder ligt. Wat na het afsluiten wordt geregistreerd, telt niet meer mee.
        </p>
        <UiField
          v-if="(count?.totals.open ?? 0) > 0"
          v-slot="{ id, describedBy }"
          class="full"
          :label="`${String(count?.totals.open ?? 0)} regels niet geteld`"
        >
          <UiSelect
            :id="id"
            :model-value="closeForm.open ?? ''"
            :described-by="describedBy"
            :options="openOptions"
            @update:model-value="closeForm.open = $event === '' ? null : ($event as 'nul' | 'ongewijzigd')"
          />
        </UiField>
        <div
          v-if="count && count.totals.open > 0"
          class="full write-off"
          data-test="write-off"
        >
          <p>{{ writeOffText }}</p>
          <template v-if="writeOffState === 'ready' && count.write_off.largest.length > 0">
            <p
              v-if="count.write_off.lines > count.write_off.largest.length"
              class="muted"
            >
              De {{ count.write_off.largest.length }} grootste:
            </p>
            <ul>
              <li
                v-for="item in count.write_off.largest"
                :key="item.code"
              >
                <span><strong>{{ item.code }}</strong> {{ item.name }}</span>
                <span class="amount">
                  {{ formatQuantity(item.quantity) }} {{ item.unit }}
                  <template v-if="can('gegevens.inkoopprijzen')"> · {{ item.value_cents === null ? 'geen prijs' : formatCents(item.value_cents) }}</template>
                </span>
              </li>
            </ul>
          </template>
        </div>
        <label
          v-if="(count?.totals.recount ?? 0) > 0"
          class="full check"
        >
          <input
            v-model="closeForm.acceptRecounts"
            type="checkbox"
          >
          Eerder getelde aantal geldt voor de {{ count?.totals.recount ?? 0 }} regels op hertellen
        </label>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Wachtwoord"
          :error="action.fieldError('password')"
        >
          <UiInput
            :id="id"
            v-model="closeForm.password"
            type="password"
            autocomplete="current-password"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiAlert
          v-if="action.error.value && action.fieldError('password') === undefined"
          class="full"
          tone="error"
        >
          {{ action.error.value }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="closeDialog = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="close-count-form"
        :busy="action.busy.value"
      >
        Afsluiten en boeken
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.list {
  margin-top: 16px;
}

.muted {
  color: var(--color-text-muted);
}

/* A long description wraps, so every column fits next to the off-shelf one. */
.name {
  display: block;
  min-width: 12rem;
  white-space: normal;
}

.write-off {
  display: grid;
  gap: 8px;
}

.write-off p {
  margin: 0;
}

.write-off ul {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: 0.875rem;
}

.write-off li {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}

.write-off li > :first-child {
  min-width: 0;
  overflow-wrap: anywhere;
}

.write-off .amount {
  flex: none;
  text-align: right;
}

.row-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 4px;
}

.check {
  display: flex;
  gap: 8px;
  align-items: center;
}
</style>
