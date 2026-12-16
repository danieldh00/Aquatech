<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { fetchArticles, type ArticleSummary } from '@/api/articles'
import { ApiError } from '@/api/errors'
import {
  cancelOrder,
  closeOrder,
  createOrder,
  createReceivedOrder,
  deleteOrder,
  fetchOrder,
  takeHandedDocument,
  formatDate,
  fetchSupplierPacks,
  formatQuantity,
  inputToQuantity,
  ORIGIN_LABELS,
  placeOrder,
  orderDocumentPath,
  readOrderDocument,
  receiveOrder,
  STATUS_LABELS,
  updateOrder,
  type Order,
  type OrderInput,
  type OrderLine,
  type ReceiveLineInput,
  type SupplierPack,
  uploadOrderDocument,
} from '@/api/purchasing'
import { allMessages } from '@/components/articles/submit-errors'
import OrderFreightPanel from '@/components/purchasing/OrderFreightPanel.vue'
import OrderShipmentsBlock from '@/components/purchasing/OrderShipmentsBlock.vue'
import OrderInvoiceCard from '@/components/purchasing/OrderInvoiceCard.vue'
import SupplierOrderPanel from '@/components/purchasing/SupplierOrderPanel.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'

import { backupText, statusTone } from './order-status'
import { useSupplierOptions } from './supplier-options'

// Loaded on demand so the logbook code stays out of the main bundle's preload list.
const OrderTimelineCard = defineAsyncComponent(() => import('@/components/purchasing/OrderTimelineCard.vue'))

/**
 * One purchase order (/inkooporders/:id, or 'nieuw'). A concept is edited, ordered or thrown away; an ordered order is
 * received line by line, cancelled or (partly received) closed. With ?direct=1 a new order is a receipt without an
 * order: saved and booked at once. Amounts come from the API; the screen only reads typed euros into cents.
 */

const SEARCH_DELAY_MS = 300

const route = useRoute()
const router = useRouter()

/** One line of the form; the received columns are only filled for a saved order. */
interface LineRow {
  key: string
  articleId: string
  code: string
  name: string
  unit: string
  sku: string
  quantity: string
  price: string
  line: OrderLine | null
  receiveNow: string
  /** Purchase pack of the line (quantity and price stay per piece); null = loose pieces. */
  pack: { name: string; qty: number } | null
  /** Packs of the supplier to choose from, only for a line added by hand; packChoice '' = loose pieces. */
  packChoices: SupplierPack[]
  packChoice: string
}

const order = ref<Order | null>(null)
useRecordLabel(() => order.value?.number)
const loading = ref(false)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const supplierId = ref('')
const expectedOn = ref('')
const reference = ref('')
const notes = ref('')
const lines = ref<LineRow[]>([])
const localError = ref<string | null>(null)
const freight = ref('')
const freightNote = ref('')
const documentNotice = ref<string | null>(null)
const reading = useSubmit()
const storing = useSubmit()
/** The PDF that was read for a new receipt: it is kept with the order once that is saved. */
const pendingFile = ref<File | null>(null)

const saving = useSubmit()
const confirming = ref<'delete' | 'cancel' | 'close' | null>(null)

const { options: supplierOptions, load: loadSuppliers } = useSupplierOptions()

const routeId = computed(() => String(route.params.id ?? ''))
const isNew = computed(() => routeId.value === 'nieuw')
const direct = computed(() => isNew.value && route.query.direct === '1')
const editable = computed(() => isNew.value || order.value?.status === 'concept')
const receiving = computed(() => order.value?.status === 'besteld' || order.value?.status === 'deels_ontvangen')

const title = computed(() => {
  if (direct.value) return 'Ontvangst zonder order'
  if (isNew.value) return 'Nieuwe inkooporder'
  return order.value === null ? 'Inkooporder' : `Inkooporder ${order.value.number}`
})

/** The current supplier stays choosable even when it is archived meanwhile. */
const supplierChoices = computed(() => {
  const current = order.value?.supplier
  const list = [{ value: '', label: 'Kies een leverancier…' }, ...supplierOptions.value]
  if (current !== undefined && !list.some((option) => option.value === current.id)) list.push({ value: current.id, label: current.name })
  return list
})

