<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { addArticlePrice, fetchPriceHistory, type PriceHistoryRow } from '@/api/supplierPrices'
import type { Article } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents, inputToCents } from '@/utils/money'

/**
 * Card "Inkoopprijs met ingangsdatum": add a purchase price at a supplier of the article with a date (today = at once,
 * later = waits and takes effect that day; the sale price follows the price factor) and the history of earlier
 * prices from price lists and typed prices. TAK-0065.
 */

const props = defineProps<{ article: Article }>()
const emit = defineEmits<{ added: [] }>()

const supplierId = ref('')
const price = ref('')
const effectiveOn = ref('')
const history = ref<PriceHistoryRow[]>([])
const pending = ref<PriceHistoryRow[]>([])
const localError = ref<string | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const submit = useSubmit()

const supplierOptions = computed(() => [
  { value: '', label: 'Kies een leverancier…' },
  ...props.article.suppliers.map((link) => ({ value: link.supplier_id, label: link.supplier_name })),
])

const columns = [
  { key: 'effective_on', label: 'Ingangsdatum' },
  { key: 'supplier_name', label: 'Leverancier' },
  { key: 'cost', label: 'Inkoopprijs' },
  { key: 'source', label: 'Bron' },
]

onMounted(load)

async function load(): Promise<void> {
  loadError.value = null
  try {
    const result = await fetchPriceHistory(props.article.id)
    history.value = result.history
    pending.value = result.pending
  } catch (caught) {
    loadError.value = caught instanceof ApiError ? caught.userMessage : 'De prijsgeschiedenis kon niet worden geladen.'
  }
}

function formatDay(day: string): string {
  return new Date(`${day}T12:00:00`).toLocaleDateString('nl-NL', { day: 'numeric', month: 'short', year: 'numeric' })
}

function sourceLabel(row: PriceHistoryRow): string {
  if (row.source === 'ingepland') return 'Ingepland'
  if (row.source === 'prijslijst') return row.file_name === '' ? 'Prijslijst' : `Prijslijst ${row.file_name}`
  const labels: Record<string, string> = { artikel: 'Artikelkaart', bulk: 'Bulkwijziging', ontvangst: 'Ontvangst', inkoop: 'Ontvangst of factuur', telling: 'Telling', import: 'Import', voorkeursleverancier: 'Voorkeursleverancier' }
  return labels[row.source] ?? 'Handmatig'
}

/** The price, with the earlier one when the change of the article itself knows it. */
function costText(row: PriceHistoryRow): string {
  const old = row.old_cost_price_cents
  return old === null || old === undefined ? formatCents(row.cost_price_cents) : `${formatCents(row.cost_price_cents)} (was ${formatCents(old)})`
}

async function save(): Promise<void> {
  localError.value = null
  notice.value = null
  const cents = inputToCents(price.value)
  if (supplierId.value === '') {
    localError.value = 'Kies een leverancier.'
    return
  }
  if (cents === undefined || cents === null || cents < 1) {
    localError.value = 'Vul een geldige inkoopprijs in.'
    return
  }
  const result: { value: { result: string; effective_on: string } | null } = { value: null }
  const ok = await submit.run(async () => {
    result.value = await addArticlePrice(props.article.id, { supplier_id: supplierId.value, cost_price_cents: cents, effective_on: effectiveOn.value === '' ? null : effectiveOn.value })
  })
  if (!ok || result.value === null) return
  notice.value = result.value.result === 'ingepland' ? `De prijs gaat in op ${formatDay(result.value.effective_on)}.` : 'De prijs is doorgevoerd.'
  price.value = ''
  effectiveOn.value = ''
  await load()
  emit('added')
}
</script>

<template>
  <UiCard title="Inkoopprijs met ingangsdatum">
    <form
      novalidate
      class="price-history"
      @submit.prevent="save"
    >
      <UiAlert
        v-if="localError || submit.error.value"
        tone="error"
      >
        {{ localError ?? submit.error.value }}
      </UiAlert>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <div class="price-history__form">
        <label>
          Leverancier
          <UiSelect
            v-model="supplierId"
            aria-label="Leverancier"
            :options="supplierOptions"
          />
        </label>
        <label>
          Inkoopprijs (excl. btw)
          <UiInput
            v-model="price"
            inputmode="decimal"
            aria-label="Nieuwe inkoopprijs"
          />
        </label>
        <label>
          Ingangsdatum (leeg = vandaag)
          <UiInput
            v-model="effectiveOn"
            type="date"
            aria-label="Ingangsdatum"
          />
        </label>
        <UiButton
          type="submit"
          variant="primary"
          :busy="submit.busy.value"
        >
          Prijs toevoegen
        </UiButton>
      </div>
      <UiAlert
        v-if="loadError"
        tone="error"
      >
        {{ loadError }}
      </UiAlert>
      <UiTable
        v-if="pending.length > 0"
        :columns="columns"
        :rows="pending"
        :row-key="(row) => row.id"
        caption="Prijzen die later ingaan"
        empty=""
      >
        <template #cell-effective_on="{ row }">
          {{ formatDay(row.effective_on) }}
        </template>
        <template #cell-cost="{ row }">
          {{ costText(row) }}
        </template>
        <template #cell-source="{ row }">
          {{ sourceLabel(row) }}
        </template>
      </UiTable>
      <UiTable
        :columns="columns"
        :rows="history"
        :row-key="(row) => row.id"
        caption="Eerdere inkoopprijzen"
        empty="Nog geen eerdere prijzen vastgelegd (alleen prijzen vanaf nu staan hier)."
      >
        <template #cell-effective_on="{ row }">
          {{ formatDay(row.effective_on) }}
        </template>
        <template #cell-cost="{ row }">
          {{ costText(row) }}
        </template>
        <template #cell-source="{ row }">
          {{ sourceLabel(row) }}
        </template>
      </UiTable>
    </form>
  </UiCard>
</template>

<style scoped>
.price-history {
  display: grid;
  gap: 12px;
}

.price-history__form {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
  align-items: end;
  gap: 8px 16px;
}

.price-history__form label {
  display: grid;
  gap: 4px;
}
</style>
