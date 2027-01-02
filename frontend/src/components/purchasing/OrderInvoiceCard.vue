<script setup lang="ts">
import { computed, ref } from 'vue'

import { applyOrderInvoice, readOrderInvoice, type ComparisonRow, type InvoiceComparison } from '@/api/orderInvoices'
import { formatDate, type Order } from '@/api/purchasing'
import { pendingFile, uploadStockFiles } from '@/api/stockFiles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'

/**
 * A later invoice on a received purchase order (Melding: TAK-0021). The PDF is read and compared per line with what was
 * booked; the user ticks the prices to put through (only differences in price are ticked beforehand) and may correct
 * them. Quantities never change here: a difference in quantity is corrected with a count or a movement.
 * An invoice with lines of this order is kept with it (Melding: TAK-0677).
 */

const props = defineProps<{ order: Order }>()
const emit = defineEmits<{ changed: [order: Order]; kept: [] }>()

const reading = useSubmit()
const applying = useSubmit()
const comparison = ref<InvoiceComparison | null>(null)
const chosen = ref<Record<string, boolean>>({})
const prices = ref<Record<string, string>>({})
const notice = ref<string | null>(null)
const fileProblem = ref<string | null>(null)
const priceError = ref<string | null>(null)

const columns = [
  { key: 'pick', label: 'Bijwerken', width: 'small' },
  { key: 'article', label: 'Artikel', width: 'large' },
  { key: 'quantity', label: 'Aantal geboekt / factuur', align: 'right' },
  { key: 'booked', label: 'Prijs geboekt', sortKey: 'booked_cost_cents', align: 'right' },
  { key: 'price', label: 'Prijs factuur (€ per eenheid)', align: 'right', width: 'medium' },
] as const

const chosenCount = computed(() => comparison.value?.rows.filter((row) => chosen.value[row.line_id] === true).length ?? 0)
const quantityDiffers = computed(() => comparison.value?.rows.some((row) => row.quantity_diff !== null && row.quantity_diff !== '0') ?? false)
const freightDiffers = computed(() => {
  const read = comparison.value
  return read !== null && read.freight_cents !== null && read.freight_cents !== read.booked_freight_cents
})

/** Reads the chosen PDF and shows the comparison; price differences of sure links are ticked. */
async function onFile(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file === undefined) return
  notice.value = null
  fileProblem.value = null
  const result: { read: InvoiceComparison | null } = { read: null }
  const ok = await reading.run(async () => {
    result.read = await readOrderInvoice(props.order.id, file)
  })
  if (!ok || result.read === null) return
  comparison.value = result.read
  chosen.value = Object.fromEntries(result.read.rows.map((row) => [row.line_id, row.match === 'sure' && row.cost_diff_cents !== null && row.cost_diff_cents !== 0]))
  prices.value = Object.fromEntries(result.read.rows.map((row) => [row.line_id, centsToInput(row.document_cost_cents ?? row.booked_cost_cents)]))
  if (result.read.rows.some((row) => row.match !== 'none')) await keep(file)
}

/** Keeps the invoice with the order; a file that belongs to another order has no line here and is left out. */
async function keep(file: File): Promise<void> {
  if (!can('voorraad.bewerken')) return
  const [failed] = await uploadStockFiles({ type: 'orders', id: props.order.id }, [pendingFile(file, 'inkoop', 'factuur')])
  if (failed) fileProblem.value = `De factuur is gelezen, maar niet bij de order bewaard: ${failed.error ?? ''}`
  else emit('kept')
}

/** Puts the ticked prices through and shows the order again. */
async function onApply(): Promise<void> {
  const read = comparison.value
  if (read === null) return
  priceError.value = null
  const lines: { line_id: string; unit_cost_cents: number }[] = []
  for (const row of read.rows) {
    if (chosen.value[row.line_id] !== true) continue
    const cents = inputToCents(prices.value[row.line_id] ?? '')
    if (cents === null || cents === undefined) {
      priceError.value = `Vul een geldige prijs in bij ${row.code}.`
      return
    }
    lines.push({ line_id: row.line_id, unit_cost_cents: cents })
  }
  if (lines.length === 0) return
  const result: { changed: number; order: Order | null } = { changed: 0, order: null }
  const ok = await applying.run(async () => {
    const answer = await applyOrderInvoice(props.order.id, lines, read.document_number)
    result.changed = answer.changed
    result.order = answer.order
  })
  if (!ok || result.order === null) return
  comparison.value = null
  notice.value = `${String(result.changed)} ${result.changed === 1 ? 'prijs' : 'prijzen'} bijgewerkt. Wat al verkocht is houdt zijn kostprijs.`
  emit('changed', result.order)
}

/** "10 / 12" with the difference marked by the pill next to it. */
function quantityText(row: ComparisonRow): string {
  return `${row.booked_quantity} / ${row.document_quantity ?? '–'}`
}

/** "Factuur: 2 × zak van 10 à € 11,00" for an invoice line counted in packs; the price field holds the piece price. */
function packText(row: ComparisonRow): string {
  const pack = row.document_pack
  if (pack === null) return ''
  const price = pack.unit_cost_cents === null ? '' : ` à ${formatCents(pack.unit_cost_cents)}`
  return `Factuur: ${pack.quantity ?? '–'} × ${pack.name} van ${String(pack.qty)}${price}, omgerekend per stuk`
}
</script>

