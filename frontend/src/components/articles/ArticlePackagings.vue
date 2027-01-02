<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { updatePackagings, type Article, type PackagingInput } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'
import { inputToInt } from '@/utils/number-input'

import LocationOptions from './LocationOptions.vue'
import { allMessages } from './submit-errors'

/** Card "Verpakkingen": packagings of an article (box of 12, pallet of 40 boxes), saved as one list. */

const props = defineProps<{ article: Article }>()
const emit = defineEmits<{ saved: [article: Article] }>()

interface Row {
  key: number
  /** Null until the packaging is stored. */
  id: string | null
  code: string
  name: string
  parentCode: string
  /** Parent quantity when the packaging sits in another one, otherwise the factor in base units. */
  quantity: string
  salePrice: string
  businessPrice: string
  ean: string
  audience: string
  active: boolean
  location: string
  /** Shown only: base stock divided by the factor, and the base cost times the factor. */
  stock: number | null
  cost: number | null
}

const AUDIENCES = [
  { value: 'iedereen', label: 'Iedereen' },
  { value: 'zakelijk', label: 'Zakelijk' },
  { value: 'groothandel', label: 'Groothandel' },
]

const columns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Naam' },
  { key: 'parent', label: 'Bevat', sortKey: 'parentCode' },
  { key: 'quantity', label: 'Aantal' },
  { key: 'sale', label: 'Verkoopprijs', right: 'gegevens.artikelprijzen' },
  { key: 'business', label: 'Zakelijk', right: 'gegevens.artikelprijzen', sortKey: 'businessPrice' },
  { key: 'ean', label: 'EAN-code' },
  { key: 'audience', label: 'Voor wie' },
  { key: 'location', label: 'Locatie' },
  { key: 'stock', label: 'Voorraad' },
  { key: 'cost', label: 'Kostprijs', right: 'gegevens.inkoopprijzen' },
  { key: 'active', label: 'Actief' },
  { key: 'actions', label: '', align: 'right' as const },
]

const rows = ref<Row[]>([])
const localError = ref<string | null>(null)
const submit = useSubmit()
const block = useDirtyBlock('Verpakkingen', () => rows.value)
/** True right after our own save; another block's save must not wipe unsaved rows. */
let savedHere = false
let nextKey = 1

/** Id of the article the rows belong to; a different article always replaces unsaved edits. */
let lastId: string | null = null

watch(() => props.article, (article) => {
  if (article.id === lastId && block.dirty.value && !savedHere) return
  lastId = article.id
  savedHere = false
  rows.value = article.packagings.map((packaging) => ({
    key: nextKey++,
    id: packaging.id,
    code: packaging.code,
    name: packaging.name,
    parentCode: packaging.parent_code ?? '',
    quantity: String(packaging.parent_code === null ? packaging.factor : (packaging.parent_qty ?? '')),
    salePrice: centsToInput(packaging.sale_price_cents),
    businessPrice: centsToInput(packaging.business_price_cents),
    ean: packaging.ean ?? '',
    audience: packaging.audience,
    active: packaging.active,
    location: packaging.location,
    stock: packaging.stock,
    cost: packaging.cost_price_cents,
  }))
  block.markClean()
}, { immediate: true })

/** "Basiseenheid" plus the codes of the other packagings. */
function parentOptions(row: Row): { value: string; label: string }[] {
  return [
    { value: '', label: `Basiseenheid (${props.article.unit})` },
    ...rows.value.filter((other) => other !== row && other.code.trim() !== '').map((other) => ({ value: other.code.trim(), label: other.code.trim() })),
  ]
}

/** "12 × Doos + 4 × Zak + 3 los", empty when there is no stock figure. */
const splitText = computed(() => {
  const loose = props.article.stock_loose
  if (loose === null) return ''
  const parts = props.article.stock_split.map((part) => `${String(part.qty)} × ${part.name}`)
  if (loose > 0 || parts.length === 0) parts.push(`${String(loose)} los`)
  return parts.join(' + ')
})

function addRow(): void {
  rows.value = [...rows.value, { key: nextKey++, id: null, code: '', name: '', parentCode: '', quantity: '', salePrice: '', businessPrice: '', ean: '', audience: 'iedereen', active: true, location: '', stock: null, cost: null }]
}

function removeRow(row: Row): void {
  rows.value = rows.value.filter((candidate) => candidate !== row)
}

