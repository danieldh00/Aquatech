<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import {
  FREIGHT_SOURCES,
  bookFreightInvoice,
  describeRule,
  fetchFreightInvoices,
  fetchFreightLayers,
  freightPreload,
  previewFreightInvoice,
  updateFreightSettings,
  type FreightInvoice,
  type FreightLayer,
  type FreightPlan,
  type FreightSettings,
} from '@/api/freight'
import { formatDate } from '@/api/purchasing'
import { uploadStockFiles, type PendingFile } from '@/api/stockFiles'
import StockFilePick from '@/components/stock/StockFilePick.vue'
import StockFilesDialog from '@/components/stock/StockFilesDialog.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { formatCents, inputToCents } from '@/utils/money'
import { rowKey } from '@/utils/row-key'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'
import { quantityToInput } from '@/utils/quantity'

/**
 * Inkoop > Vracht (ADR 0120): the default percentage and the freight units, booking a freight invoice on receipts with a
 * preview of the split, and the booked invoices. The files of an invoice are kept with it (Melding: TAK-0677). Viewing and booking need `voorraad`, saving the setting needs `beheer`.
 */

const settings = ref<FreightSettings | null>(null)
const invoices = ref<FreightInvoice[]>([])
const layers = ref<FreightLayer[]>([])
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const savingSettings = useSubmit()
const booking = useSubmit()

const defaultPct = ref('')
const units = ref<{ key?: string; label: string; ldm: string }[]>([])
const canSave = computed(() => can('voorraad.volledig+instellingen.bewerken'))

const amount = ref('')
const carrier = ref('')
const invoiceNumber = ref('')
const invoiceDate = ref('')
const note = ref('')
const search = ref('')
const showAll = ref(false)
const chosen = ref<string[]>([])
const plan = ref<FreightPlan | null>(null)
/** Chosen before the invoice is booked; uploaded right after. */
const files = ref<PendingFile[]>([])
/** The booked invoice whose files are open, with files that could not be kept yet. */
const filesOf = ref<{ id: string; number: string; start: PendingFile[] } | null>(null)

/** Fills the settings form from what the server sent. */
function fill(loaded: FreightSettings): void {
  settings.value = loaded
  defaultPct.value = quantityToInput(loaded.default_pct)
  units.value = loaded.units.map((unit) => ({ key: unit.key, label: unit.label, ldm: unit.ldm.replace('.', ',') }))
}

