<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import {
  categoryLabels,
  downloadPriceOverview,
  fetchPriceOverview,
  fetchPriceSettings,
  priceSettingsPreload, updatePriceSettings,
  type Catalogue,
  type PriceOverviewRow,
  type PriceSettings,
} from '@/api/articles'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { isAbortError, useLeaveSignal } from '@/composables/useLeaveSignal'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { formatCents, formatFactor, inputToFactor } from '@/utils/money'
import { keepTyped } from '@/utils/keep-typed'
import { saveFile } from '@/utils/save-file'

/**
 * Artikelen > Prijsfactor: default factor, rounding and the factors per category and supplier. Viewing needs `voorraad`,
 * saving needs `beheer`; a changed factor price becomes a proposal in Prijzen na te kijken (Melding: TAK-0165).
 */

const settings = ref<PriceSettings | null>(null)
const catalogue = ref<Catalogue | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const leaveSignal = useLeaveSignal()

const defaultFactor = ref('')
const roundingMode = ref('')
const roundingDirection = ref('')
/** Typed factor per category id and per supplier id; empty means no own factor. */
const categoryFactors = ref<Record<string, string>>({})
const supplierFactors = ref<Record<string, string>>({})

const overview = ref<PriceOverviewRow[]>([])
const overviewError = ref(false)
const exporting = useSubmit()
const overviewColumns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'cost', label: 'Inkoop', right: 'gegevens.inkoopprijzen' },
  { key: 'factor', label: 'Factor' },
  { key: 'source', label: 'Bron' },
  { key: 'sale', label: 'Verkoop nu' },
  { key: 'new', label: 'Verkoop nieuw', sortKey: 'new_price_cents' },
  { key: 'margin', label: 'Marge nu / nieuw', right: 'gegevens.marges' },
  { key: 'problem', label: 'Opmerking' },
]

/** A margin as "12,5%", or a dash when it cannot be calculated. */
function formatMargin(value: number | null): string {
  return value === null ? '–' : `${value.toFixed(1).replace('.', ',')}%`
}

/** Downloads the overview as Excel. */
async function exportOverview(): Promise<void> {
  await exporting.run(async () => {
    const result = await downloadPriceOverview()
    saveFile(result.blob, result.filename)
  })
}

const canSave = computed(() => can('instellingen.bewerken'))

/** The settings as they show in the form. */
function formOf(loaded: PriceSettings) {
  return {
    fields: {
      defaultFactor: loaded.default_factor === null ? '' : formatFactor(loaded.default_factor),
      roundingMode: loaded.rounding_mode,
      roundingDirection: loaded.rounding_direction,
    },
    categories: Object.fromEntries(loaded.categories.map((entry) => [entry.id, formatFactor(entry.factor)])),
    suppliers: Object.fromEntries(loaded.suppliers.map((entry) => [entry.id, formatFactor(entry.factor)])),
  }
}

/** Fills the form from the settings the server sent; with `keep` everything that was typed stays. */
function fill(loaded: PriceSettings, keep = false): void {
  const before = settings.value
  let next = formOf(loaded)
  if (keep && before !== null) {
    const old = formOf(before)
    next = {
      fields: keepTyped({ defaultFactor: defaultFactor.value, roundingMode: roundingMode.value, roundingDirection: roundingDirection.value }, old.fields, next.fields),
      categories: keepTyped(categoryFactors.value, old.categories, next.categories),
      suppliers: keepTyped(supplierFactors.value, old.suppliers, next.suppliers),
    }
  }
  settings.value = loaded
  defaultFactor.value = next.fields.defaultFactor
  roundingMode.value = next.fields.roundingMode
  roundingDirection.value = next.fields.roundingDirection
  categoryFactors.value = next.categories
  supplierFactors.value = next.suppliers
}

