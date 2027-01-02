<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref, watch, useTemplateRef } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import type { ArticleSummary } from '@/api/articles'
import { backToList } from '@/composables/listReturn'
import { isAbortError, useLeaveSignal } from '@/composables/useLeaveSignal'
import { ApiError } from '@/api/errors'
import {
  cancelOrder,
  closeOrder,
  createOrder,
  createReceivedOrder,
  deleteOrder,
  deliverOrder,
  fetchOrder,
  takeHandedDocument,
  formatDate,
  fetchSupplierPacks,
  ORIGIN_LABELS,
  placeOrder,
  readOrderDocument,
  receiveOrder,
  STATUS_LABELS,
  updateOrder,
  type Order,
  type OrderInput,
  type ReceiveLineInput,
  uploadOrderDocument,
} from '@/api/purchasing'
import { allMessages } from '@/components/articles/submit-errors'
import OrderFreightPanel from '@/components/purchasing/OrderFreightPanel.vue'
import OrderShipmentsBlock from '@/components/purchasing/OrderShipmentsBlock.vue'
import OrderInvoiceCard from '@/components/purchasing/OrderInvoiceCard.vue'
import SupplierOrderPanel from '@/components/purchasing/SupplierOrderPanel.vue'
import ReadyOrders from '@/components/stock/ReadyOrders.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'

import OrderActions from './OrderActions.vue'
import OrderArticleAdd from './OrderArticleAdd.vue'
import OrderDocumentFields from './OrderDocumentFields.vue'
import { changeSupplier, rowOf, rowOfArticle, rowOfDocument, type LineRow } from './order-lines'
import OrderLinesTable from './OrderLinesTable.vue'
import { useOrderQuantities } from './order-quantities'
import { statusTone, type OrderAction } from './order-status'
import { useSupplierOptions } from './supplier-options'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { inputToPositiveQuantity } from '@/utils/quantity'

// Loaded on demand so the logbook code stays out of the main bundle's preload list.
const OrderTimelineCard = defineAsyncComponent(() => import('@/components/purchasing/OrderTimelineCard.vue'))

/**
 * One purchase order (/inkooporders/:id, or 'nieuw'). A concept is edited, ordered or thrown away; an ordered order is
 * received line by line, cancelled or (partly received) closed. With ?direct=1 a new order is a receipt without an
 * order: saved and booked at once. Amounts come from the API; the screen only reads typed euros into cents.
 */

const route = useRoute()
const router = useRouter()

const order = ref<Order | null>(null)
useRecordLabel(() => order.value?.number)
const loading = ref(false)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
/** Waiting orders that the last receipt made complete. */
const readyOrders = ref<Order['ready_orders']>()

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
/** One key per opened form: saving again after a lost answer returns the first order instead of booking a second one. */
let attemptKey = crypto.randomUUID()
/** The PDF that was read for a new receipt: it is kept with the order once that is saved. */
const pendingFile = ref<File | null>(null)

const saving = useSubmit()
const guard = provideUnsavedGuard()
const block = useDirtyBlock('Inkooporder', () => [
  supplierId.value, expectedOn.value, reference.value, notes.value, freight.value, freightNote.value,
  lines.value.map((row) => [row.articleId, row.quantity, row.price, row.sku, row.pack, row.receiveNow]),
])
const confirming = ref<OrderAction | null>(null)

const { options: supplierOptions, load: loadSuppliers } = useSupplierOptions()

const routeId = computed(() => String(route.params.id ?? ''))
const isNew = computed(() => routeId.value === 'nieuw')
const direct = computed(() => isNew.value && route.query.direct === '1')
const editable = computed(() => isNew.value || order.value?.status === 'concept')
// Only on an order that still goes to the supplier: a receipt says what came in.
const orderQty = useOrderQuantities(() => ({
  supplierId: editable.value && !direct.value ? supplierId.value : '',
  articleIds: lines.value.map((row) => row.articleId),
}))
const receiving = computed(() => order.value?.status === 'besteld' || order.value?.status === 'deels_ontvangen')

