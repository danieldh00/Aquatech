<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  applyCustomerImport,
  downloadImportTemplate,
  previewCustomerImport,
  type ImportDone,
  type ImportPreview,
  type ImportStatus,
} from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { saveFile } from '@/utils/save-file'

/**
 * Klanten importeren uit Excel (ADR 0023). The same file goes up twice: first to check it (nothing is written),
 * then to write it. The server reads the .xlsx, so no spreadsheet library travels to the browser.
 */

const file = ref<File | null>(null)
const preview = ref<ImportPreview | null>(null)
const done = ref<ImportDone | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)
const skipErrors = ref(false)

const columns = [
  { key: 'line', label: 'Regel', width: 'small' as const },
  { key: 'status', label: 'Uitkomst' },
  { key: 'name', label: 'Klant' },
  { key: 'details', label: 'Wat gebeurt er' },
]

const statusLabel: Record<ImportStatus, { label: string; tone: 'success' | 'info' | 'neutral' | 'danger' }> = {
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
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}

function pick(event: Event): void {
  file.value = (event.target as HTMLInputElement).files?.[0] ?? null
  preview.value = null
  done.value = null
  error.value = null
}

function template(): Promise<void> {
  return run(async () => {
    const result = await downloadImportTemplate()
    saveFile(result.blob, result.filename)
  })
}

function check(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null) return undefined
  return run(async () => {
    done.value = null
    preview.value = await previewCustomerImport(chosen)
  })
}

function apply(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null) return undefined
  return run(async () => {
    done.value = await applyCustomerImport(chosen, skipErrors.value)
    preview.value = null
  })
}
</script>

<template>
  <UiPageHeader
    title="Klanten importeren"
    subtitle="Lees klanten in uit een Excel-bestand (.xlsx). Eerst controleren, dan pas opslaan."
  >
    <template #actions>
      <RouterLink
        class="back"
        :to="{ name: 'customers' }"
      >
        Terug naar klanten
      </RouterLink>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>

    <UiCard>
      <p class="intro">
        Een bestaande klant wordt herkend aan het e-mailadres, anders aan een unieke naam. Adressen worden bij het BAG
        gecontroleerd en zo opgeslagen als het BAG ze schrijft. Zakelijke gegevens en klantgroep kan alleen een beheerder inlezen.
      </p>
      <div class="row">
        <UiButton
          :busy="busy"
          @click="template"
        >
          Voorbeeldbestand downloaden
        </UiButton>
      </div>
      <UiField
        v-slot="{ id, describedBy }"
        label="Excel-bestand"
        hint="Hoogstens 500 klanten en 2 MB. De eerste regel bevat de kolomnamen."
      >
        <input
          :id="id"
          class="file"
          type="file"
          accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
          :aria-describedby="describedBy"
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

      <UiTable
        :columns="columns"
        :rows="preview.rows"
        :row-key="(row) => String(row.line)"
        caption="Controle van het bestand"
        empty="Het bestand bevat geen klanten."
      >
        <template #cell-status="{ row }">
          <UiPill :tone="statusLabel[row.status].tone">
            {{ statusLabel[row.status].label }}
          </UiPill>
        </template>
        <template #cell-name="{ row }">
          {{ row.name }}
          <span class="sub">{{ row.email }}</span>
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
          >{{ row.matched_by === null ? 'Wordt aangemaakt.' : 'Geen verschil.' }}</span>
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
          {{ writable }} klanten opslaan
        </UiButton>
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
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

.back {
  display: inline-flex;
  align-items: center;
  min-height: 44px;
  padding: 0 8px;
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
