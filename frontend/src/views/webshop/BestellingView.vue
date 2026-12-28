<script setup lang="ts">
import { defineAsyncComponent, computed, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { momentDate } from '@/api/invoices'
import {
  fetchOrderInvoices,
  makeOrderInvoice,
  openInvoiceCents,
  recheckOrderVat,
  resendConfirmation,
  type OrderInvoice,
  setAllowPartial,
  fetchOrder,
  orderMoment,
  paymentLabel,
  shippingLabel,
  STATUS_LABELS,
  type OrderAddress,
  type OrderDetail,
} from '@/api/webshop'
import { createWorkOrder } from '@/api/workorders'
import { fetchOrderRefunds, refundOrder, refundStatusLabel, type OrderRefunds } from '@/api/webshop-returns'
import { downloadPackingSlip, downloadPrePickSlips, fetchPickOrder, setShipmentTracking, shippingLabel as pickCarrierLabel, type PickOrder } from '@/api/orderpick'
import OrderSalesShipments from '@/components/purchasing/OrderSalesShipments.vue'
import SupplierOrdersBlock from '@/components/purchasing/SupplierOrdersBlock.vue'
/** The document chain loads on its own, so its chunk stays out of the main bundle's preload map. */
const PaymentPlanCard = defineAsyncComponent(() => import('@/components/payment-plan/PaymentPlanCard.vue'))
const DocumentChain = defineAsyncComponent(() => import('@/components/sales/DocumentChain.vue'))
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { can, moduleOn } from '@/session'
import { formatCents, inputToCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import OrderCancelDialog from './OrderCancelDialog.vue'
import OrderDetailsDialog from './OrderDetailsDialog.vue'
import OrderDropRest from './OrderDropRest.vue'
import OrderEditBlock from './OrderEditBlock.vue'
import OrderPrepayment from './OrderPrepayment.vue'
import OrderReturnEntry from './OrderReturnEntry.vue'
import OrderShipLines from './OrderShipLines.vue'
import OrderTerms from './OrderTerms.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import './web-orders.css'
import { shortDay } from '@/utils/day'

/**
 * One webshop order (ADR 0046): customer, addresses, lines, totals and payment attempts. A new, unpaid order can be
 * cancelled here; an order paid online can be refunded (all or part) without a return (ADR 0058).
 */

const route = useRoute()
const router = useRouter()

const detail = ref<OrderDetail | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
/** Refunds of the order and what can still be refunded; null while loading or when they could not be loaded. */
const refunds = ref<OrderRefunds | null>(null)
/** The order as the orderpick API knows it: shipments and what can be shipped now; null without right or shipments. */
const pick = ref<PickOrder | null>(null)
const trackingDraft = ref<Record<string, string>>({})
const trackingSaving = useSubmit()
/** The packing slip of this order as a PDF (the same slip as the bulk print in Te picken); a link, because phones block a new tab after a wait. */
const slipBusy = useSubmit()
const slipLink = ref<{ url: string; filename: string } | null>(null)

const order = computed(() => detail.value?.order ?? null)
useRecordLabel(() => order.value?.number)
const canRefund = computed(
  () => can('verkooporders.terugbetalen') && order.value !== null && order.value.payment_method === 'online' && order.value.pay_status === 'betaald' && (refunds.value?.refundable_cents ?? 0) > 0,
)
const canCancel = computed(() => can('verkooporders.volledig') && order.value !== null && order.value.status === 'nieuw'
  // What was delivered must stay returnable: an order that was shipped in part is not cancelled any more.
  && (pick.value?.shipments.length ?? 0) === 0
  // Paid by the deposit of its quote alone, or paid back completely: nothing left to pay back. The API decides, so the
  // button follows the same rule.
  && (order.value.pay_status !== 'betaald' || detail.value?.prepayment?.covered === true || refunds.value?.paid_back === 'terugbetaald'))
/** Paid back, but the money is still on its way: cancelling comes right after that. */
const cancelWaits = computed(() => can('verkooporders.volledig') && order.value?.status === 'nieuw' && order.value.pay_status === 'betaald'
  && refunds.value?.paid_back === 'onderweg' && (pick.value?.shipments.length ?? 0) === 0)
/** What happened with the order just now, shown above the cards. */
const notice = ref<string | null>(null)
/** What still carries the old address after a change of the order's details. */
const warnings = ref<string[]>([])
/** The invoice a credit note for a refund without a return is made on. */
const creditableInvoice = computed(() => invoices.value.find((invoice) => invoice.status !== 'concept' && (invoice.credited_at ?? null) === null))

// A work order for the installation of this order (ADR 0170): it takes the material over; one per order, a cancelled one
// does not count (Melding: TAK-0404).
const canPlanWork = computed(() => can('werkorders.bewerken') && moduleOn('werkorders') && order.value?.status === 'nieuw' && detail.value?.work_order?.cancelled !== false)
const workOrderMaking = useSubmit()

async function makeWorkOrder(): Promise<void> {
  const current = order.value
  if (current === null) return
  const made = { id: '' }
  const ok = await workOrderMaking.run(async () => { made.id = (await createWorkOrder({ order_id: current.id })).id })
  if (ok) await router.push({ name: 'workorder', params: { id: made.id } })
}

const lineColumns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'qty', label: 'Aantal', align: 'right' as const },
  { key: 'price', label: 'Prijs', right: 'gegevens.projectbedragen', align: 'right' as const },
  { key: 'total', label: 'Bedrag', right: 'gegevens.projectbedragen', align: 'right' as const },
]