/** True when the order has received lines with a known freight share (TAK-0093). */
const hasFreightLines = computed(() => (order.value?.lines ?? []).some((line) => line.freight_cents != null))

const columns = computed(() => {
  const article = { key: 'article', label: 'Artikel' }
  if (editable.value) {
    return [
      article,
      { key: 'sku', label: 'Art.nr. leverancier' },
      { key: 'quantity', label: 'Aantal' },
      { key: 'price', label: 'Prijs per eenheid (€)' },
      { key: 'amount', label: 'Bedrag', align: 'right' as const },
      { key: 'actions', label: 'Acties', align: 'right' as const },
    ]
  }
  return [
    article,
    { key: 'sku_text', label: 'Art.nr. leverancier' },
    { key: 'ordered', label: 'Besteld', align: 'right' as const },
    { key: 'received', label: 'Ontvangen', align: 'right' as const },
    { key: 'open', label: 'Nog open', align: 'right' as const },
    { key: 'unit_cost', label: 'Prijs', align: 'right' as const },
    { key: 'amount', label: 'Bedrag', align: 'right' as const },
    ...(hasFreightLines.value
      ? [
          { key: 'freight', label: 'Vracht', align: 'right' as const },
          { key: 'cost_incl', label: 'Kostprijs per eenheid incl. vracht', align: 'right' as const },
        ]
      : []),
    ...(receiving.value ? [{ key: 'receive', label: 'Nu ontvangen' }] : []),
  ]
})

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

/** Describes the purchase pack of a line: "2 × zak van 10 stuks" (count only when whole packs). */
function packText(row: LineRow): string {
  if (row.pack === null) return ''
  const count = row.line?.pack?.count ?? null
  const inner = `${row.pack.name} van ${String(row.pack.qty)} ${row.unit}`
  return count === null ? `Verpakking: ${inner}` : `${formatQuantity(count)} × ${inner}`
}

function rowOf(line: OrderLine): LineRow {
  const open = Number(line.open_quantity) > 0
  return {
    key: line.id,
    articleId: line.article_id,
    code: line.code,
    name: line.name,
    unit: line.unit,
    sku: line.supplier_sku ?? '',
    quantity: formatQuantity(line.quantity),
    price: centsToInput(line.unit_cost_cents),
    line,
    receiveNow: open ? formatQuantity(line.open_quantity) : '',
    pack: line.pack ? { name: line.pack.name, qty: line.pack.qty } : null,
    packChoices: [],
    packChoice: '',
  }
}

/** Shows an order from the API and fills the form with it. */
function show(next: Order): void {
  order.value = next
  supplierId.value = next.supplier.id
  expectedOn.value = next.expected_on ?? ''
  reference.value = next.supplier_reference ?? ''
  notes.value = next.notes ?? ''
  lines.value = next.lines.map(rowOf)
  confirming.value = null
  overReceived.value = null
}

function resetForm(): void {
  order.value = null
  supplierId.value = ''
  expectedOn.value = ''
  reference.value = ''
  notes.value = ''
  lines.value = []
  confirming.value = null
}

async function load(): Promise<void> {
  localError.value = null
  saving.error.value = null
  saving.fieldErrors.value = {}
  if (isNew.value) {
    resetForm()
    return
  }
  loading.value = true
  try {
    show(await fetchOrder(routeId.value))
    loadError.value = null
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
}

watch(routeId, () => {
  void load()
})

// Adding articles: a search over the articles, only orderable ones (no group, not archived).
const articleSearch = ref('')
const articleResults = ref<ArticleSummary[]>([])
const articleSearching = ref(false)
let searchTimer: ReturnType<typeof setTimeout> | undefined
let searchNumber = 0

async function searchArticles(): Promise<void> {
  const text = articleSearch.value.trim()
  const current = ++searchNumber
  if (text === '') {
    articleResults.value = []
    return
  }
  articleSearching.value = true
  try {
    const page = await fetchArticles({ search: text, show: 'actief', perPage: 20 })
    if (current !== searchNumber) return
    articleResults.value = page.data.filter((article) => !article.is_group && !article.archived)
  } catch (error) {
    if (current === searchNumber) localError.value = errorText(error)
  } finally {
    if (current === searchNumber) articleSearching.value = false
  }
}

watch(articleSearch, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    void searchArticles()
  }, SEARCH_DELAY_MS)
})

