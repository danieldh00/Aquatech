<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError, ApiValidationError } from '@/api/errors'
import {
  applyPriceListFile,
  previewPriceListFile,
  type PriceListApplyResult,
  type PriceListPreview,
} from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatCents } from '@/utils/money'
import { useSupplierOptions } from '@/views/inkoop/supplier-options'

/**
 * Price list of a supplier from Excel (ADR 0035), on the page Import en export. The file goes up twice: first to check
 * it (nothing is written), then to write it. Only the preferred supplier moves the article prices; a backup supplier
 * only gets its own purchase price. A price changed by hand is kept unless the user ticks "overschrijven".
 */

type Status = PriceListPreview['results'][number]['status']
type Row = PriceListPreview['results'][number]

const { options: suppliers, load: loadSuppliers } = useSupplierOptions()
const supplierId = ref('')
const file = ref<File | null>(null)
const preview = ref<PriceListPreview | null>(null)
const done = ref<PriceListApplyResult | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)
const overwriteManual = ref(false)

const columns = [
  { key: 'line', label: 'Regel', width: 'small' as const },
  { key: 'status', label: 'Uitkomst' },
  { key: 'article', label: 'Artikel' },
  { key: 'cost', label: 'Inkoopprijs' },
  { key: 'sale', label: 'Verkoopprijs' },
  { key: 'notes', label: 'Opmerkingen' },
]

const statusLabel: Record<Status, { label: string; tone: 'success' | 'info' | 'neutral' | 'warning' | 'danger' }> = {
  nieuw: { label: 'Nieuw', tone: 'success' },
  wijzigt: { label: 'Wijzigt', tone: 'info' },
  ongewijzigd: { label: 'Ongewijzigd', tone: 'neutral' },
  onbekend: { label: 'Onbekend', tone: 'warning' },
  fout: { label: 'Fout', tone: 'danger' },
}

const writableRows = computed(() => (preview.value?.results ?? []).filter((row) => row.status === 'nieuw' || row.status === 'wijzigt'))
const manualLines = computed(() => writableRows.value.filter((row) => row.manual).map((row) => row.line))
const toWrite = computed(() => writableRows.value.length - (overwriteManual.value ? 0 : manualLines.value.length))

onMounted(() => {
  void loadSuppliers().catch(() => {
    error.value = 'De leveranciers konden niet worden geladen.'
  })
})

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

function reset(): void {
  preview.value = null
  done.value = null
  error.value = null
  overwriteManual.value = false
}

function pick(event: Event): void {
  file.value = (event.target as HTMLInputElement).files?.[0] ?? null
  reset()
}

function check(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null || supplierId.value === '') return undefined
  return run(async () => {
    done.value = null
    preview.value = await previewPriceListFile(supplierId.value, chosen)
  })
}

function apply(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null || supplierId.value === '') return undefined
  return run(async () => {
    done.value = await applyPriceListFile(supplierId.value, chosen, { overwrite: overwriteManual.value ? manualLines.value : [] })
    preview.value = null
  })
}

/** "€ 1,00 → € 1,20", or one price when it does not change. */
function priceChange(from: number | null, to: number | null): string {
  if (from === to) return formatCents(to)
  return `${formatCents(from)} → ${formatCents(to)}`
}

function articleOf(row: Row): string {
  return row.article_code ?? row.code ?? ''
}
</script>

<template>
  <UiCard>
    <h2 class="title">
      Prijslijst van een leverancier
    </h2>
    <p class="intro">
      Nieuwe inkoopprijzen uit de Excel-prijslijst van een leverancier. Bij de voorkeursleverancier volgt de verkoopprijs
      vanzelf de prijsfactor; een andere leverancier krijgt alleen zijn eigen inkoopprijs. Een artikel wordt herkend aan
      het artikelnummer van de leverancier, de EAN of de artikelcode.
    </p>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <div class="fields">
      <UiField
        v-slot="{ id, describedBy }"
        label="Leverancier"
      >
        <UiSelect
          :id="id"
          v-model="supplierId"
          :described-by="describedBy"
          :options="[{ value: '', label: 'Kies een leverancier' }, ...suppliers]"
          @update:model-value="reset"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Excel-bestand"
        hint="Hoogstens 5000 regels en 5 MB. De eerste regel bevat de kolomnamen."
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
    </div>
    <div class="row">
      <UiButton
        variant="primary"
        :busy="busy"
        :disabled="file === null || supplierId === ''"
        @click="check"
      >
        Prijslijst controleren
      </UiButton>
    </div>

    <UiAlert
      v-if="done"
      :tone="done.failed.length > 0 ? 'warning' : 'success'"
    >
      {{ done.added }} nieuw, {{ done.changed }} bijgewerkt, {{ done.unchanged }} ongewijzigd, {{ done.skipped }} overgeslagen.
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
          {{ preview.counts.wijzigt }} wijzigt
        </UiPill>
        <UiPill tone="neutral">
          {{ preview.counts.ongewijzigd }} ongewijzigd
        </UiPill>
        <UiPill tone="warning">
          {{ preview.counts.onbekend }} onbekend
        </UiPill>
        <UiPill tone="danger">
          {{ preview.counts.fout }} fout
        </UiPill>
      </div>

      <UiTable
        :columns="columns"
        :rows="preview.results"
        :row-key="(row) => String(row.line)"
        caption="Controle van de prijslijst"
        empty="Het bestand bevat geen regels."
      >
        <template #cell-status="{ row }">
          <UiPill :tone="statusLabel[row.status].tone">
            {{ statusLabel[row.status].label }}
          </UiPill>
        </template>
        <template #cell-article="{ row }">
          {{ articleOf(row) }}
          <span class="sub">{{ row.name }}</span>
        </template>
        <template #cell-cost="{ row }">
          {{ priceChange(row.old_cost_price_cents, row.new_cost_price_cents) }}
        </template>
        <template #cell-sale="{ row }">
          {{ priceChange(row.old_sale_price_cents, row.new_sale_price_cents) }}
        </template>
        <template #cell-notes="{ row }">
          <ul
            v-if="row.problems.length > 0 || row.warnings.length > 0 || row.manual"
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
            <li v-if="row.manual">
              Prijs is met de hand aangepast.
            </li>
          </ul>
        </template>
      </UiTable>

      <div class="row">
        <label
          v-if="manualLines.length > 0"
          class="check"
        >
          <input
            v-model="overwriteManual"
            type="checkbox"
          >
          Met de hand aangepaste prijzen ook overschrijven ({{ manualLines.length }})
        </label>
        <UiButton
          variant="primary"
          :busy="busy"
          :disabled="toWrite === 0"
          @click="apply"
        >
          {{ toWrite }} prijzen opslaan
        </UiButton>
      </div>
    </template>
  </UiCard>
</template>

<style scoped>
.title {
  margin: 0 0 8px;
  font-size: 1.125rem;
}

.intro {
  margin: 0 0 16px;
}

.fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 16px;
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
