<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { categoryLabels, fetchCatalogue, type Catalogue } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import { applySpecImport, downloadSpecExport, previewSpecImport, type SpecImportPreview } from '@/api/specifications'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useImportFile } from '@/composables/useImportFile'
import { saveFile } from '@/utils/save-file'

/**
 * Card "Specificaties in Excel" (Melding: TAK-0160): download the specifications of a category (and the categories
 * below it) to fill in, filtered on brand, supplier or only articles without values; then upload the file, see what
 * changes (rows read, changes, unchanged, errors) and confirm. Nothing is written before "doorvoeren".
 */

const catalogue = ref<Catalogue | null>(null)
const categoryId = ref('')
const brandId = ref('')
const supplierId = ref('')
const onlyEmpty = ref(false)
const { file, checked, pick: pickFile, readForCheck } = useImportFile()
const preview = ref<SpecImportPreview | null>(null)
const doneText = ref<string | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)

const categoryOptions = computed(() => {
  const list = catalogue.value?.categories.filter((category) => !category.archived) ?? []
  const labels = categoryLabels(list)
  return [{ value: '', label: 'Kies een categorie' }, ...list.map((category) => ({ value: category.id, label: labels.get(category.id) ?? category.name }))]
})
const brandOptions = computed(() => [{ value: '', label: 'Alle merken' }, ...(catalogue.value?.brands ?? []).filter((brand) => !brand.archived).map((brand) => ({ value: brand.id, label: brand.name }))])
const supplierOptions = computed(() => [
  { value: '', label: 'Alle leveranciers' },
  ...(catalogue.value?.suppliers ?? []).filter((supplier) => !supplier.archived).map((supplier) => ({ value: supplier.id, label: supplier.name })),
])
const changeColumns = [
  { key: 'code', label: 'Artikel' },
  { key: 'attribute', label: 'Kenmerk' },
  { key: 'old', label: 'Was' },
  { key: 'new', label: 'Wordt' },
]
const errorColumns = [
  { key: 'line', label: 'Regel', width: 'small' as const },
  { key: 'code', label: 'Artikel' },
  { key: 'attribute', label: 'Kenmerk' },
  { key: 'message', label: 'Probleem' },
]

onMounted(async () => {
  try {
    catalogue.value = await fetchCatalogue()
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})

async function run(action: () => Promise<void>): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await action()
  } catch (caught) {
    const fileProblem = caught instanceof ApiValidationError ? (caught.fieldErrors.file?.[0] ?? caught.fieldErrors.category_id?.[0]) : undefined
    error.value = fileProblem ?? (caught instanceof ApiError ? caught.userMessage : 'Onbekende fout')
  } finally {
    busy.value = false
  }
}

function download(): Promise<void> {
  return run(async () => {
    const result = await downloadSpecExport({ categoryId: categoryId.value, brandId: brandId.value, supplierId: supplierId.value, onlyEmpty: onlyEmpty.value })
    saveFile(result.blob, result.filename)
  })
}

function pick(event: Event): void {
  pickFile(event)
  preview.value = null
  doneText.value = null
  error.value = null
}

function check(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null) return undefined
  return run(async () => {
    doneText.value = null
    preview.value = null
    preview.value = await previewSpecImport(await readForCheck(chosen))
  })
}

function apply(): Promise<void> | undefined {
  const chosen = checked.value
  if (chosen === null) return undefined
  return run(async () => {
    const result = await applySpecImport(chosen)
    preview.value = null
    doneText.value = `${String(result.changed)} wijzigingen doorgevoerd.`
  })
}
</script>

<template>
  <UiCard>
    <h2 class="title">
      Specificaties in Excel
    </h2>
    <p class="intro">
      Download de specificaties van een categorie (met de categorieën eronder), vul ze aan in Excel en lees het bestand
      weer in. Een artikelgroep staat er één keer met "gelijk voor alle varianten", gevolgd door de varianten.
    </p>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <UiAlert
      v-if="doneText"
      tone="success"
    >
      {{ doneText }}
    </UiAlert>
    <UiFormGrid>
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
      <UiField
        v-slot="{ id }"
        label="Merk"
      >
        <UiSelect
          :id="id"
          v-model="brandId"
          :options="brandOptions"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Leverancier"
      >
        <UiSelect
          :id="id"
          v-model="supplierId"
          :options="supplierOptions"
        />
      </UiField>
    </UiFormGrid>
    <div class="row">
      <label class="check">
        <input
          v-model="onlyEmpty"
          type="checkbox"
        >
        Alleen artikelen zonder specificaties
      </label>
      <UiButton
        :busy="busy"
        :disabled="categoryId === ''"
        @click="download"
      >
        Downloaden
      </UiButton>
    </div>

    <UiField
      v-slot="{ id, describedBy }"
      label="Ingevuld bestand"
      hint="Het bestand van hierboven, met de kolomnamen op de eerste regel."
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

    <template v-if="preview">
      <div class="counts">
        <UiPill>{{ preview.rows }} regels gelezen</UiPill>
        <UiPill tone="info">
          {{ preview.change_count }} wijzigingen
        </UiPill>
        <UiPill>{{ preview.unchanged }} ongewijzigd</UiPill>
        <UiPill :tone="preview.error_count > 0 ? 'danger' : 'neutral'">
          {{ preview.error_count }} fouten
        </UiPill>
      </div>
      <UiTable
        v-if="preview.errors.length > 0"
        caption="Fouten"
        :columns="errorColumns"
        :rows="preview.errors"
        :row-key="(row) => `${String(row.line)}-${row.attribute}`"
      />
      <UiTable
        v-if="preview.changes.length > 0"
        caption="Wijzigingen"
        :columns="changeColumns"
        :rows="preview.changes"
        :row-key="(row) => `${row.code}-${row.attribute}`"
      />
      <div class="row">
        <UiButton
          variant="primary"
          :busy="busy"
          :disabled="preview.change_count === 0 || preview.error_count > 0"
          @click="apply"
        >
          {{ preview.change_count }} wijzigingen doorvoeren
        </UiButton>
        <span
          v-if="preview.error_count > 0"
          class="muted"
        >Los eerst de fouten op in het bestand.</span>
      </div>
    </template>
  </UiCard>
</template>

<style scoped>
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
  margin-bottom: 16px;
}

.check {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 24px;
}
</style>
