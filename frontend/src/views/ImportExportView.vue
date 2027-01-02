<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { categoryLabels, fetchCatalogue, type Catalogue } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import {
  applyArticleImport,
  downloadArticleExport,
  downloadArticleTemplate,
  fetchExportBrands,
  previewArticleImport,
  type TransferDone,
  type TransferPreview,
  type TransferStatus,
} from '@/api/articleTransfer'
import ArticleRelatedRunCard from '@/components/articles/ArticleRelatedRunCard.vue'
import ArticleSpecRunCard from '@/components/articles/ArticleSpecRunCard.vue'
import ArticleThumbsCard from '@/components/articles/ArticleThumbsCard.vue'
import NewArticleImportCard from '@/components/articles/NewArticleImportCard.vue'
import SpecTransferCard from '@/components/articles/SpecTransferCard.vue'
import CountImportCard from '@/components/articles/CountImportCard.vue'
import PriceListImportCard from '@/components/purchasing/PriceListImportCard.vue'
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
import { useImportFile } from '@/composables/useImportFile'
import { can, moduleOn } from '@/session'
import { saveFile } from '@/utils/save-file'

/**
 * Import and export of articles in Excel (ADR 0042), all on one page: download the articles (all, or a brand, category or
 * search term, TAK-0674), download the example file, and read a file in. The file goes up twice: first to check it (nothing is written), then to write it.
 */

const { file, checked, pick: pickFile, readForCheck } = useImportFile()
const preview = ref<TransferPreview | null>(null)
const done = ref<TransferDone | null>(null)
/** Rows still to write while a large file is saved in parts. */
const remaining = ref(0)
const error = ref<string | null>(null)
const busy = ref(false)
const skipErrors = ref(false)

const search = ref('')
const brand = ref('')
const categoryId = ref('')
const choicesError = ref<string | null>(null)
const brands = ref<string[]>([])
const categories = ref<Catalogue['categories']>([])
const brandOptions = computed(() => [{ value: '', label: 'Alle merken' }, ...brands.value.map((name) => ({ value: name, label: name }))])
const categoryOptions = computed(() => {
  const list = categories.value.filter((category) => !category.archived)
  const labels = categoryLabels(list)
  return [{ value: '', label: 'Alle categorieën' }, ...list.map((category) => ({ value: category.id, label: labels.get(category.id) ?? category.name }))]
})
const selected = computed(() => search.value.trim() !== '' || brand.value !== '' || categoryId.value !== '')
const seesSuppliers = computed(() => can('gegevens.inkoopprijzen'))

onMounted(async () => {
  try {
    const [names, catalogue] = await Promise.all([fetchExportBrands(), fetchCatalogue()])
    brands.value = names
    categories.value = catalogue.categories
  } catch (caught) {
    choicesError.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})

const columns = [
  { key: 'line', label: 'Regel', width: 'small' as const },
  { key: 'status', label: 'Uitkomst' },
  { key: 'code', label: 'Artikel' },
  { key: 'details', label: 'Wat gebeurt er' },
]

const statusLabel: Record<TransferStatus, { label: string; tone: 'success' | 'info' | 'neutral' | 'danger' }> = {
  nieuw: { label: 'Nieuw', tone: 'success' },
  wijzigt: { label: 'Wijzigt', tone: 'info' },
  ongewijzigd: { label: 'Ongewijzigd', tone: 'neutral' },
  fout: { label: 'Fout', tone: 'danger' },
}

const writable = computed(() => (preview.value?.counts.nieuw ?? 0) + (preview.value?.counts.wijzigt ?? 0))
const wrong = computed(() => preview.value?.counts.fout ?? 0)
const canApply = computed(() => writable.value > 0 && (wrong.value === 0 || skipErrors.value))

async function run(action: () => Promise<void>): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await action()
  } catch (caught) {
    const fileProblem = caught instanceof ApiValidationError ? (caught.fieldErrors.file?.[0] ?? caught.fieldErrors.search?.[0]) : undefined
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

function exportArticles(): Promise<void> {
  return run(async () => {
    const result = await downloadArticleExport({ search: search.value, brand: brand.value, categoryId: categoryId.value })
    saveFile(result.blob, result.filename)
  })
}

function template(): Promise<void> {
  return run(async () => {
    const result = await downloadArticleTemplate()
    saveFile(result.blob, result.filename)
  })
}

function check(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null) return undefined
  return run(async () => {
    done.value = null
    preview.value = null
    preview.value = await previewArticleImport(await readForCheck(chosen))
  })
}

function apply(): Promise<void> | undefined {
  const chosen = checked.value
  if (chosen === null) return undefined
  return run(async () => {
    try {
      done.value = await applyArticleImport(chosen, skipErrors.value, (left) => {
        remaining.value = left
      })
      preview.value = null
    } finally {
      remaining.value = 0
    }
  })
}
</script>

