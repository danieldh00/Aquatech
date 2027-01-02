<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import type { Supplier } from '@/api/suppliers'
import { updateArticleSuppliers, type Article, type Catalogue, type SupplierLinkInput } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { centsToInput, inputToCents } from '@/utils/money'
import { keepTyped, keepTypedRows } from '@/utils/keep-typed'
import { inputToInt } from '@/utils/number-input'

import SupplierQuickAdd from './SupplierQuickAdd.vue'
import { allMessages, inputToLeadRange, leadRangeToInput } from './submit-errors'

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
  productName: string
  note: string
  packs: PackRow[]
}

interface PackRow {
  /** Stable key for the list: rows can be removed while typing. A stored one has the same key after every load. */
  key: string
  name: string
  qty: string
  sku: string
  cost: string
}

const rows = ref<Row[]>([])
const adding = ref('')
const localError = ref<string | null>(null)
const submit = useSubmit()
const block = useDirtyBlock('Leveranciers', () => rows.value)
/** True right after our own save, so the answer may replace the rows; another block's save must not wipe unsaved rows. */
let savedHere = false

const columns = [
  { key: 'name', label: 'Leverancier' },
  { key: 'sku', label: 'Leverancierscode' },
  { key: 'cost', label: 'Inkoopprijs', right: 'gegevens.inkoopprijzen' },
  { key: 'order_qty', label: 'Bestellen per' },
  { key: 'lead_days', label: 'Levertijd (dagen)' },
  { key: 'preferred', label: 'Voorkeur' },
  { key: 'actions', label: '', align: 'right' as const },
]

/** Id of the article the rows belong to; a different article always replaces unsaved edits. */
let lastId: string | null = null

/** The rows as the server sent them last: what differs from these was typed. */
let loadedRows: Row[] = []

/** The supplier rows of an article as they show in the card. */
function rowsOf(article: Article): Row[] {
  return article.suppliers.map((link) => ({
    supplierId: link.supplier_id,
    name: link.supplier_name,
    sku: link.supplier_sku ?? '',
    cost: centsToInput(link.cost_price_cents),
    orderQty: link.order_qty === null ? '' : String(link.order_qty),
    leadDays: leadRangeToInput(link.lead_days_min, link.lead_days),
    preferred: link.preferred,
    productName: link.supplier_product_name,
    note: link.supplier_note,
    packs: link.packs.map((pack, index) => ({ key: link.packs.findIndex((other) => other.name === pack.name && other.qty === pack.qty) === index ? `${pack.name}|${String(pack.qty)}` : crypto.randomUUID(), name: pack.name, qty: String(pack.qty), sku: pack.supplier_sku, cost: centsToInput(pack.cost_price_cents) })),
  }))
}

/** One row with what was typed kept; its purchase packagings are merged one by one. */
function mergeRow(typed: Row, before: Row, fresh: Row): Row {
  return { ...keepTyped(typed, before, fresh), packs: keepTypedRows(typed.packs, before.packs, fresh.packs, (pack) => pack.key) }
}

// Another block can change these rows on the server too (a new purchase price in the price history): with unsaved input
// only the typed fields stay, otherwise the next save would write the old price back (Melding: TAK-0525).
watch(() => props.article, (article) => {
  const keep = article.id === lastId && block.dirty.value && !savedHere
  const typed = rows.value
  const before = loadedRows
  lastId = article.id
  savedHere = false
  loadedRows = rowsOf(article)
  rows.value = rowsOf(article)
  block.markClean()
  if (keep) rows.value = keepTypedRows(typed, before, rowsOf(article), (row) => row.supplierId, mergeRow)
}, { immediate: true })

const NEW_SUPPLIER = '__new__'
const quickAddOpen = ref(false)
/** Bumped to redraw the select, so it shows the placeholder again after "+ Nieuwe leverancier". */
const selectKey = ref(0)
/** Suppliers made from this card; the catalogue prop only knows the ones that existed when the screen loaded. */
const createdHere = ref<{ id: string; name: string; archived: boolean }[]>([])
const knownSuppliers = computed(() => [...props.catalogue.suppliers, ...createdHere.value.filter((made) => !props.catalogue.suppliers.some((known) => known.id === made.id))])

const addOptions = computed(() => [
  { value: '', label: 'Leverancier toevoegen…' },
  ...knownSuppliers.value
    .filter((supplier) => !supplier.archived && !rows.value.some((row) => row.supplierId === supplier.id))
    .map((supplier) => ({ value: supplier.id, label: supplier.name })),
  { value: NEW_SUPPLIER, label: '+ Nieuwe leverancier' },
])

/** Adds the supplier that the dialog just created to the known list and to this article. */
function onCreated(supplier: Supplier): void {
  createdHere.value = [...createdHere.value, { id: supplier.id, name: supplier.name, archived: false }]
  addRow(supplier.id)
}

function addRow(supplierId: string): void {
  adding.value = ''
  if (supplierId === NEW_SUPPLIER) {
    quickAddOpen.value = true
    selectKey.value += 1
    return
  }
  const supplier = knownSuppliers.value.find((candidate) => candidate.id === supplierId)
  if (supplier === undefined || rows.value.some((row) => row.supplierId === supplierId)) return
  rows.value = [...rows.value, { supplierId, name: supplier.name, sku: '', cost: '', orderQty: '', leadDays: '', preferred: false, productName: '', note: '', packs: [] }]
}