async function save(): Promise<void> {
  localError.value = null
  const packagings: PackagingInput[] = []
  for (const row of rows.value) {
    const sale = inputToCents(row.salePrice)
    const business = inputToCents(row.businessPrice)
    const quantity = inputToInt(row.quantity)
    if (sale === undefined || business === undefined || quantity === undefined) {
      localError.value = `${row.code.trim() === '' ? 'Een verpakking' : row.code}: controleer de bedragen en het aantal.`
      return
    }
    const parent = row.parentCode.trim()
    packagings.push({
      id: row.id,
      code: row.code.trim(),
      name: row.name.trim(),
      parent_code: parent === '' ? null : parent,
      parent_qty: parent === '' ? null : quantity,
      factor: parent === '' ? quantity : null,
      sale_price_cents: sale,
      business_price_cents: business,
      ean: row.ean.trim() === '' ? null : row.ean.trim(),
      audience: row.audience,
      active: row.active,
      location: row.location.trim(),
    })
  }
  const result: { article: Article | null } = { article: null }
  const ok = await submit.run(async () => {
    result.article = await updatePackagings(props.article.id, packagings)
  })
  if (ok && result.article !== null) {
    savedHere = true
    emit('saved', result.article)
  }
}
</script>

<template>
  <UiCard title="Verpakkingen">
    <LocationOptions id="packaging-location-codes" />
    <form
      novalidate
      class="packagings"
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
        :row-key="(row) => String(row.key)"
        caption="Verpakkingen van dit artikel"
        empty="Nog geen verpakkingen."
      >
        <template #cell-code="{ row }">
          <div class="packagings__cell">
            <UiInput
              v-model="row.code"
              maxlength="40"
              aria-label="Code van de verpakking"
            />
          </div>
        </template>
        <template #cell-name="{ row }">
          <div class="packagings__cell packagings__cell--wide">
            <UiInput
              v-model="row.name"
              aria-label="Naam van de verpakking"
            />
          </div>
        </template>
        <template #cell-parent="{ row }">
          <div class="packagings__cell packagings__cell--wide">
            <UiSelect
              v-model="row.parentCode"
              aria-label="Bevat"
              :options="parentOptions(row)"
            />
          </div>
        </template>
        <template #cell-quantity="{ row }">
          <div class="packagings__cell">
            <UiInput
              v-model="row.quantity"
              inputmode="numeric"
              aria-label="Aantal"
            />
          </div>
        </template>
        <template #cell-sale="{ row }">
          <div class="packagings__cell">
            <UiInput
              v-model="row.salePrice"
              inputmode="decimal"
              aria-label="Verkoopprijs van de verpakking"
            />
          </div>
        </template>
        <template #cell-business="{ row }">
          <div class="packagings__cell">
            <UiInput
              v-model="row.businessPrice"
              inputmode="decimal"
              aria-label="Zakelijke prijs van de verpakking"
            />
          </div>
        </template>
        <template #cell-ean="{ row }">
          <div class="packagings__cell">
            <UiInput
              v-model="row.ean"
              inputmode="numeric"
              aria-label="EAN-code van de verpakking"
            />
          </div>
        </template>
        <template #cell-audience="{ row }">
          <div class="packagings__cell">
            <UiSelect
              v-model="row.audience"
              aria-label="Voor wie"
              :options="AUDIENCES"
            />
          </div>
        </template>
        <template #cell-location="{ row }">
          <div class="packagings__cell">
            <UiInput
              v-model="row.location"
              list="packaging-location-codes"
              maxlength="60"
              autocomplete="off"
              placeholder="Zoals artikel"
              aria-label="Locatie van de verpakking"
            />
          </div>
        </template>
        <template #cell-stock="{ row }">
          {{ row.stock === null ? '–' : row.stock }}
        </template>
        <template #cell-cost="{ row }">
          {{ row.cost === null ? '–' : formatCents(row.cost) }}
        </template>
        <template #cell-active="{ row }">
          <input
            v-model="row.active"
            type="checkbox"
            aria-label="Verpakking actief"
          >
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            variant="danger"
            @click="removeRow(row)"
          >
            Verwijderen
          </UiButton>
        </template>
      </UiTable>
      <p
        v-if="splitText !== ''"
        class="packagings__split"
      >
        Voorraad in verpakkingen: {{ splitText }}
      </p>
      <div class="packagings__buttons">
        <UiButton @click="addRow">
          Verpakking toevoegen
        </UiButton>
        <UiButton
          type="submit"
          variant="primary"
          :busy="submit.busy.value"
        >
          Verpakkingen opslaan
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.packagings {
  display: grid;
  gap: 12px;
}

.packagings__cell {
  min-width: 6rem;
}

.packagings__cell--wide {
  min-width: 10rem;
}

.packagings__split {
  margin: 0;
  color: var(--color-text-muted);
}

.packagings__buttons {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 8px;
}
</style>