onMounted(async () => {
  try {
    const [loaded, loadedCatalogue] = await priceSettingsPreload.take()
    catalogue.value = loadedCatalogue
    fill(loaded)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
  await loadOverview()
})

/** The overview loads apart from the settings: when it fails the form still works. */
async function loadOverview(): Promise<void> {
  overviewError.value = false
  try {
    overview.value = await fetchPriceOverview(undefined, leaveSignal)
  } catch (error) {
    if (isAbortError(error)) return
    overview.value = []
    overviewError.value = true
  }
}

const labels = computed(() => categoryLabels(catalogue.value?.categories ?? []))
const categoryRows = computed(() =>
  (catalogue.value?.categories ?? []).map((category) => ({ id: category.id, name: labels.value.get(category.id) ?? category.name })),
)
const supplierRows = computed(() =>
  (catalogue.value?.suppliers ?? []).map((supplier) => ({ id: supplier.id, name: supplier.archived ? `${supplier.name} (gearchiveerd)` : supplier.name })),
)
const columns = (label: string) => [
  { key: 'name', label },
  { key: 'factor', label: 'Eigen factor' },
]

/** Only the rows with a value are sent: the server replaces the whole list. */
function filled(values: Record<string, string>): { id: string; factor: string }[] {
  const result: { id: string; factor: string }[] = []
  for (const [id, text] of Object.entries(values)) {
    const factor = inputToFactor(text)
    if (factor !== null) result.push({ id, factor })
  }
  return result
}

/** Server errors with a key that has no field on this screen (default_factor aside) are shown in general. */
const generalError = computed(() => (saving.fieldError('default_factor') === undefined ? saving.error.value : null))
/** The ids of the last save in the order they were sent: the server names a wrong factor by its place in the list. */
const sent = ref<{ categories: string[]; suppliers: string[] }>({ categories: [], suppliers: [] })
/** The message per category or supplier whose factor was refused. */
const rowErrors = computed(() => {
  const errors: Record<string, string> = {}
  for (const [key, messages] of Object.entries(saving.fieldErrors.value)) {
    const [list = '', index = ''] = key.split('.')
    const id = index === '' ? undefined : list === 'categories' ? sent.value.categories[Number(index)] : list === 'suppliers' ? sent.value.suppliers[Number(index)] : undefined
    if (id !== undefined && messages[0] !== undefined) errors[id] = messages[0]
  }
  return errors
})
/** The refused rows by name, and the messages about a list as a whole. */
const listErrors = computed(() => [
  ...[...categoryRows.value, ...supplierRows.value].flatMap((row) => (rowErrors.value[row.id] === undefined ? [] : [`${row.name}: ${rowErrors.value[row.id] ?? ''}`])),
  ...['categories', 'suppliers'].flatMap((list) => saving.fieldError(list) ?? []),
])

async function save(): Promise<void> {
  const result: { saved: PriceSettings | null } = { saved: null }
  notice.value = null
  const categories = filled(categoryFactors.value)
  const suppliers = filled(supplierFactors.value)
  sent.value = { categories: categories.map((entry) => entry.id), suppliers: suppliers.map((entry) => entry.id) }
  const ok = await saving.run(async () => {
    try {
      result.saved = await updatePriceSettings({
        default_factor: inputToFactor(defaultFactor.value),
        rounding_mode: roundingMode.value,
        rounding_direction: roundingDirection.value,
        categories,
        suppliers,
        version: settings.value?.version,
      })
    } catch (error) {
      // Somebody else saved meanwhile: show their factors too, so the next save holds both.
      if (error instanceof ApiError && error.code === 'changed') fill(await fetchPriceSettings(), true)
      throw error
    }
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  await loadOverview()
  notice.value = 'Opgeslagen. Gewijzigde factorprijzen staan als voorstel bij Prijzen na te kijken.'
}
</script>

<template>
  <UiPageHeader
    title="Prijsfactor"
    subtitle="Verkoopprijs = kostprijs (inkoop + transport) × factor, daarna afronding. Rangorde: artikel > voorkeursleverancier > categorie > standaard."
  />

  <form
    class="stack"
    novalidate
    @submit.prevent="save"
  >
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
      De prijsfactor kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="!canSave"
      tone="info"
    >
      Alleen een beheerder kan de factoren wijzigen.
    </UiAlert>

    <template v-if="settings">
      <p class="kpi">
        {{ String(settings.factor_articles) }} artikelen volgen de factor
      </p>

      <UiCard>
        <h2>Standaard en afronding</h2>
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Standaardfactor"
            hint="Leeg: geen standaardfactor."
            :error="saving.fieldError('default_factor')"
          >
            <UiInput
              :id="id"
              v-model="defaultFactor"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="!canSave"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Afronding"
            :error="saving.fieldError('rounding_mode')"
          >
            <UiSelect
              :id="id"
              v-model="roundingMode"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="!canSave"
              :options="settings.rounding_modes"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Richting"
            :error="saving.fieldError('rounding_direction')"
          >
            <UiSelect
              :id="id"
              v-model="roundingDirection"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="!canSave"
              :options="settings.rounding_directions"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>

      <UiCard>
        <h2>Factor per categorie</h2>
        <UiTable
          :columns="columns('Categorie')"
          :rows="categoryRows"
          :row-key="(row) => row.id"
          caption="Factor per categorie"
          empty="Nog geen categorieën."
        >
          <template #cell-factor="{ row }">
            <UiInput
              v-model="categoryFactors[row.id]"
              inputmode="decimal"
              :aria-label="`Factor voor ${row.name}`"
              :invalid="rowErrors[row.id] !== undefined"
              :disabled="!canSave"
              placeholder="Geen eigen factor"
              autocomplete="off"
            />
          </template>
        </UiTable>
      </UiCard>

      <UiCard>
        <h2>Factor per leverancier</h2>
        <UiTable
          :columns="columns('Leverancier')"
          :rows="supplierRows"
          :row-key="(row) => row.id"
          caption="Factor per leverancier"
          empty="Nog geen leveranciers."
        >
          <template #cell-factor="{ row }">
            <UiInput
              v-model="supplierFactors[row.id]"
              inputmode="decimal"
              :aria-label="`Factor voor ${row.name}`"
              :invalid="rowErrors[row.id] !== undefined"
              :disabled="!canSave"
              placeholder="Geen eigen factor"
              autocomplete="off"
            />
          </template>
        </UiTable>
      </UiCard>

      <UiCard>
        <h2>Overzicht</h2>
        <UiAlert
          v-if="overviewError"
          tone="error"
        >
          Het overzicht kon niet worden geladen.
        </UiAlert>
        <UiTable
          v-else
          :columns="overviewColumns"
          :rows="overview"
          :row-key="(row) => row.id"
          caption="Artikelen die de factor volgen"
          empty="Geen artikelen die de factor volgen."
        >
          <template #cell-cost="{ row }">
            {{ formatCents(row.cost_price_cents) }}
          </template>
          <template #cell-factor="{ row }">
            {{ row.factor === null ? '–' : formatFactor(row.factor) }}
          </template>
          <template #cell-source="{ row }">
            {{ row.source ?? '–' }}
          </template>
          <template #cell-sale="{ row }">
            {{ formatCents(row.sale_price_cents) }}
          </template>
          <template #cell-new="{ row }">
            {{ formatCents(row.new_price_cents) }}
          </template>
          <template #cell-margin="{ row }">
            {{ formatMargin(row.margin_pct) }} / {{ formatMargin(row.new_margin_pct) }}
          </template>
        </UiTable>
        <UiAlert
          v-if="exporting.error.value"
          tone="error"
        >
          {{ exporting.error.value }}
        </UiAlert>
        <div class="actions">
          <UiButton
            type="button"
            :busy="exporting.busy.value"
            @click="exportOverview"
          >
            Exporteer naar Excel
          </UiButton>
        </div>
      </UiCard>

      <UiAlert
        v-for="message in listErrors"
        :key="message"
        tone="error"
      >
        {{ message }}
      </UiAlert>
      <UiAlert
        v-if="generalError"
        tone="error"
      >
        {{ generalError }}
      </UiAlert>

      <div class="actions">
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
          :disabled="!canSave"
        >
          Opslaan
        </UiButton>
      </div>
    </template>
  </form>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

h2 {
  margin: 0 0 12px;
  font-size: 15px;
}

.kpi {
  margin: 0;
  font-weight: 600;
}

.actions {
  display: flex;
  justify-content: flex-end;
}
</style>