function addArticle(article: ArticleSummary): void {
  localError.value = null
  if (lines.value.some((row) => row.articleId === article.id && row.pack === null)) {
    localError.value = `${article.code} staat al op de order.`
    return
  }
  lines.value.push({
    key: `new-${article.id}`,
    articleId: article.id,
    code: article.code,
    name: article.name,
    unit: article.unit,
    sku: '',
    quantity: '1',
    price: centsToInput(article.cost_price_cents),
    line: null,
    receiveNow: '',
    pack: null,
    packChoices: [],
    packChoice: '',
  })
  articleSearch.value = ''
  articleResults.value = []
  void loadPacks(lines.value[lines.value.length - 1])
}

/** Offers the purchase packs of the chosen supplier for a line added by hand; without packs nothing changes. */
async function loadPacks(row: LineRow | undefined): Promise<void> {
  if (row === undefined || supplierId.value === '') return
  try {
    row.packChoices = await fetchSupplierPacks(supplierId.value, row.articleId)
  } catch {
    row.packChoices = []
  }
}

/** The options of the pack choice: loose pieces and every pack of the supplier. */
function packOptions(row: LineRow): { value: string; label: string }[] {
  return [
    { value: '', label: `Los (per ${row.unit})` },
    ...row.packChoices.map((pack, index) => ({ value: String(index), label: `${pack.name} van ${String(pack.qty)} ${row.unit}` })),
  ]
}

/**
 * Puts a line in a pack or back to loose pieces. In a pack the supplier number and the price per piece come from the
 * pack (the server fills them in), and the quantity starts at one pack.
 */
function choosePack(row: LineRow, value: string): void {
  row.packChoice = value
  const pack = value === '' ? undefined : row.packChoices[Number(value)]
  if (pack === undefined) {
    row.pack = null
    return
  }
  row.pack = { name: pack.name, qty: pack.qty }
  row.sku = ''
  row.price = ''
  row.quantity = String(pack.qty)
}

/** Fills the receipt form from a supplier PDF; the user checks everything before booking. */
async function onDocument(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file !== undefined) await readDocument(file)
}

/** Reads one supplier document into the form (also the document picked on the order list). */
async function readDocument(file: File): Promise<void> {
  documentNotice.value = null
  const result: { proposal: Awaited<ReturnType<typeof readOrderDocument>> | null } = { proposal: null }
  const ok = await reading.run(async () => {
    result.proposal = await readOrderDocument(file)
  })
  const proposal = result.proposal
  if (!ok || proposal === null) return
  pendingFile.value = file
  if (proposal.supplier_id !== null && supplierId.value === '') supplierId.value = proposal.supplier_id
  if (proposal.document_number !== '' && reference.value === '') reference.value = proposal.document_number
  if (proposal.freight_cents !== null) freight.value = centsToInput(proposal.freight_cents)
  let added = 0
  const skipped: string[] = []
  for (const line of proposal.lines) {
    if (line.article_id === null || line.article_code === null || lines.value.some((row) => row.articleId === line.article_id && row.pack === null)) {
      skipped.push(line.supplier_sku !== '' ? line.supplier_sku : line.description)
      continue
    }
    lines.value.push({
      key: `doc-${line.article_id}`,
      articleId: line.article_id,
      code: line.article_code,
      name: line.article_name ?? '',
      unit: line.article_unit ?? '',
      sku: line.supplier_sku,
      quantity: line.quantity ?? '1',
      price: centsToInput(line.unit_cost_cents),
      line: null,
      receiveNow: '',
      pack: null,
      packChoices: [],
      packChoice: '',
    })
    added++
  }
  const suggestions = proposal.lines.filter((line) => line.match === 'suggestion').length
  documentNotice.value = `${String(added)} regels ingelezen${suggestions > 0 ? `, waarvan ${String(suggestions)} op omschrijving gekoppeld: controleer die` : ''}.`
  if (skipped.length > 0) documentNotice.value += ` Niet gekoppeld (zoek het artikel zelf): ${skipped.join(', ')}.`
}