/** The supplier delivers straight to the customer (or another address): finished with 'Geleverd bij klant', never received. */
const toCustomer = computed(() => {
  const kind = order.value?.web_order_id == null ? undefined : order.value.delivery?.kind
  return kind !== undefined && kind !== 'magazijn'
})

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
      { key: 'price', label: 'Prijs per eenheid (€)', right: 'gegevens.inkoopprijzen' },
      { key: 'amount', label: 'Bedrag', right: 'gegevens.inkoopprijzen', align: 'right' as const },
      { key: 'actions', label: 'Acties', align: 'right' as const },
    ]
  }
  return [
    article,
    { key: 'sku_text', label: 'Art.nr. leverancier' },
    { key: 'ordered', label: 'Besteld', align: 'right' as const },
    { key: 'received', label: 'Ontvangen', align: 'right' as const },
    { key: 'open', label: 'Nog open', align: 'right' as const },
    { key: 'unit_cost', label: 'Prijs', right: 'gegevens.inkoopprijzen', align: 'right' as const },
    { key: 'amount', label: 'Bedrag', right: 'gegevens.inkoopprijzen', align: 'right' as const },
    ...(hasFreightLines.value
      ? [
          { key: 'freight', label: 'Vracht', align: 'right' as const },
          { key: 'cost_incl', label: 'Kostprijs per eenheid incl. vracht', right: 'gegevens.inkoopprijzen', align: 'right' as const },
        ]
      : []),
    ...(receiving.value && !toCustomer.value ? [{ key: 'receive', label: 'Nu ontvangen' }] : []),
  ]
})

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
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
  block.markClean()
}

/** An answer of another card on this page (freight, delivery, tracking code, mail): what is typed here stays. */
function refresh(next: Order): void {
  if (block.dirty.value && order.value?.status === 'concept' && next.status === 'concept') {
    order.value = next
    return
  }
  const typed = new Map(lines.value.map((row) => [row.key, row]))
  show(next)
  for (const row of lines.value) {
    const before = typed.get(row.key)
    if (before?.line && before.line.received_quantity === row.line?.received_quantity) row.receiveNow = before.receiveNow
  }
}

function resetForm(): void {
  attemptKey = crypto.randomUUID()
  order.value = null
  supplierId.value = ''
  expectedOn.value = ''
  reference.value = ''
  notes.value = ''
  lines.value = []
  confirming.value = null
  block.markClean()
}

const leaveSignal = useLeaveSignal()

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
    show(await fetchOrder(routeId.value, undefined, leaveSignal))
    loadError.value = null
  } catch (error) {
    if (isAbortError(error)) return
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
}

// An order that was just made here is on the screen already; loading it again would wipe its messages.
watch(routeId, (id) => {
  if (order.value?.id !== id) void load()
})

/** True when the article is already a loose (non-pack) line on the order. */
function isTaken(article: ArticleSummary): boolean {
  return lines.value.some((row) => row.articleId === article.id && row.pack === null)
}

function addArticle(article: ArticleSummary): void {
  localError.value = null
  lines.value.push(rowOfArticle(article))
  void loadPacks(lines.value[lines.value.length - 1])
}

