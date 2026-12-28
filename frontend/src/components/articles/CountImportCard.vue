<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { categoryLabels, fetchCatalogue, type Category } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import {
  applyCountImport,
  downloadCountErrors,
  downloadCountSheet,
  previewCountImport,
  type CountImportDone,
  type CountImportPreview,
  type CountImportStatus,
} from '@/api/stockCountImport'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useImportFile } from '@/composables/useImportFile'
import { can } from '@/session'
import { formatCents } from '@/utils/money'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { saveFile } from '@/utils/save-file'

/**
 * Telling importeren on the Import and export page: the stock list with the columns Geteld aantal, Inkoopprijs and
 * Inkoopdatum filled in goes back in. The file is checked first (nothing is written); only articles whose count
 * differs from the stock are booked, as a `telling` movement.
 */

const { file, checked, pick: pickFile, readForCheck } = useImportFile()
const preview = ref<CountImportPreview | null>(null)
const done = ref<CountImportDone | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)
const skipErrors = ref(false)

// The sheet to count with, of one category or of everything.
const categories = ref<Category[]>([])
const sheetCategory = ref('')
const sheetSupplier = ref('')
const sheetBrand = ref('')
const sheetOnlyWithStock = ref(false)
const suppliers = ref<{ id: string; name: string }[]>([])
const brands = ref<{ id: string; name: string }[]>([])
const supplierOptions = computed(() => [{ value: '', label: 'Alle leveranciers' }, ...suppliers.value.map((supplier) => ({ value: supplier.id, label: supplier.name }))])
const brandOptions = computed(() => [{ value: '', label: 'Alle merken' }, ...brands.value.map((brand) => ({ value: brand.id, label: brand.name }))])
const categoryOptions = computed(() => {
  const labels = categoryLabels(categories.value)
  return [
    { value: '', label: 'Alle categorieën' },
    ...categories.value.filter((category) => !category.archived).map((category) => ({ value: category.id, label: labels.get(category.id) ?? category.name })),
  ]
})

onMounted(async () => {
  try {
    const catalogue = await fetchCatalogue()
    categories.value = catalogue.categories
    suppliers.value = catalogue.suppliers.filter((supplier) => !supplier.archived)
    brands.value = catalogue.brands.filter((brand) => !brand.archived)
  } catch {
    categories.value = []
  }
})

/** Downloads the sheet with the count columns for the chosen category. */
async function downloadSheet(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    const result = await downloadCountSheet({ category: sheetCategory.value, supplier: sheetSupplier.value, brand: sheetBrand.value, onlyWithStock: sheetOnlyWithStock.value })
    saveFile(result.blob, result.filename)
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}

/** Downloads the lines with an error of the checked file as Excel. */
function downloadErrors(): Promise<void> | undefined {
  const chosen = checked.value
  if (chosen === null) return undefined
  return run(async () => {
    const result = await downloadCountErrors(chosen)
    saveFile(result.blob, result.filename)
  })
}

const columns = [
  { key: 'line', label: 'Regel', width: 'small' as const },
  { key: 'status', label: 'Uitkomst' },
  { key: 'code', label: 'Artikel' },
  { key: 'details', label: 'Wat gebeurt er' },
]

const statusLabel: Record<CountImportStatus, { label: string; tone: 'info' | 'neutral' | 'danger' }> = {
  wijzigt: { label: 'Wijzigt', tone: 'info' },
  ongewijzigd: { label: 'Ongewijzigd', tone: 'neutral' },
  overgeslagen: { label: 'Overgeslagen', tone: 'neutral' },
  fout: { label: 'Fout', tone: 'danger' },
}

const writable = computed(() => preview.value?.counts.wijzigt ?? 0)
const wrong = computed(() => preview.value?.counts.fout ?? 0)
const canApply = computed(() => writable.value > 0 && (wrong.value === 0 || skipErrors.value))

async function run(action: () => Promise<void>): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await action()
  } catch (caught) {
    const fileProblem = caught instanceof ApiValidationError ? caught.fieldErrors.file?.[0] : undefined
    error.value = fileProblem ?? (caught instanceof ApiError ? caught.userMessage : 'Onbekende fout')
  } finally {
    busy.value = false
  }
}

function pick(event: Event): void {
  pickFile(event)
  skipErrors.value = false
  preview.value = null
  done.value = null
  error.value = null
}

function check(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null) return undefined
  return run(async () => {
    done.value = null
    preview.value = null
    preview.value = await previewCountImport(await readForCheck(chosen))
  })
}

function apply(): Promise<void> | undefined {
  const chosen = checked.value
  if (chosen === null) return undefined
  return run(async () => {
    done.value = await applyCountImport(chosen, skipErrors.value)
    preview.value = null
  })
}
</script>