function removeLine(row: LineRow): void {
  lines.value = lines.value.filter((other) => other !== row)
}

/** Builds the request body; a quantity or price that cannot be read stops it with a message. */
function inputOf(): OrderInput | null {
  localError.value = null
  if (supplierId.value === '') {
    localError.value = 'Kies een leverancier.'
    return null
  }
  const body: OrderInput = {
    supplier_id: supplierId.value,
    expected_on: expectedOn.value === '' ? null : expectedOn.value,
    notes: notes.value.trim(),
    supplier_reference: reference.value.trim(),
    lines: [],
  }
  if (direct.value && freight.value.trim() !== '') {
    const freightCents = inputToCents(freight.value)
    if (freightCents === undefined) {
      localError.value = 'De vrachtkosten zijn geen geldig bedrag.'
      return null
    }
    body.freight_cents = freightCents
    body.freight_note = freightNote.value.trim()
  }
  for (const row of lines.value) {
    const quantity = inputToQuantity(row.quantity)
    if (quantity === undefined) {
      localError.value = `${row.code}: vul een aantal groter dan 0 in (hoogstens 4 decimalen).`
      return null
    }
    const cents = inputToCents(row.price)
    if (cents === undefined) {
      localError.value = `${row.code}: de prijs is geen geldig bedrag.`
      return null
    }
    body.lines.push({
      article_id: row.articleId,
      quantity,
      unit_cost_cents: cents,
      supplier_sku: row.sku.trim(),
      ...(row.pack ? { pack_name: row.pack.name, pack_qty: row.pack.qty } : {}),
    })
  }
  return body
}

async function save(): Promise<Order | null> {
  const body = inputOf()
  if (body === null) return null
  const current = order.value
  const result: { saved: Order | null } = { saved: null }
  const ok = await saving.run(async () => {
    if (current !== null) result.saved = await updateOrder(current.id, body)
    else result.saved = direct.value ? await createReceivedOrder(body) : await createOrder(body)
  })
  if (!ok || result.saved === null) return null
  return result.saved
}

/** Keeps a supplier PDF with the saved order and shows it on the order. */
async function keepDocument(orderId: string, file: File): Promise<void> {
  const result: { document: Awaited<ReturnType<typeof uploadOrderDocument>> | null } = { document: null }
  const ok = await storing.run(async () => {
    result.document = await uploadOrderDocument(orderId, file)
  })
  if (ok && result.document !== null && order.value !== null && order.value.id === orderId) order.value = { ...order.value, document: result.document }
}

async function onKeepDocument(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file === undefined || order.value === null) return
  await keepDocument(order.value.id, file)
}

async function onSave(): Promise<void> {
  const wasNew = order.value === null
  const saved = await save()
  if (saved === null) return
  show(saved)
  if (wasNew) {
    if (pendingFile.value !== null) await keepDocument(saved.id, pendingFile.value)
    pendingFile.value = null
    notice.value = direct.value ? `Ontvangst ${saved.number} is geboekt.` : `Inkooporder ${saved.number} is aangemaakt.`
    await router.replace({ name: 'purchase-order', params: { id: saved.id } })
  } else {
    notice.value = 'De inkooporder is opgeslagen.'
  }
}

/** Ordering saves the concept first, so what is on the screen is what gets ordered. */
async function onPlace(): Promise<void> {
  const saved = await save()
  if (saved === null) return
  const result: { placed: Order | null } = { placed: null }
  const ok = await saving.run(async () => {
    result.placed = await placeOrder(saved.id)
  })
  show(result.placed ?? saved)
  if (ok) notice.value = `Inkooporder ${saved.number} is besteld.`
}