onMounted(async () => {
  try {
    const [loaded, loadedInvoices, loadedLayers] = await freightPreload.take()
    fill(loaded)
    invoices.value = loadedInvoices
    layers.value = loadedLayers
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** Adds an empty unit row. */
function addUnit(): void {
  units.value.push({ label: '', ldm: '' })
}

/** Removes a unit row. */
function removeUnit(index: number): void {
  units.value.splice(index, 1)
}

async function saveSettings(): Promise<void> {
  notice.value = null
  const pct = readNumber(defaultPct.value)
  const kept = units.value.filter((unit) => unit.label.trim() !== '').map((unit) => ({ ...unit, label: unit.label.trim(), ldm: readNumber(unit.ldm) }))
  if (savingSettings.refuse({
    default_pct: pct === undefined && UNREADABLE_NUMBER,
    ...Object.fromEntries(kept.map((unit, index) => [`units.${String(index)}.ldm`, unit.ldm === undefined && UNREADABLE_NUMBER])),
  })) return
  const result: { saved: FreightSettings | null } = { saved: null }
  const ok = await savingSettings.run(async () => {
    result.saved = await updateFreightSettings({
      default_pct: pct ?? '',
      units: kept.map((unit) => ({ ...unit, ldm: unit.ldm ?? '' })),
    })
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'Vrachtinstelling opgeslagen.'
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
/** Reloads the receipts after a pause in typing or a change of the checkbox. */
function reloadLayers(): void {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    void fetchFreightLayers(search.value, showAll.value)
      .then((loaded) => {
        layers.value = loaded
      })
      .catch((error: unknown) => {
        loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
      })
  }, 250)
}
watch([search, showAll], reloadLayers)
watch([chosen, amount], () => {
  plan.value = null
})

/** Selects or deselects one receipt. */
function toggle(layerId: string, on: boolean): void {
  chosen.value = on ? [...chosen.value, layerId] : chosen.value.filter((id) => id !== layerId)
}

const amountCents = computed(() => inputToCents(amount.value))
const chosenText = computed(() => (chosen.value.length === 0 ? 'Geen ontvangst gekozen' : `${String(chosen.value.length)} gekozen`))

const layerColumns = [
  { key: 'pick', label: 'Kies' },
  { key: 'received_at', label: 'Ontvangen' },
  { key: 'article', label: 'Artikel' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'unit_cost', label: 'Inkoop per stuk', sortKey: 'unit_cost_cents', align: 'right' as const },
  { key: 'freight', label: 'Vracht', align: 'right' as const },
  { key: 'note', label: 'Opmerking' },
]
const planColumns = [
  { key: 'article', label: 'Artikel' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'rule', label: 'Regel' },
  { key: 'amount', label: 'Vracht', sortKey: 'amount_cents', align: 'right' as const },
]
const invoiceColumns = [
  { key: 'invoice_date', label: 'Datum' },
  { key: 'carrier', label: 'Vervoerder' },
  { key: 'invoice_number', label: 'Factuurnummer' },
  { key: 'amount', label: 'Bedrag', sortKey: 'amount_cents', align: 'right' as const },
  { key: 'layers', label: 'Ontvangsten', align: 'right' as const },
  { key: 'created_by', label: 'Geboekt door' },
  { key: 'files', label: 'Bestanden' },
]

/** The general error of the invoice form, when it is not about a field shown here. */
const bookingError = computed(() => {
  const fields = ['amount_cents', 'carrier', 'invoice_number', 'invoice_date', 'note']
  return fields.some((field) => booking.fieldError(field) !== undefined) ? null : (booking.fieldError('layer_ids') ?? booking.error.value)
})

async function preview(): Promise<void> {
  const cents = amountCents.value
  if (typeof cents !== 'number' || chosen.value.length === 0) {
    booking.error.value = 'Vul een bedrag in en kies minstens één ontvangst.'
    return
  }
  const result: { plan: FreightPlan | null } = { plan: null }
  const ok = await booking.run(async () => {
    result.plan = await previewFreightInvoice(chosen.value, cents)
  })
  if (ok) plan.value = result.plan
}

async function book(): Promise<void> {
  const cents = amountCents.value
  notice.value = null
  if (typeof cents !== 'number' || chosen.value.length === 0) {
    booking.error.value = 'Vul een bedrag in en kies minstens één ontvangst.'
    return
  }
  const number = invoiceNumber.value.trim()
  const ok = await booking.run(async () => {
    const booked = await bookFreightInvoice({
      amount_cents: cents,
      carrier: carrier.value.trim(),
      invoice_number: invoiceNumber.value.trim(),
      invoice_date: invoiceDate.value,
      note: note.value.trim(),
      layer_ids: chosen.value,
    })
    const failed = await uploadStockFiles({ type: 'freight-invoices', id: booked.id }, files.value)
    files.value = []
    // The invoice is booked; what could not be kept stays in sight with the reason.
    if (failed.length > 0) filesOf.value = { id: booked.id, number, start: failed }
  })
  if (!ok) return
  notice.value = `Vrachtfactuur ${number} geboekt. De kostprijs van de resterende voorraad is bijgewerkt.`
  amount.value = ''
  carrier.value = ''
  invoiceNumber.value = ''
  invoiceDate.value = ''
  note.value = ''
  chosen.value = []
  const [loadedInvoices, loadedLayers] = await Promise.all([fetchFreightInvoices(), fetchFreightLayers(search.value, showAll.value)])
  invoices.value = loadedInvoices
  layers.value = loadedLayers
}

async function closeFiles(changed: boolean): Promise<void> {
  filesOf.value = null
  if (changed) invoices.value = await fetchFreightInvoices().catch(() => invoices.value)
}

function filesLabel(count: number): string {
  return count === 0 ? 'Toevoegen' : `${String(count)} ${count === 1 ? 'bestand' : 'bestanden'}`
}
</script>

<template>
  <UiPageHeader
    title="Vracht"
    subtitle="De vracht van een zending komt per stuk bovenop de inkoopprijs van de ontvangst (FIFO). Verkoopprijzen worden niet automatisch aangepast."
  />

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
      De vracht kon niet worden geladen: {{ loadError }}
    </UiAlert>

    <form
      v-if="settings"
      novalidate
      @submit.prevent="saveSettings"
    >
      <UiCard title="Vracht in de kostprijs">
        <p class="muted">
          Per artikel, artikelgroep of categorie stel je een percentage van de inkoopwaarde in, of een aantal stuks per eenheid
          (bijv. 120 stuks per europallet). Zonder eigen regel geldt het standaardpercentage. Een vrachtfactuur vervangt de schatting;
          wat al verkocht is behoudt zijn kostprijs.
        </p>
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Standaardpercentage"
            hint="Schatting van de vracht als percentage van de inkoopwaarde."
            :error="savingSettings.fieldError('default_pct')"
          >
            <UiInput
              :id="id"
              v-model="defaultPct"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="!canSave"
              autocomplete="off"
            />
          </UiField>
        </UiFormGrid>

        <h3>Eenheden en laadmeters</h3>
        <p class="muted">
          Het aandeel in de vracht van artikelen per eenheid volgt de laadmeters die hun aantal inneemt.
        </p>
        <div
          v-for="(unit, index) in units"
          :key="rowKey(unit)"
          class="unit-row"
        >
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Eenheid"
            :error="savingSettings.fieldError(`units.${String(index)}.label`)"
          >
            <UiInput
              :id="id"
              v-model="unit.label"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="!canSave"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Laadmeters"
            :error="savingSettings.fieldError(`units.${String(index)}.ldm`)"
          >
            <UiInput
              :id="id"
              v-model="unit.ldm"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="!canSave"
              autocomplete="off"
            />
          </UiField>
          <UiButton
            variant="ghost"
            :disabled="!canSave"
            :aria-label="`Eenheid ${unit.label} weghalen`"
            @click="removeUnit(index)"
          >
            Weghalen
          </UiButton>
        </div>
        <UiAlert
          v-if="savingSettings.error.value && !savingSettings.fieldError('default_pct')"
          tone="error"
        >
          {{ savingSettings.error.value }}
        </UiAlert>
        <div class="actions">
          <UiButton
            :disabled="!canSave"
            @click="addUnit"
          >
            + Eenheid
          </UiButton>
          <span
            v-if="!canSave"
            class="muted"
          >Opslaan kan alleen met het recht Beheer.</span>
          <UiButton
            variant="primary"
            type="submit"
            :busy="savingSettings.busy.value"
            :disabled="!canSave"
          >
            Opslaan
          </UiButton>
        </div>
      </UiCard>
    </form>

    <UiEditArea right="voorraad.bewerken">
      <form
        novalidate
        @submit.prevent="book"
      >
        <UiCard title="Vrachtfactuur boeken">
          <UiFormGrid :columns="4">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Bedrag excl. btw"
              :error="booking.fieldError('amount_cents')"
            >
              <UiInput
                :id="id"
                v-model="amount"
                inputmode="decimal"
                placeholder="bijv. 900,00"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Vervoerder"
              :error="booking.fieldError('carrier')"
            >
              <UiInput
                :id="id"
                v-model="carrier"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Factuurnummer"
              :error="booking.fieldError('invoice_number')"
            >
              <UiInput
                :id="id"
                v-model="invoiceNumber"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Factuurdatum"
              hint="Leeg: vandaag."
              :error="booking.fieldError('invoice_date')"
            >
              <UiInput
                :id="id"
                v-model="invoiceDate"
                type="date"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Opmerking"
            :error="booking.fieldError('note')"
          >
            <UiInput
              :id="id"
              v-model="note"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>

          <div class="files">
            <h3>Bestanden</h3>
            <StockFilePick
              v-model="files"
              block="vracht"
              label="Vracht"
              :disabled="booking.busy.value"
            />
          </div>

          <div class="filters">
            <UiInput
              v-model="search"
              type="search"
              placeholder="Zoek ontvangst op artikel of opmerking"
              autocomplete="off"
            />
            <label class="check">
              <input
                v-model="showAll"
                type="checkbox"
                class="pick"
              >
              Ook ontvangsten met vrachtfactuur
            </label>
            <span class="muted">{{ chosenText }}</span>
          </div>

          <UiTable
            :columns="layerColumns"
            :rows="layers"
            :row-key="(row) => row.layer_id"
            caption="Ontvangsten"
            empty="Geen ontvangsten gevonden."
          >
            <template #cell-pick="{ row }">
              <input
                type="checkbox"
                class="pick"
                :checked="chosen.includes(row.layer_id)"
                :aria-label="`Ontvangst ${row.code} kiezen`"
                @change="toggle(row.layer_id, ($event.target as HTMLInputElement).checked)"
              >
            </template>
            <template #cell-received_at="{ row }">
              {{ formatDate(row.received_at) }}
            </template>
            <template #cell-article="{ row }">
              {{ row.code }} {{ row.name }}
            </template>
            <template #cell-quantity="{ row }">
              {{ row.quantity }}
            </template>
            <template #cell-unit_cost="{ row }">
              {{ row.unit_cost_cents === null ? 'onbekend' : formatCents(row.unit_cost_cents) }}
            </template>
            <template #cell-freight="{ row }">
              {{ row.freight_cents === null ? '–' : `${formatCents(row.freight_cents)} (${FREIGHT_SOURCES[row.freight_source] ?? row.freight_source})` }}
            </template>
            <template #cell-note="{ row }">
              {{ [row.note, row.invoices === '' ? '' : `factuur ${row.invoices}`].filter(Boolean).join(' · ') }}
            </template>
          </UiTable>

          <template v-if="plan">
            <h3>Verdeling</h3>
            <p class="muted">
              {{ plan.basis === 'regels' ? 'Verdeeld volgens de vrachtregels.' : 'Verdeeld naar inkoopwaarde.' }}
            </p>
            <UiAlert
              v-for="warning in plan.warnings"
              :key="warning"
              tone="info"
            >
              {{ warning }}
            </UiAlert>
            <UiTable
              :columns="planColumns"
              :rows="plan.lines"
              :row-key="(row) => row.layer_id"
              caption="Verdeling van de vrachtfactuur"
            >
              <template #cell-article="{ row }">
                {{ row.code }} {{ row.name }}
              </template>
              <template #cell-quantity="{ row }">
                {{ row.quantity }}
              </template>
              <template #cell-rule="{ row }">
                {{ describeRule(row.rule, settings?.units ?? []) }}
              </template>
              <template #cell-amount="{ row }">
                {{ formatCents(row.amount_cents) }}
              </template>
            </UiTable>
          </template>

          <UiAlert
            v-if="bookingError"
            tone="error"
          >
            {{ bookingError }}
          </UiAlert>
          <div class="actions">
            <UiButton
              :busy="booking.busy.value"
              @click="preview"
            >
              Verdeling tonen
            </UiButton>
            <UiButton
              variant="primary"
              type="submit"
              :busy="booking.busy.value"
            >
              Factuur boeken
            </UiButton>
          </div>
        </UiCard>
      </form>
    </UiEditArea>

    <UiCard title="Geboekte vrachtfacturen">
      <UiTable
        :columns="invoiceColumns"
        :rows="invoices"
        :row-key="(row) => row.id"
        caption="Geboekte vrachtfacturen"
        empty="Nog geen vrachtfacturen geboekt."
      >
        <template #cell-invoice_date="{ row }">
          {{ formatDate(row.invoice_date) }}
        </template>
        <template #cell-amount="{ row }">
          {{ formatCents(row.amount_cents) }}
        </template>
        <template #cell-layers="{ row }">
          {{ String(row.layers) }}
        </template>
        <template #cell-files="{ row }">
          <UiButton
            variant="ghost"
            :aria-label="`Bestanden van vrachtfactuur ${row.invoice_number}: ${filesLabel(row.files)}`"
            data-test="invoice-files"
            @click="filesOf = { id: row.id, number: row.invoice_number, start: [] }"
          >
            {{ filesLabel(row.files) }}
          </UiButton>
        </template>
      </UiTable>
    </UiCard>
  </div>
  <StockFilesDialog
    v-if="filesOf"
    :key="filesOf.id"
    :title="`Bestanden bij vrachtfactuur ${filesOf.number}`"
    :owner="{ type: 'freight-invoices', id: filesOf.id }"
    :blocks="['vracht']"
    :start="filesOf.start"
    @close="closeFiles"
  />
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

/* The forms are grid items: without this a wide table would stretch them past a narrow screen. */
.stack > * {
  min-width: 0;
}

h3 {
  margin: 16px 0 4px;
  font-size: 1rem;
}

.muted {
  color: var(--color-text-muted);
}

.unit-row {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto;
  gap: 8px 16px;
  align-items: end;
  margin-bottom: 8px;
}

.files {
  margin-top: 16px;
}

.filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  margin: 16px 0 8px;
}

.filters > :first-child {
  flex: 1 1 16rem;
}

.check {
  display: inline-flex;
  gap: 8px;
  align-items: center;
  min-height: var(--target-min);
}

.pick {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: center;
  justify-content: flex-end;
  margin-top: 12px;
}

@media (width < 600px) {
  .unit-row {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  }
}
</style>
