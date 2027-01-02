<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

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
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useImportFile } from '@/composables/useImportFile'
import { formatCents } from '@/utils/money'
import { useSupplierOptions } from '@/views/inkoop/supplier-options'

import PendingPriceChanges from './PendingPriceChanges.vue'

/**
 * Price list of a supplier from Excel (ADR 0035), on the page Import en export. The file goes up twice: first to check
 * it (nothing is written), then to write it. Only the preferred supplier moves the article prices; a backup supplier
 * only gets its own purchase price. A price changed by hand is kept unless the user ticks "overschrijven".
 * ADR 0127: an effective date in the future puts the prices aside; an unknown row is skipped unless the user links it
 * to an article (suggestions on the name) or adds it as a new article; vanished articles can be archived.
 */

type Status = PriceListPreview['results'][number]['status']
type Row = PriceListPreview['results'][number]

const { options: suppliers, load: loadSuppliers } = useSupplierOptions()
const supplierId = ref('')
const { file, checked, pick: pickFile, readForCheck } = useImportFile()
const preview = ref<PriceListPreview | null>(null)
const done = ref<PriceListApplyResult | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)
const overwriteManual = ref(false)
const effectiveOn = ref('')
/** Per unknown line: '' = skip, 'nieuw' = add as new article, else the id of the article to link. */
const unknownChoice = ref<Record<number, string>>({})
const archive = ref<string[]>([])
const pendingVersion = ref(0)

const SOURCES: Record<string, string> = { artikel: 'artikel', categorie: 'categorie', lijst: 'deze lijst', leverancier: 'leverancier' }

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
const chosenUnknown = computed(() => Object.entries(unknownChoice.value).filter(([, choice]) => choice !== ''))
const toWrite = computed(() => writableRows.value.length - (overwriteManual.value ? 0 : manualLines.value.length) + chosenUnknown.value.length)
const archivable = computed(() => (preview.value?.vanished ?? []).filter((item) => item.can_archive))
/** Unchanged rows that withdraw a waiting price: saving such a list matters too, also without a new price (Melding: TAK-0388). */
const withdrawn = computed(() => (preview.value?.results ?? []).filter((row) => row.drops_waiting === true).length)
const writeLabel = computed(() => {
  if (toWrite.value === 0 && archive.value.length === 0 && withdrawn.value > 0) return `Klaarstaande prijzen laten vervallen (${String(withdrawn.value)})`
  return `${String(toWrite.value)} prijzen ${preview.value?.deferred === true ? 'klaarzetten' : 'opslaan'}`
})
const canWrite = computed(() => toWrite.value > 0 || archive.value.length > 0 || withdrawn.value > 0)

watch(effectiveOn, () => {
  preview.value = null
})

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
    // What is wrong with the file or its columns, such as a list without a code that tells the article.
    const fileProblem = caught instanceof ApiValidationError ? ['file', 'mapping', 'rows'].map((field) => caught.fieldErrors[field]?.[0]).find(Boolean) : undefined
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
  unknownChoice.value = {}
  archive.value = []
}

function pick(event: Event): void {
  pickFile(event)
  reset()
}

function check(): Promise<void> | undefined {
  const chosen = file.value
  if (chosen === null || supplierId.value === '') return undefined
  return run(async () => {
    done.value = null
    preview.value = null
    preview.value = await previewPriceListFile(supplierId.value, await readForCheck(chosen), effectiveOn.value)
    unknownChoice.value = {}
    archive.value = []
  })
}