/** An order that was cancelled, or that waits for its online payment, has no confirmation to send again. */
const canResend = computed(() => order.value !== null && order.value.email !== '' && order.value.status !== 'geannuleerd'
  && (order.value.source !== 'webshop' || order.value.payment_method !== 'online' || order.value.pay_status === 'betaald'))

const refundColumns = [
  { key: 'created', label: 'Datum' },
  { key: 'status', label: 'Status' },
  { key: 'note', label: 'Toelichting' },
  { key: 'amount', label: 'Bedrag', right: 'gegevens.projectbedragen', sortKey: 'amount_cents', align: 'right' as const },
]

/** The refunds load next to the order; without them the order still shows, only the refund block stays away. */
async function loadRefunds(id: string): Promise<void> {
  try {
    refunds.value = await fetchOrderRefunds(id)
  } catch {
    // What was loaded before stays on the screen; `load` starts empty.
  }
}

// The invoices of the order; made by hand when the order is paid or shipped and has none, or when a delivery has none.
const invoices = ref<OrderInvoice[]>([])
const missingInvoices = ref(0)
const canInvoice = computed(() => can('facturen.bewerken') && order.value !== null && order.value.status !== 'geannuleerd' && order.value.status !== 'werkorder'
  && (missingInvoices.value > 0 || (invoices.value.length === 0 && (order.value.paid_at !== null || order.value.status === 'verzonden'))))
const invoiceMaking = useSubmit()

async function loadInvoice(id: string): Promise<void> {
  invoices.value = []
  missingInvoices.value = 0
  if (!can('facturen.inzien')) return
  try {
    const found = await fetchOrderInvoices(id)
    invoices.value = found.invoices
    missingInvoices.value = found.missing
  } catch {
    invoices.value = []
  }
}

async function makeInvoice(): Promise<void> {
  const current = order.value
  if (current === null) return
  await invoiceMaking.run(async () => {
    const made = await makeOrderInvoice(current.id)
    invoices.value = made.invoices
    missingInvoices.value = made.missing
  })
}