<template>
  <UiCard title="Factuur inlezen">
    <p class="intro">
      Komt de factuur later dan de ontvangst? Lees hem hier in. Je ziet per regel de afwijking in aantal en prijs.
      Na bevestigen worden de inkoopprijs van de order, de kostprijs van de voorraad die er nog ligt en de inkoopprijs van het artikel bijgewerkt.
    </p>
    <UiFormGrid>
      <UiField
        v-slot="{ id, describedBy }"
        label="Factuur (PDF)"
        hint="Prijzen veranderen pas als je op Prijzen bijwerken klikt. Past de factuur bij deze order, dan blijft hij erbij bewaard."
      >
        <input
          :id="id"
          class="file"
          type="file"
          accept="application/pdf"
          :aria-describedby="describedBy"
          :disabled="reading.busy.value"
          @change="onFile"
        >
      </UiField>
    </UiFormGrid>
    <UiAlert v-if="reading.busy.value">
      Factuur wordt gelezen…
    </UiAlert>
    <UiAlert
      v-if="reading.error.value"
      tone="error"
    >
      {{ reading.error.value }}
    </UiAlert>
    <UiAlert
      v-if="fileProblem"
      tone="warning"
    >
      {{ fileProblem }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>

    <template v-if="comparison">
      <p class="facts">
        <span>Document {{ comparison.document_number || '–' }}</span>
        <span v-if="comparison.document_date">van {{ formatDate(comparison.document_date) }}</span>
      </p>
      <UiTable
        :columns="columns"
        :rows="comparison.rows"
        :row-key="(row) => row.line_id"
        caption="Vergelijking factuur met ontvangst"
        empty="Geen regel van de factuur hoort bij deze order."
      >
        <template #cell-pick="{ row }">
          <input
            v-model="chosen[row.line_id]"
            type="checkbox"
            :aria-label="`Prijs van ${row.code} bijwerken`"
          >
        </template>
        <template #cell-article="{ row }">
          <span class="code">{{ row.code }}</span> {{ row.name }}
          <UiPill
            v-if="row.match === 'suggestion'"
            tone="warning"
          >
            voorstel, controleer
          </UiPill>
        </template>
        <template #cell-quantity="{ row }">
          {{ quantityText(row) }}
          <UiPill
            v-if="row.quantity_diff !== null && row.quantity_diff !== '0'"
            tone="warning"
          >
            {{ row.quantity_diff.startsWith('-') ? row.quantity_diff : `+${row.quantity_diff}` }}
          </UiPill>
          <span
            v-if="row.document_pack !== null"
            class="pack"
          >{{ packText(row) }}</span>
        </template>
        <template #cell-booked="{ row }">
          {{ formatCents(row.booked_cost_cents) }}
        </template>
        <template #cell-price="{ row }">
          <UiInput
            v-model="prices[row.line_id]"
            class="cell-input"
            inputmode="decimal"
            :aria-label="`Factuurprijs ${row.code}`"
          />
          <UiPill
            v-if="row.cost_diff_cents !== null && row.cost_diff_cents !== 0"
            :tone="row.cost_diff_cents > 0 ? 'danger' : 'success'"
          >
            {{ row.cost_diff_cents > 0 ? '+' : '−' }}{{ formatCents(Math.abs(row.cost_diff_cents)) }}
          </UiPill>
        </template>
      </UiTable>

      <UiAlert
        v-if="quantityDiffers"
        tone="warning"
      >
        Een aantal wijkt af. Aantallen veranderen hier niet: corrigeer de voorraad met een telling of mutatie.
      </UiAlert>
      <UiAlert
        v-if="freightDiffers"
        tone="warning"
      >
        Vracht op de factuur: {{ formatCents(comparison.freight_cents) }}, geboekt: {{ formatCents(comparison.booked_freight_cents) }}.
        Boek het verschil als vrachtfactuur op deze order.
      </UiAlert>
      <UiAlert v-if="comparison.extra.length > 0 || comparison.unmatched.length > 0">
        Niet op deze order:
        {{ [...comparison.extra.map((line) => line.code ?? line.name ?? ''), ...comparison.unmatched.map((line) => line.supplier_sku || line.description)].join(', ') }}.
      </UiAlert>
      <UiAlert v-if="comparison.missing.length > 0">
        Niet op de factuur: {{ comparison.missing.map((line) => line.code).join(', ') }}.
      </UiAlert>
      <UiAlert
        v-if="priceError || applying.error.value"
        tone="error"
      >
        {{ priceError ?? applying.error.value }}
      </UiAlert>
      <div class="buttons">
        <UiButton
          variant="primary"
          :busy="applying.busy.value"
          :disabled="chosenCount === 0"
          @click="onApply()"
        >
          Prijzen bijwerken ({{ chosenCount }})
        </UiButton>
        <UiButton
          variant="secondary"
          @click="comparison = null"
        >
          Sluiten
        </UiButton>
      </div>
    </template>
  </UiCard>
</template>

<style scoped>
.intro {
  margin: 0 0 12px;
  color: var(--color-text-muted);
}

.facts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 12px 0 8px;
}

.code {
  font-weight: 600;
}

.pack {
  display: block;
  font-size: 0.875em;
  color: var(--color-text-muted);
}

.cell-input {
  min-width: 100px;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 12px;
}

.file {
  box-sizing: border-box;
  max-width: 100%;
  min-height: var(--target-min);
  padding: 8px 0;
}
</style>
