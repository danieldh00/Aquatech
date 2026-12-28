<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { fetchCatalogue, type Category } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { countsPreload, fetchCountLocations, fetchCounts, startCount, type CountListItem, type CountLocation, type StartCountInput } from '@/api/stock-counts'
import CategoryPick from '@/components/stock/CategoryPick.vue'
import LocationPick from '@/components/stock/LocationPick.vue'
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
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents, inputToCents } from '@/utils/money'
import { can } from '@/session'
import type { SortState } from '@/components/ui/sort'
import { rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Artikelen > Telling: the stock counts. A new count freezes the list on a reference date; counting, recounting and
 * closing happen on the page of the count.
 */

const router = useRouter()

const counts = ref<CountListItem[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const page = ref(1)
const pageSize = ref(25)
const sort = ref<SortState | undefined>(undefined)

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'kind', label: 'Soort' },
  { key: 'reference_date', label: 'Peildatum' },
  { key: 'status', label: 'Status' },
  { key: 'difference', label: 'Verschil', align: 'right' as const },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]
const kindOptions = [
  { value: 'tussentijds', label: 'Tussentijdse telling' },
  { value: 'jaar', label: 'Jaartelling (alle locaties)' },
]

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

async function load(): Promise<void> {
  loading.value = true
  try {
    const result = await fetchCounts(page.value)
    counts.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
}

const { filtered } = useListAddress({ sorteer: rowSortField(sort, () => columns) }, { page, load })

onMounted(async () => {
  // The page loaded ahead is the plain first page.
  if (filtered) {
    await load()
    return
  }
  try {
    const first = await countsPreload.take()
    counts.value = first.data
    total.value = first.total
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

function statusTone(status: string): 'success' | 'info' | 'neutral' {
  if (status === 'tellen') return 'info'
  return status === 'afgesloten' ? 'success' : 'neutral'
}

function statusLabel(status: string): string {
  if (status === 'tellen') return 'Loopt'
  return status === 'afgesloten' ? 'Afgesloten' : 'Geannuleerd'
}

function dateText(value: string): string {
  return new Date(`${value}T12:00:00`).toLocaleDateString('nl-NL', { dateStyle: 'medium' })
}

function today(): string {
  return new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Amsterdam' })
}

// New count.
const dialogOpen = ref(false)
interface CountForm {
  kind: StartCountInput['kind']
  date: string
  locations: string[]
  categories: string[]
  supplier: string
  threshold: string
  pct: string
  note: string
}
const form = ref<CountForm>({ kind: 'tussentijds', date: today(), locations: [], categories: [], supplier: '', threshold: '50,00', pct: '10', note: '' })
const saving = useSubmit()
const localErrors = ref<Record<string, string>>({})

function errorOf(field: string): string | undefined {
  return localErrors.value[field] ?? saving.fieldError(field)
}

// Categories and suppliers to limit an interim count to, loaded the first time the dialog opens.
const categories = ref<Category[]>([])
const suppliers = ref<{ id: string; name: string }[]>([])
const supplierOptions = computed(() => [{ value: '', label: 'Alle leveranciers' }, ...suppliers.value.map((item) => ({ value: item.id, label: item.name }))])

async function loadCatalogue(): Promise<void> {
  if (categories.value.length > 0) return
  try {
    const catalogue = await fetchCatalogue()
    categories.value = catalogue.categories
    suppliers.value = catalogue.suppliers.filter((item) => !item.archived)
  } catch {
    categories.value = []
  }
}

// The locations with their number of articles, fresh every time: goods move.
const locations = ref<CountLocation[] | null>(null)
const locationsError = ref<string | null>(null)

async function loadLocations(): Promise<void> {
  locationsError.value = null
  try {
    locations.value = await fetchCountLocations()
  } catch (error) {
    locations.value = null
    locationsError.value = `De locaties konden niet worden geladen: ${errorText(error)}`
  }
}

function openNew(): void {
  void loadCatalogue()
  void loadLocations()
  form.value = { kind: 'tussentijds', date: today(), locations: [], categories: [], supplier: '', threshold: '50,00', pct: '10', note: '' }
  saving.error.value = null
  saving.fieldErrors.value = {}
  localErrors.value = {}
  dialogOpen.value = true
}

async function submit(): Promise<void> {
  localErrors.value = {}
  const threshold = inputToCents(form.value.threshold)
  const pct = form.value.pct.trim()
  if (threshold === undefined) localErrors.value.threshold_cents = 'Geen geldig bedrag.'
  if (!/^\d{0,3}$/.test(pct)) localErrors.value.threshold_pct = 'Geef een percentage.'
  if (Object.keys(localErrors.value).length > 0) return
  const note = form.value.note.trim()
  const input: StartCountInput = {
    kind: form.value.kind,
    reference_date: form.value.date,
    locations: form.value.kind === 'jaar' ? [] : form.value.locations,
    categories: form.value.kind === 'jaar' ? [] : form.value.categories,
    supplier: form.value.kind === 'jaar' || form.value.supplier === '' ? undefined : form.value.supplier,
    threshold_cents: threshold ?? 0,
    threshold_pct: pct === '' ? 0 : Number(pct),
    note: note === '' ? null : note,
  }
  const result: { id: string | null } = { id: null }
  const ok = await saving.run(async () => {
    result.id = (await startCount(input)).id
  })
  if (!ok || result.id === null) return
  dialogOpen.value = false
  await router.push({ name: 'stock-count', params: { id: result.id } })
}
</script>

<template>
  <UiPageHeader
    title="Telling"
    subtitle="Voorraadtellingen: lijst bevriezen, blind tellen, verschillen boeken."
  >
    <template #actions>
      <UiButton
        v-if="can('voorraad.bewerken')"
        variant="primary"
        @click="openNew"
      >
        + Telling
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De tellingen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <div :aria-busy="loading ? 'true' : 'false'">
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="counts"
          :row-key="(count) => count.id"
          :row-to="(count) => ({ name: 'stock-count', params: { id: count.id } })"
          caption="Tellingen"
          :empty="loading ? 'Tellingen laden…' : 'Nog geen tellingen.'"
        >
          <template #cell-kind="{ row }">
            {{ row.kind === 'jaar' ? 'Jaartelling' : 'Tussentijds' }}
          </template>
          <template #cell-reference_date="{ row }">
            {{ dateText(row.reference_date) }}
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="statusTone(row.status)">
              {{ statusLabel(row.status) }}
            </UiPill>
          </template>
          <template #cell-difference="{ row }">
            {{ row.totals === null ? '–' : formatCents(row.totals.difference_cents ?? 0) }}
          </template>
          <template #cell-actions="{ row }">
            <RouterLink
              :to="{ name: 'stock-count', params: { id: row.id } }"
              :aria-label="`Telling ${row.number} openen`"
            >
              Openen
            </RouterLink>
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
          :page-sizes="[25]"
        />
      </div>
    </UiCard>
  </div>

  <UiDialog
    v-model:open="dialogOpen"
    title="Nieuwe telling"
  >
    <form
      id="count-form"
      novalidate
      @submit.prevent="submit"
    >
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Soort"
          :error="errorOf('kind')"
        >
          <UiSelect
            :id="id"
            :model-value="form.kind"
            :described-by="describedBy"
            :invalid="invalid"
            :options="kindOptions"
            @update:model-value="form.kind = $event as StartCountInput['kind']"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Peildatum"
          :error="errorOf('reference_date')"
        >
          <UiInput
            :id="id"
            v-model="form.date"
            type="date"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <LocationPick
          v-if="form.kind === 'tussentijds'"
          v-model="form.locations"
          class="full"
          :locations="locations"
          :error="locationsError ?? errorOf('locations')"
        />
        <UiField
          v-if="form.kind === 'tussentijds'"
          v-slot="{ id, describedBy }"
          class="full"
          label="Categorie"
          hint="Leeg = alle categorieën. De categorieën eronder horen erbij."
          :error="errorOf('categories')"
        >
          <CategoryPick
            :id="id"
            v-model="form.categories"
            :described-by="describedBy"
            :categories="categories"
          />
        </UiField>
        <UiField
          v-if="form.kind === 'tussentijds'"
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Leverancier (optioneel)"
          :error="errorOf('supplier')"
        >
          <UiSelect
            :id="id"
            v-model="form.supplier"
            :described-by="describedBy"
            :invalid="invalid"
            :options="supplierOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Hertellen vanaf (€)"
          hint="Verschil in waarde dat een hertelling vraagt."
          :error="errorOf('threshold_cents')"
        >
          <UiInput
            :id="id"
            v-model="form.threshold"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Of vanaf (%)"
          hint="Verschil ten opzichte van de verwachte voorraad."
          :error="errorOf('threshold_pct')"
        >
          <UiInput
            :id="id"
            v-model="form.pct"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Notitie"
          :error="errorOf('note')"
        >
          <UiInput
            :id="id"
            v-model="form.note"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiAlert
          v-if="saving.error.value"
          class="full"
          tone="error"
        >
          {{ saving.error.value }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="dialogOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="count-form"
        :busy="saving.busy.value"
      >
        Lijst bevriezen
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}
</style>