function removeRow(row: Row): void {
  rows.value = rows.value.filter((candidate) => candidate !== row)
}

function addPack(row: Row): void {
  row.packs = [...row.packs, { key: crypto.randomUUID(), name: '', qty: '', sku: '', cost: '' }]
}

function removePack(row: Row, pack: PackRow): void {
  row.packs = row.packs.filter((candidate) => candidate !== pack)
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
    const lead = inputToLeadRange(row.leadDays)
    if (cost === undefined || orderQty === undefined) {
      localError.value = `${row.name}: controleer de bedragen en aantallen.`
      return
    }
    if (lead === undefined) {
      localError.value = `${row.name}: vul bij levertijd een aantal dagen in, of een bereik zoals 50-60.`
      return
    }
    const packs: SupplierLinkInput['packs'] = []
    for (const pack of row.packs) {
      const qty = inputToInt(pack.qty)
      const packCost = inputToCents(pack.cost)
      if (pack.name.trim() === '' || qty === undefined || qty === null || qty < 2 || packCost === undefined) {
        localError.value = `${row.name}: geef elke inkoopverpakking een naam, een inhoud van minstens 2 stuks en een geldige prijs.`
        return
      }
      packs.push({ name: pack.name.trim(), qty, supplier_sku: pack.sku.trim(), cost_price_cents: packCost })
    }
    links.push({
      supplier_id: row.supplierId,
      supplier_sku: row.sku.trim() === '' ? null : row.sku.trim(),
      cost_price_cents: cost,
      order_qty: orderQty,
      lead_days_min: lead === null ? null : lead.min,
      lead_days: lead === null ? null : lead.max,
      preferred: row.preferred,
      supplier_product_name: row.productName.trim(),
      supplier_note: row.note.trim(),
      packs,
    })
  }
  const result: { article: Article | null } = { article: null }
  const ok = await submit.run(async () => {
    result.article = await updateArticleSuppliers(props.article.id, links)
  })
  if (ok && result.article !== null) {
    savedHere = true
    emit('saved', result.article)
  }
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
        <template #head-sku>
          <UiHelp text="De code die deze leverancier voor het artikel gebruikt, één per leverancier. Niet de EAN-code en niet de Fabrikantcode.">
            Leverancierscode
          </UiHelp>
        </template>
        <template #cell-sku="{ row }">
          <div class="suppliers__cell">
            <UiInput
              v-model="row.sku"
              :aria-label="`Leverancierscode ${row.name}`"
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
            variant="danger"
            :aria-label="`${row.name} verwijderen`"
            @click="removeRow(row)"
          >
            Verwijderen
          </UiButton>
        </template>
      </UiTable>
      <fieldset
        v-for="row in rows"
        :key="row.supplierId"
        class="suppliers__extra"
      >
        <legend>{{ row.name }}: fabrikant en inkoopverpakkingen</legend>
        <div class="suppliers__extra-grid">
          <label>
            Productnaam bij de fabrikant
            <UiTextarea
              v-model="row.productName"
              :aria-label="`Productnaam bij de fabrikant ${row.name}`"
              :rows="2"
              :maxlength="200"
              grow
            />
          </label>
          <label>
            Notitie voor de fabrikant
            <UiTextarea
              v-model="row.note"
              :aria-label="`Notitie voor de fabrikant ${row.name}`"
              :rows="2"
              :maxlength="1000"
              grow
            />
          </label>
        </div>
        <div
          v-for="(pack, index) in row.packs"
          :key="pack.key"
          class="suppliers__pack"
        >
          <UiInput
            v-model="pack.name"
            :aria-label="`Naam verpakking ${index + 1} ${row.name}`"
            placeholder="Doos"
          />
          <UiInput
            v-model="pack.qty"
            inputmode="numeric"
            :aria-label="`Stuks per verpakking ${index + 1} ${row.name}`"
            placeholder="Stuks"
          />
          <UiInput
            v-model="pack.sku"
            :aria-label="`Artikelnummer verpakking ${index + 1} ${row.name}`"
            placeholder="Artikelnummer"
          />
          <UiInput
            v-model="pack.cost"
            inputmode="decimal"
            :aria-label="`Prijs per verpakking ${index + 1} ${row.name}`"
            placeholder="Prijs"
          />
          <UiButton
            variant="danger"
            :aria-label="`Verpakking ${index + 1} van ${row.name} verwijderen`"
            @click="removePack(row, pack)"
          >
            Verwijderen
          </UiButton>
        </div>
        <UiButton @click="addPack(row)">
          + Inkoopverpakking
        </UiButton>
      </fieldset>
      <div class="suppliers__buttons">
        <div class="suppliers__add">
          <UiSelect
            :key="selectKey"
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
    <SupplierQuickAdd
      v-model:open="quickAddOpen"
      :existing="knownSuppliers"
      @created="onCreated"
      @pick="addRow"
    />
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

.suppliers__extra {
  display: grid;
  gap: 8px;
  min-width: 0;
  margin: 0;
  padding: 8px 12px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
}

.suppliers__extra-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
  gap: 8px 16px;
}

.suppliers__pack {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
  align-items: center;
  gap: 8px;
}

.suppliers__cell {
  min-width: 7rem;
}

.suppliers__add {
  flex: 1 1 16rem;
  max-width: 24rem;
}
</style>
