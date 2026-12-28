<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError, ApiValidationError } from '@/api/errors'
import {
  applyNewArticleImport,
  downloadNewArticleErrors,
  downloadNewArticleTemplate,
  previewNewArticleImport,
  type TransferDone,
  type TransferPreview,
  type TransferStatus,
} from '@/api/articleTransfer'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useImportFile } from '@/composables/useImportFile'
import { saveFile } from '@/utils/save-file'

/**
 * Nieuwe artikelen importeren on the Import and export page (TAK-0019): a file of twelve fixed columns. An unknown
 * code makes a new article (not in the webshop); a known code only gets a new purchase price. The file is checked
 * first, the rows with a problem can be downloaded as Excel, and only then the good rows are written.
 */

const { file, checked, pick: pickFile, readForCheck } = useImportFile()
const preview = ref<TransferPreview | null>(null)
const done = ref<TransferDone | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)
const skipErrors = ref(false)

const columns = [
  { key: 'line', label: 'Regel', width: 'small' as const },
  { key: 'status', label: 'Uitkomst' },
  { key: 'code', label: 'Artikel' },
  { key: 'details', label: 'Wat gebeurt er' },
]

const statusLabel: Record<TransferStatus, { label: string; tone: 'success' | 'info' | 'neutral' | 'danger' }> = {
  nieuw: { label: 'Nieuw', tone: 'success' },
  wijzigt: { label: 'Bestaand: inkoopprijs', tone: 'info' },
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

function template(): Promise<void> {
  return run(async () => {
    const result = await downloadNewArticleTemplate()
    saveFile(result.blob, result.filename)
  })
}

function check(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null) return undefined
  return run(async () => {
    done.value = null
    preview.value = null
    preview.value = await previewNewArticleImport(await readForCheck(chosen))
  })
}

function errorsFile(): Promise<void> | undefined {
  const chosen = checked.value
  if (chosen === null) return undefined
  return run(async () => {
    const result = await downloadNewArticleErrors(chosen)
    saveFile(result.blob, result.filename)
  })
}

function apply(): Promise<void> | undefined {
  const chosen = checked.value
  if (chosen === null) return undefined
  return run(async () => {
    done.value = await applyNewArticleImport(chosen, skipErrors.value)
    preview.value = null
  })
}
</script>

<template>
  <UiCard>
    <h2 class="title">
      Nieuwe artikelen importeren
    </h2>
    <p class="intro">
      Twaalf vaste kolommen. Een nieuwe code maakt een artikel aan dat niet in de webshop staat; een bestaande code
      verandert alleen de inkoopprijs. Een onbekende eenheid, categorie, merk of leverancier is een fout: er wordt niets
      aangemaakt.
    </p>
    <div class="row">
      <UiButton
        :busy="busy"
        @click="template"
      >
        Sjabloon nieuwe artikelen downloaden
      </UiButton>
    </div>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <UiField
      v-slot="{ id, describedBy }"
      label="Excel-bestand met nieuwe artikelen"
      hint="Hoogstens 1000 regels en 2 MB. De eerste regel bevat de kolomnamen."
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
        Nieuwe artikelen controleren
      </UiButton>
    </div>

    <UiAlert
      v-if="done"
      :tone="done.failed.length > 0 ? 'warning' : 'success'"
    >
      {{ done.created }} nieuw, {{ done.updated }} inkoopprijs aangepast, {{ done.unchanged }} ongewijzigd, {{ done.skipped }} overgeslagen.
      <ul v-if="done.failed.length > 0">
        <li
          v-for="item in done.failed"
          :key="item.line"
        >
          Regel {{ item.line }}: {{ item.message }}
        </li>
      </ul>
    </UiAlert>

    <template v-if="preview">
      <div class="counts">
        <UiPill tone="success">
          {{ preview.counts.nieuw }} nieuw
        </UiPill>
        <UiPill tone="info">
          {{ preview.counts.wijzigt }} bestaand met andere prijs
        </UiPill>
        <UiPill tone="neutral">
          {{ preview.counts.ongewijzigd }} ongewijzigd
        </UiPill>
        <UiPill tone="danger">
          {{ preview.counts.fout }} fout
        </UiPill>
      </div>
      <UiTable
        :columns="columns"
        :rows="preview.rows"
        :row-key="(row) => String(row.line)"
        caption="Controle van het bestand met nieuwe artikelen"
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
              :key="change.field"
            >
              {{ change.label }}: {{ change.from === '' ? '(leeg)' : change.from }} wordt {{ change.to === '' ? '(leeg)' : change.to }}
            </li>
          </ul>
          <span
            v-else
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
            class="skip"
            type="checkbox"
          >
          Foute regels overslaan
        </label>
        <UiButton
          v-if="wrong > 0"
          :busy="busy"
          @click="errorsFile"
        >
          Foutenoverzicht downloaden (Excel)
        </UiButton>
        <UiButton
          variant="primary"
          :busy="busy"
          :disabled="!canApply"
          @click="apply"
        >
          {{ writable }} regels opslaan
        </UiButton>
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