<template>
  <UiCard>
    <h2 class="title">
      Telling importeren
    </h2>
    <p class="intro">
      Vul in een Excel-bestand de kolommen <strong>Artikelcode</strong> en <strong>Geteld aantal</strong> in, en eventueel
      <template v-if="can('gegevens.inkoopprijzen')"><strong>Inkoopprijs</strong>, </template><strong>Inkoopdatum</strong> en <strong>Opmerking telling</strong>. Een lege
      <strong>Geteld aantal</strong> wordt overgeslagen. Dezelfde artikelcode op meer regels geeft meer voorraadlagen.
      Eerst volgt een controle; er wordt pas iets geboekt als je op opslaan drukt. De telling geldt op dat moment: importeer hem dus
      meteen na het tellen. Tel alleen wat er ligt; wat al uit het schap is voor een werkorder of bestelling maar nog niet is afgeboekt, telt de app erbij.
    </p>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <div class="sheet">
      <UiField
        v-slot="{ id, describedBy }"
        label="Tellijst downloaden voor"
        hint="De artikelen met voorraadbeheer van deze categorie, met de kolommen om in te vullen."
      >
        <UiSelect
          :id="id"
          v-model="sheetCategory"
          :described-by="describedBy"
          :options="categoryOptions"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Leverancier"
      >
        <UiSelect
          :id="id"
          v-model="sheetSupplier"
          :described-by="describedBy"
          :options="supplierOptions"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Merk"
      >
        <UiSelect
          :id="id"
          v-model="sheetBrand"
          :described-by="describedBy"
          :options="brandOptions"
        />
      </UiField>
      <label class="check">
        <input
          v-model="sheetOnlyWithStock"
          type="checkbox"
          data-test="count-only-stock"
        >
        Alleen artikelen met voorraad
      </label>
      <UiButton
        :busy="busy"
        @click="downloadSheet"
      >
        Tellijst downloaden
      </UiButton>
    </div>
    <UiField
      v-slot="{ id, describedBy }"
      label="Excel-bestand met telling"
      hint="Hoogstens 5000 regels en 2 MB. De eerste regel bevat de kolomnamen."
    >
      <input
        :id="id"
        class="file"
        data-test="count-file"
        type="file"
        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
        :aria-describedby="describedBy"
        :disabled="busy"
        @change="pick"
      >
    </UiField>
    <div class="row">
      <UiButton
        variant="primary"
        :busy="busy"
        :disabled="file === null"
        @click="check"
      >
        Telling controleren
      </UiButton>
    </div>

    <UiAlert
      v-if="done"
      :tone="done.failed.length > 0 ? 'warning' : 'success'"
    >
      {{ done.updated }} artikelen bijgewerkt, {{ done.unchanged }} ongewijzigd, {{ done.skipped }} overgeslagen.
      <ul v-if="done.failed.length > 0">
        <li
          v-for="item in done.failed"
          :key="item.line"
        >
          Regel {{ item.line }} ({{ item.code }}): {{ item.message }}
        </li>
      </ul>
    </UiAlert>

    <template v-if="preview">
      <div class="counts">
        <UiPill tone="info">
          {{ preview.counts.wijzigt }} wijzigt
        </UiPill>
        <UiPill tone="neutral">
          {{ preview.counts.ongewijzigd }} ongewijzigd
        </UiPill>
        <UiPill tone="neutral">
          {{ preview.counts.overgeslagen }} overgeslagen
        </UiPill>
        <UiPill tone="danger">
          {{ preview.counts.fout }} fout
        </UiPill>
        <UiPill
          v-if="can('gegevens.inkoopprijzen') && preview.counts.wijzigt > 0"
          tone="neutral"
          data-test="count-value"
        >
          Waardeverschil {{ formatCents(preview.totals.value_difference_cents) }}
        </UiPill>
      </div>
      <p
        v-if="can('gegevens.inkoopprijzen') && preview.totals.without_price > 0"
        class="sub"
      >
        Bij {{ preview.totals.without_price }} artikelen is geen inkoopprijs bekend: die tellen niet mee in het waardeverschil.
      </p>
      <UiTable
        :columns="columns"
        :rows="preview.rows"
        :row-key="(row) => String(row.line)"
        caption="Controle van de telling"
        empty="Het bestand bevat geen artikelen."
      >
        <template #cell-status="{ row }">
          <UiPill :tone="statusLabel[row.status].tone">
            {{ statusLabel[row.status].label }}
          </UiPill>
        </template>
        <template #cell-code="{ row }">
          {{ row.code }}
          <span class="sub">{{ row.name }}</span>
        </template>
        <template #cell-details="{ row }">
          <span
            v-if="row.value_difference_cents !== null"
            class="sub"
          >Waardeverschil {{ formatCents(row.value_difference_cents) }}</span>
          <ul
            v-if="row.problems.length > 0 || row.warnings.length > 0 || row.changes.length > 0"
            class="details"
          >
            <li
              v-for="problem in row.problems"
              :key="problem"
            >
              {{ problem }}
            </li>
            <li
              v-for="warning in row.warnings"
              :key="warning"
            >
              {{ warning }}
            </li>
            <li
              v-for="change in row.changes"
              :key="change.label"
            >
              {{ change.label }}: {{ change.from === '' ? '(leeg)' : change.from }} wordt {{ change.to === '' ? '(leeg)' : change.to }}
            </li>
          </ul>
          <span
            v-else
            class="sub"
          >Geen verschil.</span>
        </template>
      </UiTable>
      <div class="row">
        <label
          v-if="wrong > 0"
          class="check"
        >
          <input
            v-model="skipErrors"
            type="checkbox"
            data-test="skip-errors"
          >
          Artikelen met fouten overslaan
        </label>
        <UiButton
          v-if="wrong > 0"
          :busy="busy"
          @click="downloadErrors"
        >
          Foutenbestand downloaden
        </UiButton>
        <UiButton
          variant="primary"
          :busy="busy"
          :disabled="!canApply"
          @click="apply"
        >
          {{ writable }} artikelen boeken
        </UiButton>
      </div>
    </template>
  </UiCard>
</template>

<style scoped>
.sheet {
  display: grid;
  gap: 8px;
  margin-bottom: 16px;
}

.title {
  margin: 0 0 8px;
  font-size: 15px;
}

.intro {
  margin: 0 0 16px;
}

.file {
  box-sizing: border-box;
  max-width: 100%;
  min-height: var(--target-min);
  padding: 8px 0;
}

.row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin: 16px 0;
}

.counts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 16px 0;
}

.check {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 24px;
}

.sub {
  display: block;
  color: var(--color-text-muted);
  font-size: 0.875rem;
  overflow-wrap: anywhere;
}

.details {
  margin: 0;
  padding-left: 16px;
}
</style>