<template>
  <UiPageHeader
    title="Import en export"
    subtitle="Artikelen uit en naar Excel (.xlsx). Eerst controleren, dan pas opslaan."
  />

  <div class="stack">
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>

    <UiCard>
      <h2 class="title">
        Artikelen exporteren
      </h2>
      <p class="intro">
        Alle artikelen in één Excel-bestand, of alleen een merk, categorie of zoekterm. Vul het bestand aan en lees het
        hieronder weer in.<template v-if="seesSuppliers">
          Op het tabblad Leveranciers staat per artikel een regel voor elke leverancier.
        </template>
      </p>
      <UiAlert
        v-if="choicesError"
        tone="error"
      >
        {{ choicesError }} De merken en categorieën om uit te kiezen zijn niet geladen.
      </UiAlert>
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoekterm"
          hint="Code, naam, merk of leverancier."
        >
          <UiInput
            :id="id"
            v-model="search"
            maxlength="100"
            :aria-describedby="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Merk"
        >
          <UiSelect
            :id="id"
            v-model="brand"
            :options="brandOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Categorie"
        >
          <UiSelect
            :id="id"
            v-model="categoryId"
            :options="categoryOptions"
          />
        </UiField>
      </UiFormGrid>
      <div class="row">
        <UiButton
          :busy="busy"
          @click="exportArticles"
        >
          {{ selected ? 'Exporteer selectie naar Excel' : 'Exporteer alles naar Excel' }}
        </UiButton>
        <UiButton
          :busy="busy"
          @click="template"
        >
          Importsjabloon downloaden
        </UiButton>
      </div>
    </UiCard>

    <UiCard>
      <h2 class="title">
        Artikelen importeren
      </h2>
      <p class="intro">
        Een bestaand artikel wordt herkend aan de code. Een lege cel laat het artikel zoals het is; oude nummers worden
        alleen toegevoegd en een leverancier verdwijnt nooit. Artikelgroepen en subartikelen maak je op het artikelscherm.
      </p>
      <UiField
        v-slot="{ id, describedBy }"
        label="Excel-bestand"
        hint="Hoogstens 5000 artikelen, waarvan 2000 nieuwe, en 10 MB. De eerste regel bevat de kolomnamen."
      >
        <input
          :id="id"
          class="file"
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
          Controleren
        </UiButton>
      </div>
    </UiCard>

    <UiAlert
      v-if="done"
      :tone="done.failed.length > 0 ? 'warning' : 'success'"
    >
      {{ done.created }} nieuw, {{ done.updated }} bijgewerkt, {{ done.unchanged }} ongewijzigd, {{ done.skipped }} overgeslagen.
      <ul v-if="done.failed.length > 0">
        <li
          v-for="item in done.failed"
          :key="item.line"
        >
          Regel {{ item.line }}: {{ item.message }}
        </li>
      </ul>
    </UiAlert>

    <UiCard v-if="preview">
      <div class="counts">
        <UiPill tone="success">
          {{ preview.counts.nieuw }} nieuw
        </UiPill>
        <UiPill tone="info">
          {{ preview.counts.wijzigt }} wijzigt
        </UiPill>
        <UiPill tone="neutral">
          {{ preview.counts.ongewijzigd }} ongewijzigd
        </UiPill>
        <UiPill tone="danger">
          {{ preview.counts.fout }} fout
        </UiPill>
      </div>
      <UiAlert
        v-if="preview.unknown.length > 0"
        tone="info"
      >
        Deze kolommen worden niet gebruikt: {{ preview.unknown.join(', ') }}.
      </UiAlert>

      <p
        v-if="preview.hidden > 0"
        class="intro"
      >
        Je ziet hier {{ preview.rows.length }} regels, de foute eerst. De aantallen hierboven gaan over het hele bestand.
      </p>

      <UiTable
        :columns="columns"
        :rows="preview.rows"
        :row-key="(row) => `${row.sheet}-${String(row.line)}`"
        caption="Controle van het bestand"
        empty="Het bestand bevat geen artikelen."
      >
        <template #cell-line="{ row }">
          {{ row.line }}
          <span
            v-if="row.sheet !== ''"
            class="sub"
          >{{ row.sheet }}</span>
        </template>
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
          <ul
            v-if="row.problems.length > 0 || row.changes.length > 0"
            class="details"
          >
            <li
              v-for="problem in row.problems"
              :key="problem"
            >
              {{ problem }}
            </li>
            <li
              v-for="change in row.changes"
              :key="change.label"
            >
              {{ change.label }}: {{ change.from === '' ? '(leeg)' : change.from }} wordt {{ change.to === '' ? '(leeg)' : change.to }}
            </li>
          </ul>
          <span
            v-if="row.problems.length === 0 && (row.changes.length === 0 || row.status === 'nieuw')"
            class="sub"
          >{{ row.status === 'nieuw' ? 'Wordt aangemaakt.' : 'Geen verschil.' }}</span>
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
          >
          Foute regels overslaan
        </label>
        <UiButton
          variant="primary"
          :busy="busy"
          :disabled="!canApply"
          @click="apply"
        >
          {{ writable }} artikelen opslaan
        </UiButton>
      </div>
      <p
        v-if="remaining > 0"
        class="intro"
        role="status"
      >
        Bezig met opslaan: nog {{ remaining }} artikelen. Laat deze pagina open.
      </p>
    </UiCard>

    <NewArticleImportCard v-if="can('artikelen.prijzen')" />

    <SpecTransferCard />

    <CountImportCard v-if="can('voorraad.correctie')" />

    <PriceListImportCard v-if="can('inkoop.bewerken+gegevens.inkoopprijzen')" />

    <ArticleThumbsCard v-if="can('artikelen.volledig')" />

    <ArticleSpecRunCard v-if="can('artikelen.volledig')" />

    <ArticleRelatedRunCard v-if="moduleOn('gerelateerde-artikelen') && can('artikelen.volledig')" />
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.title {
  margin: 0 0 8px;
  font-size: 15px;
}

.file {
  box-sizing: border-box;
  max-width: 100%;
  min-height: var(--target-min);
  padding: 8px 0;
}

.intro {
  margin: 0 0 16px;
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
  margin-bottom: 16px;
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