/** Offers the purchase packs of the chosen supplier for a line added by hand; without packs nothing changes. */
async function loadPacks(row: LineRow | undefined): Promise<void> {
  const supplier = supplierId.value
  if (row === undefined || supplier === '') return
  const packs = await fetchSupplierPacks(supplier, row.articleId).catch(() => [])
  // Another supplier was chosen meanwhile: his packs are on their way.
  if (supplierId.value === supplier) row.packChoices = packs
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
    result.proposal = await readOrderDocument(file, supplierId.value)
  })
  const proposal = result.proposal
  if (!ok || proposal === null) return
  pendingFile.value = file
  if (proposal.supplier_id !== null && supplierId.value === '') supplierId.value = proposal.supplier_id
  if (proposal.document_number !== '' && reference.value === '') reference.value = proposal.document_number
  if (direct.value && proposal.freight_cents !== null) freight.value = centsToInput(proposal.freight_cents)
  let added = 0
  const skipped: string[] = []
  for (const line of proposal.lines) {
    const { article_id, article_code } = line
    const row = article_id === null || article_code === null ? null : rowOfDocument({ ...line, article_id, article_code })
    if (row === null || lines.value.some((other) => other.articleId === row.articleId && other.pack?.name === row.pack?.name && other.pack?.qty === row.pack?.qty)) {
      skipped.push(line.supplier_sku !== '' ? line.supplier_sku : line.description)
      continue
    }
    lines.value.push(row)
    added++
  }
  const suggestions = proposal.lines.filter((line) => line.match === 'suggestion').length
  documentNotice.value = `${String(added)} regels ingelezen${suggestions > 0 ? `, waarvan ${String(suggestions)} op omschrijving gekoppeld: controleer die` : ''}.`
  if (!direct.value && proposal.freight_cents !== null && proposal.freight_cents > 0) {
    documentNotice.value += ` Op het document staat ${formatCents(proposal.freight_cents)} vracht: vul die na de ontvangst in bij 'Vracht in de kostprijs'.`
  }
  if (skipped.length > 0) documentNotice.value += ` Niet gekoppeld (zoek het artikel zelf): ${skipped.join(', ')}.`
}

/** Another supplier chosen on the form: his prices, numbers and packs take the place of those of the old one. */
function onSupplier(value: string): void {
  supplierId.value = value
  for (const row of lines.value) {
    changeSupplier(row, value === order.value?.supplier.id)
    if (row.line === null && row.document === null) void loadPacks(row)
  }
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
    const quantity = inputToPositiveQuantity(row.quantity)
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
    else result.saved = direct.value ? await createReceivedOrder(body, undefined, attemptKey) : await createOrder(body, undefined, attemptKey)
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
  notice.value = !wasNew ? 'De inkooporder is opgeslagen.' : direct.value ? `Ontvangst ${saved.number} is geboekt.` : `Inkooporder ${saved.number} is aangemaakt.`
  readyOrders.value = saved.ready_orders
  if (wasNew) await openCreated(saved.id)
}

/** After the first save: keeps the document that was read with the order and moves the page from 'nieuw' to the order. */
async function openCreated(id: string): Promise<void> {
  if (pendingFile.value !== null) await keepDocument(id, pendingFile.value)
  pendingFile.value = null
  await router.replace({ name: 'purchase-order', params: { id } })
}

/** Saves a changed concept before it is mailed to the supplier, so the mail holds what is on the screen. */
async function saveBeforeMail(): Promise<boolean> {
  if (!editable.value || !block.dirty.value) return true
  const saved = await save()
  if (saved !== null) show(saved)
  return saved !== null
}

/** Ordering saves the concept first, so what is on the screen is what gets ordered. */
const supplierPanel = useTemplateRef('supplierPanel')

async function onPlace(): Promise<void> {
  const wasNew = order.value === null
  // The order goes to the address on the screen, also when that was not saved yet (Melding: TAK-0661).
  if (supplierPanel.value !== null && !(await supplierPanel.value.savedDelivery())) {
    saving.error.value = 'Het afleveradres kon niet worden opgeslagen. Kijk bij Afleveradres wat er mis is.'
    return
  }
  const saved = await save()
  if (saved === null) return
  const result: { placed: Order | null } = { placed: null }
  const ok = await saving.run(async () => {
    result.placed = await placeOrder(saved.id)
  })
  show(result.placed ?? saved)
  if (ok) notice.value = `Inkooporder ${saved.number} is besteld.`
  if (wasNew) await openCreated(saved.id)
}

