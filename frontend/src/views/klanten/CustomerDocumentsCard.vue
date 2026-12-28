<script setup lang="ts">
import type { CardInvoice, CardOrder, CardQuote, CardWorkOrder } from '@/api/klanten'
import { formatDate } from '@/api/purchasing'
import UiCard from '@/components/ui/UiCard.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatCents } from '@/utils/money'

/**
 * The quotes, latest sales orders, work orders and invoices of a customer on the customer card (Melding: TAK-0104). A part is only
 * passed in when the user has its right; every row opens the document.
 */

defineProps<{ quotes?: CardQuote[]; orders?: CardOrder[]; workOrders?: CardWorkOrder[]; invoices?: CardInvoice[] }>()

const quoteColumns = [
  { key: 'number', label: 'Nummer' },
  { key: 'status_label', label: 'Status' },
  { key: 'title', label: 'Titel' },
  { key: 'total_cents', label: 'Totaal', right: 'gegevens.projectbedragen', align: 'right' as const },
  { key: 'date', label: 'Datum' },
]
const orderColumns = [
  { key: 'number', label: 'Nummer' },
  { key: 'status_label', label: 'Status' },
  { key: 'total_incl_cents', label: 'Totaal incl. btw', right: 'gegevens.projectbedragen', align: 'right' as const },
  { key: 'created_at', label: 'Besteld' },
]
const workOrderColumns = [
  { key: 'number', label: 'Nummer' },
  { key: 'status_label', label: 'Status' },
  { key: 'title', label: 'Titel' },
  { key: 'planned_date', label: 'Gepland' },
]
const invoiceColumns = [
  { key: 'number', label: 'Nummer' },
  { key: 'status_label', label: 'Status' },
  { key: 'kind', label: 'Soort' },
  { key: 'total_cents', label: 'Totaal', right: 'gegevens.projectbedragen', align: 'right' as const },
  { key: 'invoice_date', label: 'Factuurdatum' },
  { key: 'due_date', label: 'Vervaldatum' },
]
</script>

<template>
  <UiCard
    v-if="quotes"
    title="Offertes"
  >
    <UiTable
      :columns="quoteColumns"
      :rows="quotes"
      :row-key="(row) => row.id"
      :row-to="(row) => ({ name: 'quote', params: { id: row.id } })"
      caption="Offertes van deze klant"
      empty="Geen offertes."
    >
      <template #cell-total_cents="{ row }">
        {{ formatCents(row.total_cents) }}
      </template>
      <template #cell-date="{ row }">
        {{ formatDate(row.date) }}
      </template>
    </UiTable>
  </UiCard>
  <UiCard
    v-if="orders"
    title="Bestellingen"
  >
    <UiTable
      :columns="orderColumns"
      :rows="orders"
      :row-key="(row) => row.id"
      :row-to="(row) => ({ name: 'order', params: { id: row.id } })"
      caption="Laatste bestellingen van deze klant"
      empty="Geen bestellingen."
    >
      <template #cell-total_incl_cents="{ row }">
        {{ formatCents(row.total_incl_cents) }}
      </template>
      <template #cell-created_at="{ row }">
        {{ formatDate(row.created_at) }}
      </template>
    </UiTable>
  </UiCard>
  <UiCard
    v-if="workOrders"
    title="Werkorders"
  >
    <UiTable
      :columns="workOrderColumns"
      :rows="workOrders"
      :row-key="(row) => row.id"
      :row-to="(row) => ({ name: 'workorder', params: { id: row.id } })"
      caption="Werkorders van deze klant"
      empty="Geen werkorders."
    >
      <template #cell-planned_date="{ row }">
        {{ formatDate(row.planned_date) }}
      </template>
    </UiTable>
  </UiCard>
  <UiCard
    v-if="invoices"
    title="Facturen"
  >
    <UiTable
      :columns="invoiceColumns"
      :rows="invoices"
      :row-key="(row) => row.id"
      :row-to="(row) => ({ name: 'invoice', params: { id: row.id } })"
      caption="Facturen van deze klant"
      empty="Geen facturen."
    >
      <template #cell-number="{ row }">
        {{ row.number ?? 'Concept' }}
      </template>
      <template #cell-total_cents="{ row }">
        {{ formatCents(row.total_cents) }}
      </template>
      <template #cell-invoice_date="{ row }">
        {{ formatDate(row.invoice_date) }}
      </template>
      <template #cell-due_date="{ row }">
        {{ formatDate(row.due_date) }}
      </template>
    </UiTable>
  </UiCard>
</template>
