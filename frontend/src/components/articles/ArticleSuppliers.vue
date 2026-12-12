<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { updateArticleSuppliers, type Article, type Catalogue, type SupplierLinkInput } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { centsToInput, inputToCents } from '@/utils/money'

import { allMessages, inputToInt } from './submit-errors'

/** Card "Leveranciers": the suppliers of an article with their own sku, price, order quantity and lead time. */

const props = defineProps<{ article: Article; catalogue: Catalogue }>()
const emit = defineEmits<{ saved: [article: Article] }>()

interface Row {
  supplierId: string
  name: string
  sku: string
  cost: string
  orderQty: string
  leadDays: string
  preferred: boolean
}

const rows = ref<Row[]>([])
const adding = ref('')
const localError = ref<string | null>(null)
const submit = useSubmit()

const columns = [
  { key: 'name', label: 'Leverancier' },
  { key: 'sku', label: 'Artikelnummer leverancier' },
  { key: 'cost', label: 'Inkoopprijs' },
  { key: 'order_qty', label: 'Bestellen per' },
  { key: 'lead_days', label: 'Levertijd (dagen)' },
  { key: 'preferred', label: 'Voorkeur' },
  { key: 'actions', label: '', align: 'right' as const },
]

watch(() => props.article, (article) => {
  rows.value = article.suppliers.map((link) => ({
    supplierId: link.supplier_id,
    name: link.supplier_name,
    sku: link.supplier_sku ?? '',
    cost: centsToInput(link.cost_price_cents),
    orderQty: link.order_qty === null ? '' : String(link.order_qty),
    leadDays: link.lead_days === null ? '' : String(link.lead_days),
    preferred: link.preferred,
  }))
}, { immediate: true })

const addOptions = computed(() => [
  { value: '', label: 'Leverancier toevoegen…' },
  ...props.catalogue.suppliers
    .filter((supplier) => !supplier.archived && !rows.value.some((row) => row.supplierId === supplier.id))
    .map((supplier) => ({ value: supplier.id, label: supplier.name })),
])

function addRow(supplierId: string): void {
  adding.value = ''
  const supplier = props.catalogue.suppliers.find((candidate) => candidate.id === supplierId)
  if (supplier === undefined) return
  rows.value = [...rows.value, { supplierId, name: supplier.name, sku: '', cost: '', orderQty: '', leadDays: '', preferred: false }]
}

function removeRow(row: Row): void {
  rows.value = rows.value.filter((candidate) => candidate !== row)
}

/** At most one preferred supplier: choosing one clears the others. */
function prefer(row: Row): void {
  for (const candidate of rows.value) candidate.preferred = candidate === row
}

async function save(): Promise<void> {
  localError.value = null
  const links: SupplierLinkInput[] = []
  for (const row of rows.value) {
    const cost = inputToCents(row.cost)
    const orderQty = inputToInt(row.orderQty)
    const leadDays = inputToInt(row.leadDays)
    if (cost === undefined || orderQty === undefined || leadDays === undefined) {
      localError.value = `${row.name}: controleer de bedragen en aantallen.`
      return
    }
    links.push({
      supplier_id: row.supplierId,
      supplier_sku: row.sku.trim() === '' ? null : row.sku.trim(),
      cost_price_cents: cost,
      order_qty: orderQty,
      lead_days: leadDays,
      preferred: row.preferred,
    })
  }
  const result: { article: Article | null } = { article: null }
  const ok = await submit.run(async () => {
    result.article = await updateArticleSuppliers(props.article.id, links)
  })
  if (ok && result.article !== null) emit('saved', result.article)
}
</script>

<template>
  <UiCard title="Leveranciers">
    <form
      novalidate
      class="suppliers"
      @submit.prevent="save"
    >
      <UiAlert
        v-if="localError"
        tone="error"
      >
        {{ localError }}
      </UiAlert>
      <UiAlert
        v-for="message in allMessages(submit.error.value, submit.fieldErrors.value)"
        :key="message"
        tone="error"
      >
        {{ message }}
      </UiAlert>
      <UiTable
        :columns="columns"
        :rows="rows"
        :row-key="(row) => row.supplierId"
        caption="Leveranciers van dit artikel"
        empty="Nog geen leveranciers gekoppeld."
      >
        <template #cell-sku="{ row }">
          <div class="suppliers__cell">
            <UiInput
              v-model="row.sku"
              :aria-label="`Artikelnummer leverancier ${row.name}`"
            />
          </div>
        </template>
        <template #cell-cost="{ row }">
          <div class="suppliers__cell">
            <UiInput
              v-model="row.cost"
              inputmode="decimal"
              :aria-label="`Inkoopprijs ${row.name}`"
            />
          </div>
        </template>
        <template #cell-order_qty="{ row }">
          <div class="suppliers__cell">
            <UiInput
              v-model="row.orderQty"
              inputmode="numeric"
              :aria-label="`Bestellen per ${row.name}`"
            />
          </div>
        </template>
        <template #cell-lead_days="{ row }">
          <div class="suppliers__cell">
            <UiInput
              v-model="row.leadDays"
              inputmode="numeric"
              :aria-label="`Levertijd ${row.name}`"
            />
          </div>
        </template>
        <template #cell-preferred="{ row }">
          <input
            type="radio"
            name="preferred-supplier"
            :checked="row.preferred"
            :aria-label="`${row.name} is de voorkeursleverancier`"
            @change="prefer(row)"
          >
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            variant="ghost"
            :aria-label="`${row.name} verwijderen`"
            @click="removeRow(row)"
          >
            Verwijderen
          </UiButton>
        </template>
      </UiTable>
      <div class="suppliers__buttons">
        <div class="suppliers__add">
          <UiSelect
            v-model="adding"
            aria-label="Leverancier toevoegen"
            :options="addOptions"
            @update:model-value="addRow"
          />
        </div>
        <UiButton
          type="submit"
          variant="primary"
          :busy="submit.busy.value"
        >
          Leveranciers opslaan
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.suppliers {
  display: grid;
  gap: 12px;
}

.suppliers__buttons {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}

.suppliers__cell {
  min-width: 7rem;
}

.suppliers__add {
  flex: 1 1 16rem;
  max-width: 24rem;
}
</style>
