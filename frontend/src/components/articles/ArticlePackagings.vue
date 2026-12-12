<script setup lang="ts">
import { ref, watch } from 'vue'

import { updatePackagings, type Article, type PackagingInput } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { centsToInput, inputToCents } from '@/utils/money'

import { allMessages, inputToInt } from './submit-errors'

/** Card "Verpakkingen": packagings of an article (box of 12, pallet of 40 boxes), saved as one list. */

const props = defineProps<{ article: Article }>()
const emit = defineEmits<{ saved: [article: Article] }>()

interface Row {
  key: number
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
}

const AUDIENCES = [
  { value: 'iedereen', label: 'Iedereen' },
  { value: 'zakelijk', label: 'Zakelijk' },
  { value: 'groothandel', label: 'Groothandel' },
]

const columns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Naam' },
  { key: 'parent', label: 'Bevat' },
  { key: 'quantity', label: 'Aantal' },
  { key: 'sale', label: 'Verkoopprijs' },
  { key: 'business', label: 'Zakelijk' },
  { key: 'ean', label: 'EAN' },
  { key: 'audience', label: 'Voor wie' },
  { key: 'active', label: 'Actief' },
  { key: 'actions', label: '', align: 'right' as const },
]

const rows = ref<Row[]>([])
const localError = ref<string | null>(null)
const submit = useSubmit()
let nextKey = 1

watch(() => props.article, (article) => {
  rows.value = article.packagings.map((packaging) => ({
    key: nextKey++,
    code: packaging.code,
    name: packaging.name,
    parentCode: packaging.parent_code ?? '',
    quantity: String(packaging.parent_code === null ? packaging.factor : (packaging.parent_qty ?? '')),
    salePrice: centsToInput(packaging.sale_price_cents),
    businessPrice: centsToInput(packaging.business_price_cents),
    ean: packaging.ean ?? '',
    audience: packaging.audience,
    active: packaging.active,
  }))
}, { immediate: true })

/** "Basiseenheid" plus the codes of the other packagings. */
function parentOptions(row: Row): { value: string; label: string }[] {
  return [
    { value: '', label: `Basiseenheid (${props.article.unit})` },
    ...rows.value.filter((other) => other !== row && other.code.trim() !== '').map((other) => ({ value: other.code.trim(), label: other.code.trim() })),
  ]
}

function addRow(): void {
  rows.value = [...rows.value, { key: nextKey++, code: '', name: '', parentCode: '', quantity: '', salePrice: '', businessPrice: '', ean: '', audience: 'iedereen', active: true }]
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
    })
  }
  const result: { article: Article | null } = { article: null }
  const ok = await submit.run(async () => {
    result.article = await updatePackagings(props.article.id, packagings)
  })
  if (ok && result.article !== null) emit('saved', result.article)
}
</script>

<template>
  <UiCard title="Verpakkingen">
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
              aria-label="EAN van de verpakking"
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
        <template #cell-active="{ row }">
          <input
            v-model="row.active"
            type="checkbox"
            aria-label="Verpakking actief"
          >
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            variant="ghost"
            @click="removeRow(row)"
          >
            Verwijderen
          </UiButton>
        </template>
      </UiTable>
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

.packagings__buttons {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 8px;
}
</style>