async function load(id: string): Promise<void> {
  loading.value = true
  refunds.value = null
  void loadRefunds(id)
  void loadPick(id)
  void loadInvoice(id)
  try {
    detail.value = await fetchOrder(id)
    loadError.value = null
  } catch (error) {
    detail.value = null
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

watch(
  () => route.params.id,
  (id) => {
    notice.value = null
    warnings.value = []
    if (typeof id === 'string') void load(id)
  },
  { immediate: true },
)

/** An address as lines of text. */
function addressLines(address: OrderAddress): string[] {
  return [
    address.company ?? '',
    address.name,
    `${address.street} ${address.house_number}`,
    `${address.postcode} ${address.city}`,
    address.country === 'NL' ? '' : address.country,
  ].filter((line) => line.trim() !== '')
}

// Cancel: asked once, because the stock is freed and the order cannot be placed again.
const confirmOpen = ref(false)

async function cancelled(current: OrderDetail['order'], message: string): Promise<void> {
  if (detail.value === null) return
  detail.value = { ...detail.value, order: current }
  notice.value = message
  // A cancelled order has nothing left to ship and its open invoices are credited: both cards follow without a reload.
  await Promise.all([loadPick(current.id), loadInvoice(current.id), loadRefunds(current.id)])
}

async function detailsChanged(found: string[]): Promise<void> {
  const current = order.value
  if (current === null) return
  await load(current.id)
  notice.value = 'De gegevens zijn gewijzigd.'
  warnings.value = found
}

// The confirmation once more: after a correction, or when the customer lost it.
const confirmationSending = useSubmit()

async function sendConfirmation(): Promise<void> {
  const current = order.value
  if (current === null) return
  if (!await askConfirm({ title: 'Bevestiging opnieuw versturen', text: `De klant krijgt de bevestiging opnieuw op ${current.email}, met de bestelling zoals die nu is.`, confirm: 'Versturen' })) return
  if (await confirmationSending.run(() => resendConfirmation(current.id))) notice.value = `De bevestiging wordt opnieuw gemaild naar ${current.email}.`
}

async function restDropped(message: string): Promise<void> {
  const current = order.value
  if (current === null) return
  await load(current.id)
  notice.value = message
}

// The VAT number the customer gave, checked at VIES; checking again never changes the VAT of the order.
const vatChecking = useSubmit()

async function recheckVat(): Promise<void> {
  const current = order.value
  if (current === null || detail.value === null) return
  const result: { order: OrderDetail['order'] | null } = { order: null }
  const ok = await vatChecking.run(async () => {
    result.order = await recheckOrderVat(current.id)
  })
  if (ok && result.order !== null) detail.value = { ...detail.value, order: result.order }
}

function vatCheckText(status: string): string {
  return status === 'geldig' ? 'geldig bij VIES' : status === 'ongeldig' ? 'niet geldig bij VIES' : 'btw-nummer nog controleren (VIES was niet bereikbaar)'
}

// Partial delivery: a checkbox on a new order; off means the order ships in one go or not at all.
const partial = useSubmit()

async function togglePartial(allow: boolean, box: HTMLInputElement): Promise<void> {
  const current = order.value
  if (current === null || detail.value === null) return
  const result: { order: OrderDetail['order'] | null } = { order: null }
  const ok = await partial.run(async () => {
    result.order = await setAllowPartial(current.id, allow)
  })
  if (ok && result.order !== null) {
    detail.value = { ...detail.value, order: result.order }
    // The ship form next to it follows the same choice.
    if (pick.value !== null) pick.value = { ...pick.value, allow_partial: result.order.allow_partial }
  } else box.checked = current.allow_partial
}

// Shipments: what has gone out with its tracking code, and shipping everything that can be delivered now.

const shipmentColumns = [
  { key: 'number', label: 'Zending' },
  { key: 'at', label: 'Verzonden' },
  { key: 'shipped_by_name', label: 'Door' },
  { key: 'carrier', label: 'Vervoerder' },
  { key: 'tracking', label: 'Volgcode' },
  { key: 'slip', label: 'Pakbon' },
]

/** The shipments load next to the order; an order that cannot be picked and has none just shows no block. */
async function loadPick(id: string): Promise<void> {
  pick.value = null
  if (!can('magazijn.inzien')) return
  try {
    pick.value = await fetchPickOrder(id)
    trackingDraft.value = Object.fromEntries(pick.value.shipments.map((shipment) => [shipment.id, shipment.tracking_code ?? '']))
  } catch {
    pick.value = null
  }
}

async function makeSlip(): Promise<void> {
  const current = order.value
  if (current === null) return
  let file: { blob: Blob; filename: string } | null = null
  const ok = await slipBusy.run(async () => {
    file = await downloadPrePickSlips([current.id])
  })
  const made = file as { blob: Blob; filename: string } | null
  if (ok && made !== null) slipLink.value = { url: URL.createObjectURL(made.blob), filename: made.filename }
}

/** The packing slip of one shipment (the follow-up slip from the second shipment on), as the picker prints it. */
const shipmentSlipBusy = useSubmit()

async function shipmentSlip(shipmentId: string): Promise<void> {
  const current = order.value
  if (current === null) return
  await shipmentSlipBusy.run(async () => {
    const file = await downloadPackingSlip(current.id, shipmentId)
    saveFile(file.blob, file.filename)
  })
}

async function saveTracking(shipmentId: string): Promise<void> {
  const current = order.value
  if (current === null) return
  const saved: { shipment: PickOrder['shipments'][number] | null } = { shipment: null }
  const ok = await trackingSaving.run(async () => {
    saved.shipment = await setShipmentTracking(current.id, shipmentId, (trackingDraft.value[shipmentId] ?? '').trim())
  })
  const open = pick.value
  if (!ok || saved.shipment === null || open === null) return
  // Only this shipment changes: what is typed in the others stays.
  const updated = saved.shipment
  pick.value = { ...open, shipments: open.shipments.map((shipment) => (shipment.id === updated.id ? updated : shipment)) }
  trackingDraft.value = { ...trackingDraft.value, [updated.id]: updated.tracking_code ?? '' }
}

// Refund without a return: an amount in euros (sent as cents) and an optional note; the API guards the maximum.
const refundOpen = ref(false)
const refundAmount = ref('')
const refundNote = ref('')
const refundError = ref<string | null>(null)
const refunding = useSubmit()
/** One key per opened window: pressing again after a lost answer never pays back twice (Melding: TAK-0529). */
let refundKey = ''
/** The refunds that were there when the window opened. */
let refundsBefore = new Set<string>()
/** Refunds that did arrive although their answer got lost. */
const refundsArrived = computed(() => (refundOpen.value ? (refunds.value?.refunds ?? []).filter((refund) => !refundsBefore.has(refund.id)) : []))

function openRefund(): void {
  refundAmount.value = ''
  refundNote.value = ''
  refundError.value = null
  refundKey = crypto.randomUUID()
  refundsBefore = new Set((refunds.value?.refunds ?? []).map((refund) => refund.id))
  refunding.error.value = null
  refundOpen.value = true
}

async function confirmRefund(): Promise<void> {
  const current = order.value
  if (current === null || refunds.value === null) return
  refundError.value = null
  const cents = inputToCents(refundAmount.value)
  if (cents === undefined || cents === null || cents === 0) {
    refundError.value = 'Vul een bedrag in, bijvoorbeeld 12,50.'
    return
  }
  if (cents > refunds.value.refundable_cents) {
    refundError.value = `Er kan hoogstens ${formatCents(refunds.value.refundable_cents)} worden terugbetaald.`
    return
  }
  const ok = await refunding.run(() => refundOrder(current.id, { amount_cents: cents, note: refundNote.value.trim() }, refundKey))
  if (ok) refundOpen.value = false
  await loadRefunds(current.id)
}
</script>

<template>
  <UiPageHeader
    :title="order ? `Bestelling ${order.number}` : 'Bestelling'"
    :subtitle="order ? orderMoment(order.created_at) : undefined"
  >
    <template #actions>
      <template v-if="order && can('verkooporders.bewerken')">
        <UiButton
          v-if="canResend"
          :busy="confirmationSending.busy.value"
          @click="sendConfirmation"
        >
          Bevestiging opnieuw versturen
        </UiButton>
        <UiButton @click="router.push({ name: 'order-new', query: { van: order.id } })">
          Opnieuw bestellen
        </UiButton>
      </template>
      <UiPill
        v-if="detail?.picking && detail.picking.status !== 'none'"
        :tone="detail.picking.status === 'picked' ? 'success' : 'warning'">
        {{ detail.picking.status === 'picked' ? 'Gepickt' : `In picking${detail.picking.started_by ? ` (${detail.picking.started_by})` : ''}` }}
      </UiPill>
    </template>
  </UiPageHeader>

  <DocumentChain
    v-if="order"
    :id="order.id"
    kind="order"
  />

  <PaymentPlanCard
    v-if="detail?.quote && can('offertes.inzien')"
    :quote-id="detail.quote.id"
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De bestelling kon niet worden geladen: {{ loadError }}
  </UiAlert>
  <p
    v-else-if="loading && !order"
    aria-busy="true"
  >
    Bestelling laden…
  </p>

  <div
    v-if="order"
    class="wo-stack"
  >
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="warnings.length > 0"
      tone="warning"
    >
      <p
        v-for="warning in warnings"
        :key="warning"
      >
        {{ warning }}
      </p>
    </UiAlert>
    <UiAlert
      v-if="confirmationSending.error.value"
      tone="error"
    >
      {{ confirmationSending.error.value }}
    </UiAlert>
    <div class="wo-cards">
      <UiCard title="Klant">
        <p class="wo-strong">
          {{ order.name }}
        </p>
        <p>{{ order.email }}</p>
        <p v-if="order.phone">
          {{ order.phone }}
        </p>
        <p class="wo-muted">
          {{ order.guest ? 'Gast (zonder account)' : order.customer_group === 'zakelijk' ? 'Zakelijke klant' : 'Particuliere klant' }}
          <template v-if="order.wholesale">
            · groothandel
          </template>
        </p>
        <p
          v-if="detail?.ordered_as_business"
          class="wo-muted"
        >
          Besteld als zakelijk, zonder bedenktijd
        </p>
        <OrderTerms
          v-if="detail?.terms"
          :key="order.id"
          :order-id="order.id"
          :terms="detail.terms"
        />
        <p v-if="order.customer_id">
          <RouterLink :to="{ name: 'customer', params: { id: order.customer_id } }">
            Klantkaart
          </RouterLink>
        </p>
        <p
          v-if="order.vat_number && order.vat_check && !order.vat_shifted"
          class="wo-vat"
        >
          <span class="wo-strong">Btw-nummer van de klant</span> {{ order.vat_number }} · {{ vatCheckText(order.vat_check.status) }}
          <template v-if="order.vat_check.checked_at">
            op {{ momentDate(order.vat_check.checked_at) }}
          </template>
          <template v-if="order.vat_check.name">
            · {{ order.vat_check.name }}
          </template>. De bestelling is met 21% btw berekend.
          <UiButton
            v-if="can('verkooporders.bewerken') && can('verkooporders.bewerken')"
            :busy="vatChecking.busy.value"
            @click="recheckVat"
          >
            Opnieuw controleren
          </UiButton>
        </p>
        <UiAlert
          v-if="vatChecking.error.value"
          tone="error"
        >
          {{ vatChecking.error.value }}
        </UiAlert>
      </UiCard>
      <UiCard title="Afleveradres">
        <p
          v-for="line in addressLines(order.address)"
          :key="line"
        >
          {{ line }}
        </p>
        <p class="wo-muted">
          {{ shippingLabel(order.shipping_method) }}
        </p>
        <OrderDetailsDialog
          v-if="order.status === 'nieuw' && can('verkooporders.bewerken')"
          :order="order"
          @changed="detailsChanged"
        />
      </UiCard>
      <UiCard title="Factuuradres">
        <template v-if="order.billing_address">
          <p
            v-for="line in addressLines(order.billing_address)"
            :key="line"
          >
            {{ line }}
          </p>
        </template>
        <p
          v-else
          class="wo-muted"
        >
          Zelfde als afleveradres
        </p>
      </UiCard>
      <UiCard title="Status">
        <p class="wo-strong">
          {{ STATUS_LABELS[order.status] }}
        </p>
        <p>{{ paymentLabel(order) }}</p>
        <OrderPrepayment
          v-if="detail?.prepayment && order.source !== 'webshop'"
          :key="order.id"
          :order-id="order.id"
          :prepayment="detail.prepayment"
          :open="order.pay_status !== 'betaald' && order.status !== 'geannuleerd'"
          @registered="load(order.id)"
        />
        <p v-if="detail?.work_order">
          Werkorder
          <RouterLink
            v-if="can('werkorders.inzien')"
            :to="{ name: 'workorder', params: { id: detail.work_order.id } }"
          >
            {{ detail.work_order.number }}
          </RouterLink>
          <template v-else>
            {{ detail.work_order.number }}
          </template>
          <template v-if="detail.work_order.cancelled">
            (geannuleerd)
          </template>
        </p>
        <template v-if="canPlanWork">
          <UiButton
            :busy="workOrderMaking.busy.value"
            @click="makeWorkOrder"
          >
            Werkorder maken
          </UiButton>
          <UiAlert
            v-if="workOrderMaking.error.value"
            tone="error"
          >
            {{ workOrderMaking.error.value }}
          </UiAlert>
        </template>
        <p
          v-if="order.status === 'werkorder'"
          class="wo-muted"
        >
          De werkorder levert en factureert het materiaal; hier hoeft niets meer verzonden te worden.
        </p>
        <p
          v-if="order.paid_at"
          class="wo-muted"
        >
          Betaald op {{ orderMoment(order.paid_at) }}
        </p>
        <p
          v-if="order.status === 'nieuw' && !order.paid_at && (order.stock_hold_until || order.reserved_until)"
          class="wo-muted"
        >
          <template v-if="order.reservation_released_at">
            Voorraad is vrijgegeven op {{ orderMoment(order.reservation_released_at) }}; bij betalen wordt hij opnieuw gereserveerd.
          </template>
          <template v-else>
            Voorraad gereserveerd tot {{ orderMoment((order.stock_hold_until ?? order.reserved_until) as string) }}.
          </template>
        </p>
        <ul
          v-if="invoices.length > 0"
          class="wo-muted"
        >
          <li
            v-for="invoice in invoices"
            :key="invoice.id"
          >
            Factuur
            <RouterLink :to="{ name: 'invoice', params: { id: invoice.id } }">
              {{ invoice.number ?? 'concept' }}
            </RouterLink>
            · {{ invoice.credited_at ? 'Gecrediteerd' : invoice.status_label }} · {{ formatCents(invoice.total_cents) }}
          </li>
          <li v-if="openInvoiceCents(invoices) > 0">
            Openstaand: {{ formatCents(openInvoiceCents(invoices)) }}
          </li>
        </ul>
        <template v-if="canInvoice">
          <p
            v-if="missingInvoices > 0"
            class="wo-muted"
          >
            {{ missingInvoices === 1 ? 'Eén levering heeft' : `${String(missingInvoices)} leveringen hebben` }} nog geen factuur.
          </p>
          <UiButton
            :busy="invoiceMaking.busy.value"
            @click="makeInvoice"
          >
            Factuur maken
          </UiButton>
          <UiAlert
            v-if="invoiceMaking.error.value"
            tone="error"
          >
            {{ invoiceMaking.error.value }}
          </UiAlert>
        </template>
        <p
          v-if="order.cancelled_at"
          class="wo-muted"
        >
          Geannuleerd op {{ orderMoment(order.cancelled_at) }}
        </p>
        <label
          v-if="order.status === 'nieuw'"
          class="wo-partial"
        >
          <input
            type="checkbox"
            :checked="order.allow_partial"
            :disabled="partial.busy.value || !can('verkooporders.bewerken')"
            @change="togglePartial(($event.target as HTMLInputElement).checked, $event.target as HTMLInputElement)"
          >
          Deellevering toestaan
        </label>
        <p
          v-if="partial.error.value"
          class="wo-muted"
        >
          {{ partial.error.value }}
        </p>
        <UiButton
          v-if="canCancel"
          variant="danger"
          @click="confirmOpen = true"
        >
          Annuleren
        </UiButton>
        <p
          v-else-if="cancelWaits"
          class="wo-muted"
        >
          De terugbetaling is nog onderweg. Annuleren kan zodra de status Terugbetaald is.
        </p>
        <OrderDropRest
          v-if="pick"
          :order="order"
          :pick="pick"
          @dropped="restDropped"
        />
      </UiCard>
    </div>

    <UiCard
      v-if="pick !== null && (pick.shipments.length > 0 || pick.lines.some((line) => line.remaining > 0))"
      title="Zendingen"
    >
      <UiTable
        v-if="pick.shipments.length > 0"
        caption="Zendingen"
        :columns="shipmentColumns"
        :rows="pick.shipments"
        :row-key="(shipment) => shipment.id"
      >
        <template #cell-at="{ row }">
          {{ row.shipped_at === null ? '' : orderMoment(row.shipped_at) }}
        </template>
        <template #cell-slip="{ row }">
          <UiButton
            :busy="shipmentSlipBusy.busy.value"
            :aria-label="`Pakbon van zending ${row.number}`"
            @click="shipmentSlip(row.id)"
          >
            Pakbon
          </UiButton>
        </template>
        <template #cell-carrier="{ row }">
          {{ pickCarrierLabel(row.carrier) }}
        </template>
        <template #cell-tracking="{ row }">
          <span v-if="row.has_label">{{ row.tracking_code }}</span>
          <span
            v-else
            class="wo-tracking"
          >
            <UiInput
              v-model="trackingDraft[row.id]"
              :aria-label="`Volgcode van zending ${row.number}`"
            />
            <UiButton
              v-if="can('magazijn.bewerken')"
              :busy="trackingSaving.busy.value"
              @click="saveTracking(row.id)"
            >
              Opslaan
            </UiButton>
          </span>
        </template>
      </UiTable>
      <p
        v-if="shipmentSlipBusy.error.value"
        class="wo-muted"
      >
        {{ shipmentSlipBusy.error.value }}
      </p>
      <p
        v-if="trackingSaving.error.value"
        class="wo-muted"
      >
        {{ trackingSaving.error.value }}
      </p>
      <div v-if="pick.pickable">
        <UiButton
          v-if="can('magazijn.bewerken')"
          :busy="slipBusy.busy.value"
          @click="makeSlip"
        >
          Pakbon maken
        </UiButton>
        <a
          v-if="slipLink"
          class="btn-link"
          :href="slipLink.url"
          :download="slipLink.filename"
          target="_blank"
          rel="noopener"
        >Pakbon openen</a>
      </div>
      <p
        v-if="slipBusy.error.value"
        class="wo-muted"
      >
        {{ slipBusy.error.value }}
      </p>
      <UiEditArea v-if="pick.pickable && pick.lines.some((line) => line.remaining > 0)" right="magazijn.bewerken">
        <OrderShipLines
          :order="pick"
          @shipped="order && load(order.id)"
        />
      </UiEditArea>
    </UiCard>

    <UiCard title="Regels">
      <UiTable
        :columns="lineColumns"
        :rows="order.lines"
        :row-key="(line) => String(line.position)"
        caption="Regels van de bestelling"
      >
        <template #cell-qty="{ row }">
          {{ row.qty }} {{ row.unit }}
        </template>
        <template #cell-price="{ row }">
          {{ formatCents(order.prices_excl ? row.unit_excl_cents : row.unit_incl_cents) }}
        </template>
        <template #cell-total="{ row }">
          {{ formatCents(order.prices_excl ? row.line_excl_cents : row.line_incl_cents) }}
        </template>
      </UiTable>
      <dl class="wo-totals">
        <dt>Verzendkosten (excl. btw)</dt>
        <dd>{{ formatCents(order.shipping_excl_cents) }}</dd>
        <dt>Totaal excl. btw</dt>
        <dd>{{ formatCents(order.excl_cents) }}</dd>
        <dt>Btw</dt>
        <dd>{{ formatCents(order.vat_cents) }}</dd>
        <dt class="wo-strong">
          Totaal incl. btw
        </dt>
        <dd class="wo-strong">
          {{ formatCents(order.total_incl_cents) }}
        </dd>
      </dl>
      <p
        v-if="order.note"
        class="wo-note"
      >
        Opmerking van de klant: {{ order.note }}
      </p>
    </UiCard>

    <UiEditArea v-if="detail && order" right="verkooporders.bewerken">
      <OrderEditBlock
        :detail="detail"
        @changed="load(order.id)"
      />
    </UiEditArea>

    <OrderSalesShipments
      v-if="order"
      :order-id="order.id"
      :via-work-order="order.status === 'werkorder'"
      :cancelled="order.status === 'geannuleerd'"
    />

    <SupplierOrdersBlock
      v-if="order && can('inkoop.inzien')"
      :web-order-id="order.id"
    />

    <OrderReturnEntry
      v-if="order.status !== 'geannuleerd'"
      :order-id="order.id"
    />

    <UiCard
      v-if="refunds && (refunds.refunds.length > 0 || canRefund)"
      title="Terugbetalingen"
    >
      <template
        v-if="canRefund"
        #actions
      >
        <UiButton @click="openRefund">
          Terugbetalen
        </UiButton>
      </template>
      <UiTable
        v-if="refunds.refunds.length > 0"
        :columns="refundColumns"
        :rows="refunds.refunds"
        :row-key="(refund) => refund.id"
        caption="Terugbetalingen van de bestelling"
      >
        <template #cell-created="{ row }">
          {{ orderMoment(row.created_at) }}
        </template>
        <template #cell-status="{ row }">
          {{ refundStatusLabel(row.status) }}
          <span
            v-if="row.error"
            class="wo-sub"
          >{{ row.error }}</span>
        </template>
        <template #cell-note="{ row }">
          {{ row.note ?? '' }}
        </template>
        <template #cell-amount="{ row }">
          {{ formatCents(row.amount_cents) }}
        </template>
      </UiTable>
      <p
        v-else
        class="wo-muted"
      >
        Nog niets terugbetaald.
      </p>
      <UiAlert
        v-if="refunds.uncredited_cents > 0 && order.status !== 'geannuleerd'"
        tone="warning"
      >
        {{ formatCents(refunds.uncredited_cents) }} is terugbetaald, maar staat nog niet op een definitieve creditfactuur.
        <template v-if="creditableInvoice && can('facturen.inzien')">
          Maak die op
          <RouterLink :to="{ name: 'invoice', params: { id: creditableInvoice.id } }">
            factuur {{ creditableInvoice.number }}
          </RouterLink> met Creditfactuur, en zet daarop alleen het terugbetaalde bedrag met het juiste btw-tarief.
        </template>
      </UiAlert>
      <p
        v-if="canRefund"
        class="wo-muted"
      >
        Nog terug te betalen: {{ formatCents(refunds.refundable_cents) }}. Een retour rond je af bij Retouren.
      </p>
    </UiCard>

    <UiCard
      v-if="detail?.quote"
      title="Uit offerte"
    >
      <RouterLink :to="{ name: 'quote', params: { id: detail.quote.id } }">
        Offerte {{ detail.quote.number }}
      </RouterLink>
    </UiCard>

    <UiCard
      v-if="detail?.entry"
      title="Ingevoerd door medewerker"
    >
      <ul class="wo-payments">
        <li v-if="detail.entry.customer_reference">
          Klantreferentie: {{ detail.entry.customer_reference }}
        </li>
        <li v-if="detail.entry.contact_person">
          Contactpersoon: {{ detail.entry.contact_person }}
        </li>
        <li v-if="detail.entry.desired_on">
          Gewenste leverdatum: {{ shortDay(detail.entry.desired_on) }}
        </li>
        <li v-if="detail.entry.internal_note">
          Interne notitie: {{ detail.entry.internal_note }}
        </li>
        <li v-if="detail.entry.source_message">
          Bericht van de klant: {{ detail.entry.source_message }}
        </li>
      </ul>
    </UiCard>

    <UiCard
      v-if="detail && detail.payments.length > 0"
      title="Betaalpogingen"
    >
      <ul class="wo-payments">
        <li
          v-for="payment in detail.payments"
          :key="payment.provider_id"
        >
          {{ orderMoment(payment.created_at) }} · {{ payment.status }} · {{ formatCents(payment.amount_cents) }}
        </li>
      </ul>
    </UiCard>
  </div>

  <OrderCancelDialog
    v-if="order"
    v-model:open="confirmOpen"
    :order="order"
    @cancelled="cancelled"
  />

  <UiDialog
    v-model:open="refundOpen"
    title="Terugbetalen"
  >
    <p v-if="refunds">
      Betaal (een deel van) de online betaling terug, zonder retour. Hoogstens {{ formatCents(refunds.refundable_cents) }}.
    </p>
    <UiFormGrid class="wo-refund-form">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        class="full"
        label="Bedrag (incl. btw)"
        :error="refunding.fieldError('amount_cents')"
      >
        <UiInput
          :id="id"
          v-model="refundAmount"
          :described-by="describedBy"
          :invalid="invalid"
          inputmode="decimal"
          autocomplete="off"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        class="full"
        label="Notitie"
        hint="Voor eigen gebruik, bijvoorbeeld de reden."
        :error="refunding.fieldError('note')"
      >
        <UiInput
          :id="id"
          v-model="refundNote"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="off"
        />
      </UiField>
    </UiFormGrid>
    <UiAlert
      v-if="refundsArrived.length > 0"
      tone="warning"
    >
      Let op: er is net {{ formatCents(refundsArrived.reduce((sum, refund) => sum + refund.amount_cents, 0)) }} terugbetaald ({{ refundStatusLabel(refundsArrived[0]?.status ?? 'aangevraagd') }}). Sluit dit venster als dat deze terugbetaling was.
    </UiAlert>
    <UiAlert
      v-if="refundError || refunding.error.value"
      tone="error"
    >
      {{ refundError ?? refunding.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="refundOpen = false">
        Niet terugbetalen
      </UiButton>
      <UiButton
        variant="primary"
        :busy="refunding.busy.value"
        @click="confirmRefund"
      >
        Terugbetalen
      </UiButton>
    </template>
  </UiDialog>
</template>
