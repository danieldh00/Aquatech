<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatQuantity } from '@/api/purchasing'
import { formatCents } from '@/utils/money'

import { backupText } from './order-status'
import { boxAdvice } from './order-quantities'
import { choosePack, documentText, packOptions, packText, type LineRow } from './order-lines'

/** The lines of one purchase order: editable inputs for a concept, received columns for an ordered order. */
/** `orderQty` gives "Bestellen per" of an article at the chosen supplier; 1 = per piece. */
const props = defineProps<{ columns: { key: string; label: string; align?: 'right' }[]; orderQty: (articleId: string) => number }>()
const emit = defineEmits<{ remove: [row: LineRow] }>()
const rows = defineModel<LineRow[]>('rows', { required: true })

/** The warning of a line as a list of at most one, so the template reads it once. */
function advices(row: LineRow) {
  const advice = boxAdvice(row, props.orderQty(row.articleId))
  return advice === null ? [] : [advice]
}
</script>

<template>
  <UiTable
    :columns="columns"
    :rows="rows"
    :row-key="(row) => row.key"
    caption="Regels van de inkooporder"
    empty="Nog geen regels."
  >
    <template #cell-article="{ row }">
      <span class="code">{{ row.code }}</span> {{ row.name }}
      <span class="muted">({{ row.unit }})</span>
      <div
        v-if="row.line?.supplier_product_name"
        class="muted"
      >
        Productnaam: {{ row.line.supplier_product_name }}
      </div>
      <div
        v-if="row.line?.supplier_note"
        class="muted"
      >
        Opmerking: {{ row.line.supplier_note }}
      </div>
      <div
        v-if="row.line === null && row.packChoices.length > 0"
        class="pack-choice"
      >
        <UiSelect
          :model-value="row.packChoice"
          :options="packOptions(row)"
          :aria-label="`Verpakking ${row.code}`"
          @update:model-value="choosePack(row, $event)"
        />
      </div>
      <p
        v-if="row.pack && row.line === null && row.price === ''"
        class="pack muted"
      >
        Prijs per stuk en artikelnummer volgen uit de verpakking.
      </p>
      <p
        v-else-if="row.pack"
        class="pack"
      >
        {{ packText(row) }}
      </p>
      <p
        v-else-if="row.price === '' && columns.some((column) => column.key === 'price')"
        class="pack muted"
      >
        Lege prijs: de prijs van deze leverancier wordt ingevuld.
      </p>
      <p
        v-if="documentText(row) !== ''"
        class="pack"
      >
        {{ documentText(row) }}
      </p>
      <p
        v-if="row.line?.backup"
        class="backup"
      >
        {{ backupText(row.line.backup) }}
      </p>
    </template>
    <template #cell-sku="{ row }">
      <div class="cell-input">
        <UiInput
          v-model="row.sku"
          :aria-label="`Artikelnummer leverancier ${row.code}`"
          autocomplete="off"
        />
      </div>
    </template>
    <template #cell-quantity="{ row }">
      <div class="cell-input cell-input--small">
        <UiInput
          v-model="row.quantity"
          inputmode="decimal"
          :aria-label="`Aantal ${row.code}`"
          autocomplete="off"
        />
        <div
          v-for="advice in advices(row)"
          :key="advice.per"
          class="box"
          role="status"
        >
          <div>Gaat per {{ advice.per }}.</div>
          <UiButton
            :aria-label="`Maak er ${String(advice.roundTo)} van bij ${row.code}`"
            @click="row.quantity = String(advice.roundTo)"
          >
            Maak er {{ advice.roundTo }} van
          </UiButton>
        </div>
      </div>
    </template>
    <template #cell-price="{ row }">
      <div class="cell-input cell-input--small">
        <UiInput
          v-model="row.price"
          inputmode="decimal"
          :aria-label="`Prijs per eenheid ${row.code}`"
          autocomplete="off"
        />
      </div>
    </template>
    <template #cell-amount="{ row }">
      {{ formatCents(row.line?.amount_cents) }}
    </template>
    <template #cell-freight="{ row }">
      {{ row.line?.freight_cents == null ? '–' : formatCents(row.line.freight_cents) }}
    </template>
    <template #cell-cost_incl="{ row }">
      {{ row.line?.cost_incl_freight_cents == null ? '–' : formatCents(row.line.cost_incl_freight_cents) }}
    </template>
    <template #cell-actions="{ row }">
      <UiButton
        variant="ghost"
        :aria-label="`${row.code} weghalen`"
        @click="emit('remove', row)"
      >
        Weghalen
      </UiButton>
    </template>
    <template #cell-sku_text="{ row }">
      {{ row.sku === '' ? '–' : row.sku }}
    </template>
    <template #cell-ordered="{ row }">
      {{ row.line ? formatQuantity(row.line.quantity) : row.quantity }}
    </template>
    <template #cell-received="{ row }">
      {{ row.line ? formatQuantity(row.line.received_quantity) : '–' }}
    </template>
    <template #cell-open="{ row }">
      {{ row.line ? formatQuantity(row.line.open_quantity) : '–' }}
    </template>
    <template #cell-unit_cost="{ row }">
      {{ formatCents(row.line?.unit_cost_cents) }}
    </template>
    <template #cell-receive="{ row }">
      <div class="cell-input cell-input--small">
        <UiInput
          v-model="row.receiveNow"
          inputmode="decimal"
          :aria-label="`Nu ontvangen ${row.code}`"
          autocomplete="off"
        />
      </div>
    </template>
  </UiTable>
</template>

<style scoped>
.code {
  font-weight: 600;
}

.muted {
  color: var(--color-text-muted);
}

.pack-choice {
  max-width: 260px;
  margin: 4px 0 0;
}

.pack,
.backup {
  margin: 4px 0 0;
  color: var(--color-text);
  font-size: 0.875rem;
}

.box {
  margin-top: 4px;
  color: var(--color-warn-text);
  font-size: 0.875rem;
  white-space: nowrap;
}

.cell-input {
  min-width: 140px;
}

.cell-input--small {
  min-width: 90px;
}
</style>