/** Deleting, cancelling and closing wait for a second click. */
async function onConfirmed(action: 'delete' | 'cancel' | 'close'): Promise<void> {
  const current = order.value
  if (current === null) return
  if (confirming.value !== action) {
    confirming.value = action
    return
  }
  confirming.value = null
  if (action === 'delete') {
    const ok = await saving.run(() => deleteOrder(current.id))
    if (ok) await router.push({ name: 'purchase-orders' })
    return
  }
  const result: { changed: Order | null } = { changed: null }
  const ok = await saving.run(async () => {
    result.changed = action === 'cancel' ? await cancelOrder(current.id) : await closeOrder(current.id)
  })
  if (!ok || result.changed === null) return
  show(result.changed)
  notice.value = action === 'cancel' ? `Inkooporder ${current.number} is geannuleerd.` : `Inkooporder ${current.number} is afgesloten.`
}

// Receiving: per line what came in now; `seen` is the received quantity as loaded, so nothing is booked twice.
const receiveBusy = ref(false)
const receiveError = ref<string | null>(null)
/** The server's question when more comes in than is open; answering yes sends again with allow_over. */
const overReceived = ref<string | null>(null)

function receiveLines(): ReceiveLineInput[] | null {
  receiveError.value = null
  const entries: ReceiveLineInput[] = []
  for (const row of lines.value) {
    if (row.line === null || row.receiveNow.trim() === '' || /^0+([.,]0+)?$/.test(row.receiveNow.trim())) continue
    const quantity = inputToQuantity(row.receiveNow)
    if (quantity === undefined) {
      receiveError.value = `${row.code}: vul een geldig aantal in (hoogstens 4 decimalen).`
      return null
    }
    entries.push({ line_id: row.line.id, quantity, seen: row.line.received_quantity })
  }
  if (entries.length === 0) {
    receiveError.value = 'Vul bij minstens één regel in wat er is ontvangen.'
    return null
  }
  return entries
}

async function onReceive(allowOver = false): Promise<void> {
  const current = order.value
  if (current === null || receiveBusy.value) return
  const entries = receiveLines()
  if (entries === null) return
  receiveBusy.value = true
  overReceived.value = null
  try {
    const received = await receiveOrder(current.id, entries, allowOver)
    show(received)
    notice.value = received.status === 'ontvangen' ? `Inkooporder ${received.number} is volledig ontvangen.` : 'De ontvangst is geboekt.'
  } catch (error) {
    if (error instanceof ApiError && error.code === 'over_received') {
      overReceived.value = error.userMessage
    } else if (error instanceof ApiError && error.code === 'changed') {
      await load()
      receiveError.value = error.userMessage
    } else {
      receiveError.value = errorText(error)
    }
  } finally {
    receiveBusy.value = false
  }
}

const messages = computed(() => allMessages(saving.error.value, saving.fieldErrors.value))

onMounted(() => {
  loadSuppliers().catch(() => undefined)
  const handed = takeHandedDocument()
  void load().then(() => {
    if (handed !== null && isNew.value) void readDocument(handed)
  })
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})
</script>