function apply(): Promise<void> | undefined {
  const chosen = checked.value
  if (chosen === null || supplierId.value === '') return undefined
  return run(async () => {
    const links = chosenUnknown.value.filter(([, choice]) => choice !== 'nieuw').map(([line, articleId]) => ({ line: Number(line), articleId }))
    const creates = chosenUnknown.value.filter(([, choice]) => choice === 'nieuw').map(([line]) => Number(line))
    done.value = await applyPriceListFile(supplierId.value, chosen, {
      overwrite: overwriteManual.value ? manualLines.value : [],
      effectiveOn: effectiveOn.value,
      links,
      creates,
      archive: archive.value,
    })
    preview.value = null
    pendingVersion.value++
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

/** "korting 20,00% (categorie)" under the purchase price, only when a discount was applied to a gross price. */
function discountNote(row: Row): string {
  if (row.discount_source === undefined || row.discount_source === null || row.discount_pct === undefined || row.discount_pct === null) return ''
  return `korting ${row.discount_pct.replace('.', ',')}% (${SOURCES[row.discount_source] ?? row.discount_source})`
}

/** The choices for an unknown row: skip, add, or link to one of the suggested articles. */
function unknownOptions(row: Row): { value: string; label: string }[] {
  return [
    { value: '', label: 'Overslaan' },
    { value: 'nieuw', label: 'Toevoegen als nieuw artikel' },
    ...(row.suggestions ?? []).map((suggestion) => ({ value: suggestion.article_id, label: `Koppelen aan ${suggestion.code} (${suggestion.name})` })),
  ]
}

function chooseUnknown(line: number, choice: string): void {
  unknownChoice.value = { ...unknownChoice.value, [line]: choice }
}

/** "1 april 2027" for the effective date of a list. */
function formatDay(day: string): string {
  return new Date(`${day}T12:00:00`).toLocaleDateString('nl-NL', { day: 'numeric', month: 'long', year: 'numeric' })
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
      de Leverancierscode, de EAN-code of de artikelcode.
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
          :disabled="busy"
          @change="pick"
        >
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Ingangsdatum"
        hint="Leeg of vandaag: meteen. Later: de prijzen gaan op die dag in."
      >
        <UiInput
          :id="id"
          v-model="effectiveOn"
          type="date"
          :described-by="describedBy"
        />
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
      <template v-if="(done.scheduled ?? 0) > 0">
        {{ done.scheduled }} prijzen klaargezet voor {{ formatDay(done.effective_on ?? '') }}.
      </template>
      {{ done.added }} nieuw, {{ done.changed }} bijgewerkt, {{ done.unchanged }} ongewijzigd, {{ done.skipped }} overgeslagen.
      <template v-if="(done.linked ?? 0) + (done.created ?? 0) + (done.archived ?? 0) > 0">
        {{ done.linked ?? 0 }} gekoppeld, {{ done.created ?? 0 }} artikelen toegevoegd, {{ done.archived ?? 0 }} gearchiveerd.
      </template>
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
      <UiAlert
        v-if="preview.ignores_manufacturer_code"
        tone="warning"
      >
        De kolom "Fabrikantcode" wordt niet gelezen. Staan er de codes van de leverancier in? Noem de kolom dan "Leverancierscode".
      </UiAlert>
      <UiAlert
        v-if="preview.deferred"
        tone="info"
      >
        Ingangsdatum {{ formatDay(preview.effective_on ?? '') }}: de prijzen worden klaargezet en gaan op die dag vanzelf in.
      </UiAlert>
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
          <span
            v-if="discountNote(row)"
            class="sub"
          >{{ discountNote(row) }}</span>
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
          <UiSelect
            v-if="row.status === 'onbekend'"
            :model-value="unknownChoice[row.line] ?? ''"
            :options="unknownOptions(row)"
            :aria-label="`Keuze voor regel ${String(row.line)}`"
            class="choice"
            @update:model-value="chooseUnknown(row.line, String($event))"
          />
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
          :disabled="!canWrite"
          @click="apply"
        >
          {{ writeLabel }}
        </UiButton>
      </div>

      <section
        v-if="(preview.vanished ?? []).length > 0"
        class="vanished"
      >
        <h3 class="subtitle">
          Niet meer in deze lijst ({{ (preview.vanished ?? []).length }})
        </h3>
        <p class="muted">
          Deze artikelen stonden in een eerdere prijslijst van deze leverancier. Archiveer ze als de leverancier ze niet
          meer levert; een artikel met nog een andere leverancier blijft staan.
        </p>
        <ul class="vanished-list">
          <li
            v-for="item in preview.vanished"
            :key="item.article_id"
          >
            <label
              v-if="item.can_archive"
              class="archive"
            >
              <input
                v-model="archive"
                type="checkbox"
                :value="item.article_id"
              >
              {{ item.code }} {{ item.name }}: archiveren
            </label>
            <span v-else>{{ item.code }} {{ item.name }}: heeft nog {{ item.other_suppliers }} andere leverancier(s), blijft staan</span>
          </li>
        </ul>
        <p
          v-if="archivable.length > 0"
          class="muted"
        >
          Archiveren gebeurt samen met het opslaan van de prijzen.
        </p>
      </section>
    </template>

    <PendingPriceChanges
      v-if="supplierId !== ''"
      :key="`${supplierId}-${String(pendingVersion)}`"
      :supplier-id="supplierId"
    />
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

.choice {
  margin-top: 8px;
  max-width: 100%;
}

.subtitle {
  margin: 16px 0 8px;
  font-size: 1rem;
}

.muted {
  color: var(--color-text-muted);
}

.vanished-list {
  margin: 0;
  padding-left: 16px;
  overflow-wrap: anywhere;
}

.archive {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 24px;
}
</style>