/** Deleting, cancelling, closing and 'Geleverd bij klant' wait for a second click. */
async function onConfirmed(action: OrderAction): Promise<void> {
  const current = order.value
  if (current === null) return
  if (confirming.value !== action) {
    confirming.value = action
    return
  }
  confirming.value = null
  if (action === 'delete') {
    const ok = await saving.run(() => deleteOrder(current.id))
    if (!ok) return
    block.markClean()
    await router.push(backToList('purchase-orders'))
    return
  }
  const result: { changed: Order | null } = { changed: null }
  const ok = await saving.run(async () => {
    result.changed = await (action === 'cancel' ? cancelOrder : action === 'close' ? closeOrder : deliverOrder)(current.id)
  })
  if (!ok || result.changed === null) return
  show(result.changed)
  const outcome = action === 'cancel' ? 'geannuleerd' : action === 'close' ? 'afgesloten' : 'afgerond als geleverd bij de klant'
  notice.value = `Inkooporder ${current.number} is ${outcome}.`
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
    const quantity = inputToPositiveQuantity(row.receiveNow)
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
    readyOrders.value = received.ready_orders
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
    <ReadyOrders :orders="readyOrders" />

    <template v-if="isNew || order">
      <UiEditArea right="inkoop.bewerken" note>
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
                :model-value="supplierId"
                :described-by="describedBy"
                :options="supplierChoices"
                :disabled="!editable"
                @update:model-value="onSupplier"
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
          <OrderDocumentFields
            v-model:freight="freight"
            v-model:freight-note="freightNote"
            :direct="direct"
            :order="order"
            :reading-busy="reading.busy.value"
            :reading-error="reading.error.value"
            :storing-busy="storing.busy.value"
            :storing-error="storing.error.value"
            :document-notice="documentNotice"
            @document="onDocument"
            @keep="onKeepDocument"
          />
        </UiCard>
      </UiEditArea>

      <UiEditArea right="inkoop.bewerken">
        <UiCard title="Regels">
          <div class="stack">
            <OrderLinesTable
              v-model:rows="lines"
              :columns="columns"
              :order-qty="orderQty"
              @remove="removeLine"
            />

            <p
              v-if="order"
              class="total"
            >
              Totaal: <strong>{{ formatCents(order.total_cents) }}</strong>
            </p>

            <OrderArticleAdd
              v-if="editable"
              :taken="isTaken"
              @add="addArticle"
              @error="localError = $event"
            />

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
            <OrderActions
              :order="order"
              :direct="direct"
              :editable="editable"
              :receiving="receiving"
              :to-customer="toCustomer"
              :confirming="confirming"
              :save-busy="saving.busy.value"
              :receive-busy="receiveBusy"
              @save="onSave"
              @place="onPlace"
              @confirm="onConfirmed"
              @receive="onReceive()"
            />
          </div>
        </UiCard>
      </UiEditArea>

      <OrderShipmentsBlock
        v-if="order && !isNew"
        :order-id="order.id"
      />

      <OrderTimelineCard
        v-if="order && !isNew && order.status !== 'concept'"
        :order-id="order.id"
      />

      <UiEditArea v-if="order && !isNew && can('gegevens.inkoopprijzen')" right="inkoop.bewerken">
        <OrderFreightPanel
          :order="order"
          @changed="refresh"
        />
      </UiEditArea>

      <SupplierOrderPanel
        v-if="order && !isNew"
        ref="supplierPanel"
        :order="order"
        :before-mail="saveBeforeMail"
        @changed="refresh"
      />
      <UiEditArea v-if="(order && !isNew && (order.status === 'ontvangen' || order.status === 'deels_ontvangen')) && can('gegevens.inkoopprijzen')" right="inkoop.bewerken">
        <OrderInvoiceCard
          :order="order"
          @changed="refresh"
        />
      </UiEditArea>
    </template>
  </div>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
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

.total {
  margin: 0;
  text-align: right;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 8px;
}
</style>