<template>
  <UiPageHeader
    :title="title"
    :subtitle="direct ? 'Wat binnenkomt zonder bestelling: opslaan boekt het meteen in.' : undefined"
  />

  <div
    class="stack"
    :aria-busy="loading ? 'true' : 'false'"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De inkooporder kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>

    <template v-if="isNew || order">
      <UiCard title="Gegevens">
        <div
          v-if="order"
          class="facts"
        >
          <UiPill :tone="statusTone(order.status)">
            {{ STATUS_LABELS[order.status] }}
          </UiPill>
          <span>Herkomst: {{ ORIGIN_LABELS[order.origin] }}</span>
          <span>Aangemaakt: {{ formatDate(order.created_at) }}</span>
          <span v-if="order.ordered_at">Besteld: {{ formatDate(order.ordered_at) }}</span>
          <span v-if="order.closed_at">Afgerond: {{ formatDate(order.closed_at) }}</span>
        </div>
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy }"
            label="Leverancier"
            :required="editable"
          >
            <UiSelect
              :id="id"
              v-model="supplierId"
              :described-by="describedBy"
              :options="supplierChoices"
              :disabled="!editable"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Verwacht op"
          >
            <UiInput
              :id="id"
              v-model="expectedOn"
              type="date"
              :described-by="describedBy"
              :disabled="!editable"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Referentie leverancier"
            hint="Bijvoorbeeld het ordernummer of de pakbon van de leverancier."
          >
            <UiInput
              :id="id"
              v-model="reference"
              :described-by="describedBy"
              :disabled="!editable"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            class="full"
            label="Notitie"
          >
            <UiTextarea
              :id="id"
              v-model="notes"
              :described-by="describedBy"
              :disabled="!editable"
            />
          </UiField>
        </UiFormGrid>
        <UiFormGrid v-if="direct">
          <UiField
            v-slot="{ id, describedBy }"
            label="Document inlezen (PDF)"
            hint="Orderbevestiging, proforma of factuur van de leverancier. Je controleert alles voor je boekt."
          >
            <input
              :id="id"
              class="file"
              type="file"
              accept="application/pdf"
              :aria-describedby="describedBy"
              :disabled="reading.busy.value"
              @change="onDocument"
            >
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Vrachtkosten (€, excl. btw)"
            hint="Wordt over de artikelen verdeeld; een vrachtfactuur vervangt het later."
          >
            <UiInput
              :id="id"
              v-model="freight"
              inputmode="decimal"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Omschrijving vracht"
          >
            <UiInput
              :id="id"
              v-model="freightNote"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
        </UiFormGrid>
        <UiFormGrid v-if="order !== null && order.status !== 'geannuleerd'">
          <UiField
            v-slot="{ id, describedBy }"
            label="Document van de leverancier"
            :hint="order.document ? 'Een nieuw bestand vervangt het bewaarde document.' : 'Orderbevestiging, proforma of factuur (PDF), bewaard bij deze order.'"
          >
            <p
              v-if="order.document"
              class="doc-link"
            >
              <a
                :href="orderDocumentPath(order.id)"
                target="_blank"
                rel="noopener"
              >{{ order.document.name }}</a>
            </p>
            <input
              :id="id"
              class="file"
              type="file"
              accept="application/pdf"
              :aria-describedby="describedBy"
              :disabled="storing.busy.value"
              @change="onKeepDocument"
            >
          </UiField>
        </UiFormGrid>
        <UiAlert
          v-if="storing.error.value"
          tone="error"
        >
          {{ storing.error.value }}
        </UiAlert>
        <UiAlert
          v-if="reading.error.value"
          tone="error"
        >
          {{ reading.error.value }}
        </UiAlert>
        <UiAlert
          v-if="documentNotice"
          tone="info"
        >
          {{ documentNotice }}
        </UiAlert>
      </UiCard>

      <UiCard title="Regels">
        <div class="stack">
          <UiTable
            :columns="columns"
            :rows="lines"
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
                @click="removeLine(row)"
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

          <p
            v-if="order"
            class="total"
          >
            Totaal: <strong>{{ formatCents(order.total_cents) }}</strong>
          </p>

          <div
            v-if="editable"
            class="add"
          >
            <UiField
              v-slot="{ id, describedBy }"
              label="Artikel toevoegen"
              hint="Zoek op code, naam of EAN; artikelgroepen en gearchiveerde artikelen staan er niet tussen."
            >
              <UiInput
                :id="id"
                v-model="articleSearch"
                type="search"
                :described-by="describedBy"
                autocomplete="off"
              />
            </UiField>
            <p
              v-if="articleSearching"
              class="muted"
              role="status"
            >
              Zoeken…
            </p>
            <ul
              v-else-if="articleResults.length > 0"
              class="results"
            >
              <li
                v-for="article in articleResults"
                :key="article.id"
              >
                <span><span class="code">{{ article.code }}</span> {{ article.name }}</span>
                <UiButton
                  variant="ghost"
                  :aria-label="`${article.code} toevoegen`"
                  @click="addArticle(article)"
                >
                  Toevoegen
                </UiButton>
              </li>
            </ul>
            <p
              v-else-if="articleSearch.trim() !== ''"
              class="muted"
            >
              Geen bestelbare artikelen gevonden.
            </p>
          </div>

          <template v-if="receiving">
            <UiAlert
              v-if="overReceived"
              tone="warning"
            >
              {{ overReceived }}
              <div class="buttons">
                <UiButton
                  variant="primary"
                  :busy="receiveBusy"
                  @click="onReceive(true)"
                >
                  Ja, toch ontvangen
                </UiButton>
                <UiButton @click="overReceived = null">
                  Nee, aanpassen
                </UiButton>
              </div>
            </UiAlert>
            <UiAlert
              v-if="receiveError"
              tone="error"
            >
              {{ receiveError }}
            </UiAlert>
          </template>

          <UiAlert
            v-if="localError"
            tone="error"
          >
            {{ localError }}
          </UiAlert>
          <UiAlert
            v-for="message in messages"
            :key="message"
            tone="error"
          >
            {{ message }}
          </UiAlert>
          <UiAlert
            v-if="confirming"
            tone="warning"
          >
            <template v-if="confirming === 'delete'">
              Het concept wordt weggegooid. Klik nogmaals om te bevestigen.
            </template>
            <template v-else-if="confirming === 'cancel'">
              De bestelling wordt geannuleerd. Klik nogmaals om te bevestigen.
            </template>
            <template v-else>
              De order wordt afgesloten; wat nog open staat komt niet meer. Klik nogmaals om te bevestigen.
            </template>
          </UiAlert>

          <div class="buttons">
            <template v-if="editable">
              <UiButton
                variant="primary"
                :busy="saving.busy.value"
                @click="onSave"
              >
                {{ direct ? 'Ontvangst boeken' : 'Opslaan' }}
              </UiButton>
              <UiButton
                v-if="!direct"
                :busy="saving.busy.value"
                @click="onPlace"
              >
                Bestellen
              </UiButton>
              <UiButton
                v-if="order"
                :variant="confirming === 'delete' ? 'danger' : 'secondary'"
                :busy="saving.busy.value"
                @click="onConfirmed('delete')"
              >
                {{ confirming === 'delete' ? 'Ja, weggooien' : 'Weggooien' }}
              </UiButton>
            </template>
            <template v-if="receiving">
              <UiButton
                variant="primary"
                :busy="receiveBusy"
                @click="onReceive()"
              >
                Ontvangst boeken
              </UiButton>
              <UiButton
                v-if="order?.status === 'besteld'"
                :variant="confirming === 'cancel' ? 'danger' : 'secondary'"
                :busy="saving.busy.value"
                @click="onConfirmed('cancel')"
              >
                {{ confirming === 'cancel' ? 'Ja, annuleren' : 'Annuleren' }}
              </UiButton>
              <UiButton
                v-if="order?.status === 'deels_ontvangen'"
                :variant="confirming === 'close' ? 'danger' : 'secondary'"
                :busy="saving.busy.value"
                @click="onConfirmed('close')"
              >
                {{ confirming === 'close' ? 'Ja, afsluiten' : 'Afsluiten' }}
              </UiButton>
            </template>
          </div>
        </div>
      </UiCard>

      <OrderShipmentsBlock
        v-if="order && !isNew"
        :order-id="order.id"
      />

      <OrderTimelineCard
        v-if="order && !isNew && order.status !== 'concept'"
        :order-id="order.id"
      />

      <OrderFreightPanel
        v-if="order && !isNew"
        :order="order"
        @changed="show"
      />

      <SupplierOrderPanel
        v-if="order && !isNew"
        :order="order"
        @changed="show"
      />
      <OrderInvoiceCard
        v-if="order && !isNew && (order.status === 'ontvangen' || order.status === 'deels_ontvangen')"
        :order="order"
        @changed="show"
      />
    </template>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.facts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  margin-bottom: 16px;
}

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

.cell-input {
  min-width: 140px;
}

.cell-input--small {
  min-width: 90px;
}

.total {
  margin: 0;
  text-align: right;
}

.add {
  display: grid;
  gap: 8px;
}

.results {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.results li {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  padding: 4px 0;
  border-bottom: 1px solid var(--color-border);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 8px;
}

.doc-link {
  margin: 0 0 8px;
}

.file {
  box-sizing: border-box;
  max-width: 100%;
  min-height: var(--target-min);
  padding: 8px 0;
}
</style>
