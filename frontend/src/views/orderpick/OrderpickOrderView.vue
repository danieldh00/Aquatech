<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  downloadLabel,
  downloadPackingSlip,
  fetchPickOrder,
  pickedByColleague,
  pickOrder,
  type BackorderChoice,
  type BackorderReason,
  type GoState,
  scanMatches,
  type PickLine,
  type PickingStatus,
  type PickOrder,
  type PickResult,
  type Shipment,
} from '@/api/orderpick'
import { cachedPickOrder, enqueueWork, isOffline, queuedWork, rememberPickOrder } from '@/offline/orderpick-offline'
import { can } from '@/session'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

import OrderpickHead from './OrderpickHead.vue'
import OrderpickParts from './OrderpickParts.vue'
import OrderpickGoLabel from './OrderpickGoLabel.vue'
import OrderpickPickingBar from './OrderpickPickingBar.vue'
import { newClientId } from './counting-core'
import { clearPickProgress, restorePickProgress, savePickProgress, type LineState } from './pick-progress'
import { signalScan, useBarcodeCamera } from './useBarcodeCamera'
import { queueState, refreshQueue, userId } from './useOrderpickQueue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { inputToInt } from '@/utils/number-input'
import './orderpick.css'

/**
 * One order to pick (ADR 0055). Per line one scan (hand scanner with Enter, or the camera where the browser can read
 * barcodes), the quantity is prefilled with what is on hand, then OK or "Niet aanwezig" (that line stays on
 * backorder). "Order gepickt" sends one shipment; afterwards the packing slip and the DPD label open as links
 * (a new tab after a wait is blocked on phones). What is done stays on the device for a day, so a reload costs nothing.
 */

const route = useRoute()

const order = ref<PickOrder | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const states = ref<Record<string, LineState>>({})
const quantities = ref<Record<string, string>>({})
const scanText = ref('')
const scanFeedback = ref<{ ok: boolean; text: string } | null>(null)
const sending = ref(false)
const sendError = ref<string | null>(null)
const offlineSince = ref<string | null>(null)
const queuedPick = ref(false)
const result = ref<PickResult | null>(null)
const links = ref<Record<string, { url: string; filename: string }>>({})
const documentBusy = ref<string | null>(null)
const documentError = ref<string | null>(null)
/** The shipment for which DPD may already have made a parcel: only after a check there may the label be asked again. */
const labelPendingId = ref<string | null>(null)
const scanInput = ref<HTMLElement | null>(null)
/** The GO! waybill of this order once its label is made; goes with the pick as the tracking code. */
const goReference = ref('')

const lines = computed<PickLine[]>(() => order.value?.lines ?? [])
const openCount = computed(() => lines.value.filter((line) => states.value[line.id] === 'open').length)
const pickedLines = computed(() =>
  lines.value.filter((line) => states.value[line.id] === 'ok').map((line) => ({ line_id: line.id, qty: quantityOf(line) })).filter((line) => line.qty > 0),
)
const canFinish = computed(() => order.value?.pickable === true && openCount.value === 0 && pickedLines.value.length > 0 && result.value === null && !queuedPick.value && reasonsComplete.value && order.value.supplement_unpaid !== true)
const scanned = ref<Record<string, boolean>>({})
const selectedId = ref<string | null>(null)
/** The line being picked: the one the picker opened or scanned, otherwise the first line still open. */
const current = computed<PickLine | null>(() => {
  const chosen = lines.value.find((line) => line.id === selectedId.value && states.value[line.id] === 'open')
  return chosen ?? lines.value.find((line) => states.value[line.id] === 'open') ?? null
})
const currentId = computed(() => current.value?.id ?? null)
const needsScan = computed(() => current.value !== null && scanned.value[current.value.id] !== true && current.value.scan_codes.length > 0)
/** Something is typed that is no whole number: say so instead of only blocking OK. */
const quantityUnclear = computed(() => {
  const text = quantities.value[current.value?.id ?? ''] ?? ''
  return text.trim() !== '' && typedInt(text) === null
})
const canConfirm = computed(() => current.value !== null && typedInt(quantities.value[current.value.id]) !== null && !needsScan.value)
const totals = computed(() => ({
  pieces: pickedLines.value.reduce((sum, line) => sum + line.qty, 0),
  shortLines: lines.value.filter(staysBehind).length,
  shortPieces: lines.value.filter(staysBehind).reduce((sum, line) => sum + line.remaining - (states.value[line.id] === 'ok' ? quantityOf(line) : 0), 0),
}))

/** The colleague who is picking this order now, or null. */
const colleague = computed(() => pickedByColleague(order.value?.picking, userId()))
/** The GO! label is for a shipment that has left, or for the pieces that are being picked. */
const goShipment = computed(() => order.value?.go?.shipment ?? null)
const goVisible = computed(() => order.value?.go?.available === true && !queuedPick.value && (goShipment.value !== null || order.value.picking?.status === 'picked'))
const goLines = computed(() => (goShipment.value === null ? pickedLines.value : (shipmentsToShow.value.find((shipment) => shipment.number === goShipment.value)?.lines ?? [])))
/** A label can be made, but the order is about to leave without it. */
const goMissing = computed(() => order.value?.go?.available === true && goReference.value === '')

/** The waybill that goes with the pick; the one of a shipment that has left already is not for the next one. */
function waybillOf(go: GoState | undefined): string {
  return go?.registered === true && (go.shipment ?? null) === null ? (go.reference ?? '') : ''
}

/** The picking status changed (start, cancel, finish): keep it on the order shown. */
function onPickingChanged(status: PickingStatus): void {
  if (order.value === null) return
  order.value = { ...order.value, picking: status }
  void refreshGo()
}

/** Asks the GO! step again: which delivery the label is for changes when picking starts and when a shipment leaves. */
async function refreshGo(): Promise<void> {
  const id = order.value?.id
  if (id === undefined) return
  try {
    const found = await fetchPickOrder(id)
    if (order.value?.id !== id) return
    order.value = { ...order.value, go: found.go }
    goReference.value = waybillOf(found.go)
  } catch {
    // The label can still be made after opening the order again.
  }
}

/** The label is made: the waybill goes with the pick, or is the tracking code of the shipment that has left. */
function onGoRegistered(reference: string): void {
  const number = goShipment.value
  if (number === null) {
    goReference.value = reference
    return
  }
  const withCode = (shipment: Shipment): Shipment => (shipment.number === number ? { ...shipment, tracking_code: reference } : shipment)
  if (order.value !== null) order.value = { ...order.value, shipments: order.value.shipments.map(withCode) }
  if (result.value !== null) result.value = { ...result.value, shipment: withCode(result.value.shipment) }
}

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

/** A typed number of pieces, or null when it is empty or cannot be read. */
function typedInt(text: string | undefined): number | null {
  return inputToInt(text ?? '') ?? null
}

function quantityOf(line: PickLine): number {
  return Math.min(typedInt(quantities.value[line.id]) ?? 0, line.remaining)
}

function reset(found: PickOrder): void {
  order.value = found
  goReference.value = waybillOf(found.go)
  const nextStates: Record<string, LineState> = {}
  const nextQuantities: Record<string, string> = {}
  for (const line of found.lines) {
    // A line that cannot be picked now starts as "not present": it stays on backorder unless the picker finds it.
    nextStates[line.id] = line.ready > 0 ? 'open' : 'missing'
    nextQuantities[line.id] = String(line.ready)
  }
  const progress = restorePickProgress(userId(), found, { states: nextStates, quantities: nextQuantities, scanned: {}, reasons: {}, actualStock: {} })
  states.value = progress.states
  quantities.value = progress.quantities
  scanned.value = progress.scanned
  reasons.value = progress.reasons
  actualStock.value = progress.actualStock
  selectedId.value = null
}

/** Keeps the work on the device after every change, as long as the pick is not sent. */
function saveProgress(): void {
  if (order.value?.pickable !== true || result.value !== null || queuedPick.value) return
  savePickProgress(userId(), order.value, { states: states.value, quantities: quantities.value, scanned: scanned.value, reasons: reasons.value, actualStock: actualStock.value })
}

/** Whether a pick of this order still waits for a connection; one the server refused does not wait any more. */
function waitsInQueue(id: string): boolean {
  return userId() !== '' && queuedWork(userId()).some((work) => work.kind === 'pick' && work.orderId === id && work.error === undefined)
}

/** Only the answer of the last load counts: a pick can be sent while an earlier load is still running. */
let lastLoad = 0

async function load(id: string): Promise<void> {
  const turn = ++lastLoad
  loading.value = true
  result.value = null
  sendError.value = null
  labelPendingId.value = null
  clearLinks()
  queuedPick.value = waitsInQueue(id)
  offlineSince.value = null
  try {
    const found = await fetchPickOrder(id)
    if (turn !== lastLoad) return
    if (userId() !== '') rememberPickOrder(userId(), found)
    reset(found)
    loadError.value = null
  } catch (error) {
    if (turn !== lastLoad) return
    const cached = userId() === '' ? null : cachedPickOrder(userId(), id)
    if (isOffline(error) && cached !== null) {
      reset(cached.value)
      offlineSince.value = cached.at
      loadError.value = null
    } else {
      order.value = null
      loadError.value = errorText(error)
    }
  } finally {
    if (turn === lastLoad) loading.value = false
  }
  await nextTick()
  focusScan()
}

watch(
  () => route.params.id,
  (id) => {
    if (typeof id === 'string') void load(id)
  },
  { immediate: true },
)

/** The pick that waited for a connection was sent while this order is open: show the order as it is now. */
watch(() => queueState.tick, () => {
  const id = route.params.id
  if (typeof id === 'string' && queuedPick.value && !waitsInQueue(id)) void load(id)
})

/** Only with a mouse or hand scanner: on a phone the keyboard would cover the screen after every line. */
function focusScan(): void {
  if (typeof window.matchMedia === 'function' && window.matchMedia('(pointer: fine)').matches) scanInput.value?.querySelector('input')?.focus()
}

/** Handles one scanned code: the first open line it belongs to becomes OK. */
function handleScan(raw: string): void {
  const code = raw.trim()
  if (code === '') return
  const line = lines.value.find((entry) => states.value[entry.id] === 'open' && scanMatches(entry, code))
  if (line === undefined) {
    const done = lines.value.some((entry) => scanMatches(entry, code))
    scanFeedback.value = { ok: false, text: done ? `${code}: deze regel is al behandeld.` : `${code} hoort niet bij deze bestelling.` }
    signalScan(false)
    return
  }
  selectedId.value = line.id
  scanned.value = { ...scanned.value, [line.id]: true }
  scanFeedback.value = { ok: true, text: `${line.name}: ${String(quantityOf(line))} ${line.unit}`.trim() }
  signalScan(true)
}

function submitScan(): void {
  handleScan(scanText.value)
  scanText.value = ''
  focusScan()
}

// Only someone with the right Voorraad may correct the stock; a picker can only report too little stock.
const reasonOptions = can('voorraad.correctie')
  ? [
      { value: 'onvoldoende_voorraad', label: 'Onvoldoende voorraad' },
      { value: 'voorraad_klopte_niet', label: 'Voorraad klopte niet (voorraad corrigeren)' },
    ]
  : [{ value: 'onvoldoende_voorraad', label: 'Onvoldoende voorraad' }]
const reasons = ref<Record<string, BackorderReason>>({})
const actualStock = ref<Record<string, string>>({})
watch([states, quantities, scanned, reasons, actualStock], saveProgress)

/** A line that does not get its full remaining quantity in this shipment stays on backorder and needs a reason. */
function staysBehind(line: PickLine): boolean {
  const state = states.value[line.id]
  return state === 'missing' || (state === 'ok' && quantityOf(line) < line.remaining)
}

function reasonOf(line: PickLine): BackorderReason {
  return reasons.value[line.id] ?? 'onvoldoende_voorraad'
}

function setReason(line: PickLine, value: string): void {
  reasons.value = { ...reasons.value, [line.id]: value === 'voorraad_klopte_niet' ? 'voorraad_klopte_niet' : 'onvoldoende_voorraad' }
}

function setActual(line: PickLine, value: string): void {
  actualStock.value = { ...actualStock.value, [line.id]: value }
}

const backorderChoices = computed<BackorderChoice[]>(() =>
  lines.value.filter(staysBehind).map((line) => {
    const reason = reasonOf(line)
    const actual = typedInt(actualStock.value[line.id])
    return reason === 'voorraad_klopte_niet' && actual !== null
      ? { line_id: line.id, reason, actual_stock: actual }
      : { line_id: line.id, reason: 'onvoldoende_voorraad' as const }
  }),
)
const reasonsComplete = computed(() =>
  lines.value.filter(staysBehind).every((line) => reasonOf(line) !== 'voorraad_klopte_niet' || typedInt(actualStock.value[line.id]) !== null),
)

function mark(line: PickLine, state: LineState): void {
  states.value = { ...states.value, [line.id]: state }
  selectedId.value = null
  focusScan()
}

/** Opens a handled line again so its quantity or choice can be changed. */
function openLine(line: PickLine): void {
  if (line.ready <= 0) return
  states.value = { ...states.value, [line.id]: 'open' }
  selectedId.value = line.id
  focusScan()
}

function step(line: PickLine, delta: number): void {
  setQuantity(line, String(Math.max(0, Math.min(line.ready, quantityOf(line) + delta))))
}

function lineMark(line: PickLine): string {
  if (line.ready <= 0 && states.value[line.id] === 'missing') return '⏳'
  return states.value[line.id] === 'ok' ? '✓' : states.value[line.id] === 'missing' ? '✗' : '○'
}

function lineRight(line: PickLine): string {
  if (line.ready <= 0) return 'wacht op voorraad'
  if (states.value[line.id] === 'ok') return `${String(quantityOf(line))} ${line.unit}`.trim()
  if (states.value[line.id] === 'missing') return 'niet aanwezig'
  return `${String(line.ready)} ${line.unit}`.trim()
}

function setQuantity(line: PickLine, value: string): void {
  quantities.value = { ...quantities.value, [line.id]: value }
}

const camera = useBarcodeCamera(handleScan)

/** Key of the pick being sent: a repeat of the same pick (lost answer, queue retry) carries the same key. */
let pickKey: string | null = null
let pickSignature = ''

async function finish(): Promise<void> {
  const current = order.value
  if (current === null || !canFinish.value || sending.value) return
  const picker = colleague.value
  if (picker !== null && !(await askConfirm({ title: 'Bestelling overnemen?', text: `${picker} is deze bestelling aan het picken. Overleg eerst, en meld de bestelling alleen af als jij de spullen hebt.`, confirm: 'Overnemen en afmelden' }))) return
  sending.value = true
  sendError.value = null
  // Other pieces or choices than the earlier attempt are another pick: they get their own key.
  const signature = JSON.stringify([pickedLines.value, backorderChoices.value])
  if (signature !== pickSignature) pickKey = null
  pickSignature = signature
  pickKey ??= newClientId()
  const clientId = pickKey
  try {
    result.value = await pickOrder(current.id, pickedLines.value, current.shipment_count, backorderChoices.value, clientId, undefined, goReference.value, picker !== null)
    pickKey = null
    clearPickProgress(userId(), current.id)
    camera.stop()
    if (current.go !== undefined) void refreshGo()
  } catch (error) {
    if (isOffline(error) && userId() !== '') {
      // No connection: the pick waits in the queue and is sent when the browser is online again (packing slip and label need the server).
      enqueueWork(userId(), {
        kind: 'pick', clientId, orderId: current.id, orderNumber: current.number, lines: pickedLines.value,
        shipmentCount: current.shipment_count, backorder: backorderChoices.value, queuedAt: new Date().toISOString(),
        ...(goReference.value ? { trackingCode: goReference.value } : {}),
        ...(picker === null ? {} : { takeOver: true }),
      })
      pickKey = null
      clearPickProgress(userId(), current.id)
      refreshQueue()
      queuedPick.value = true
      camera.stop()
      return
    }
    sendError.value = errorText(error)
    if (error instanceof ApiError && error.status === 409) {
      // Changed by someone else or no longer pickable: show the order as it is now.
      const message = sendError.value
      await load(current.id)
      sendError.value = message
    }
  } finally {
    sending.value = false
  }
}

function clearLinks(): void {
  for (const link of Object.values(links.value)) URL.revokeObjectURL(link.url)
  links.value = {}
}

async function fetchDocument(kind: 'slip' | 'label', shipment: Pick<Shipment, 'id' | 'number'>, confirmPending = false): Promise<void> {
  const current = order.value
  if (current === null) return
  const key = `${kind}:${shipment.id}`
  documentBusy.value = key
  documentError.value = null
  labelPendingId.value = null
  try {
    const file = kind === 'slip' ? await downloadPackingSlip(current.id, shipment.id) : await downloadLabel(current.id, shipment.id, confirmPending)
    links.value = { ...links.value, [key]: { url: URL.createObjectURL(file.blob), filename: file.filename } }
  } catch (error) {
    documentError.value = errorText(error)
    if (error instanceof ApiError && error.code === 'label_pending') labelPendingId.value = shipment.id
  } finally {
    documentBusy.value = null
  }
}

function linkOf(kind: 'slip' | 'label', shipmentId: string): { url: string; filename: string } | undefined {
  return links.value[`${kind}:${shipmentId}`]
}

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

function moment(iso: string | null): string {
  if (iso === null) return ''
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? '' : dateFormat.format(date)
}

const shipmentsToShow = computed<Shipment[]>(() => {
  const known = order.value?.shipments ?? []
  return result.value === null ? known : [...known, result.value.shipment]
})

onBeforeUnmount(() => {
  camera.stop()
  clearLinks()
})
</script>

<template>
  <div class="op">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De bestelling kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loading && order === null">
      Bestelling laden…
    </p>

    <template v-if="order !== null">
      <OrderpickHead
        :title="order.number"
        :back-to="{ name: 'orderpick' }"
        :note="order.shipment_count > 0 ? 'nalevering' : undefined"
      />

      <div class="op-stack">
        <UiAlert
          v-if="sendError"
          tone="error"
        >
          {{ sendError }}
        </UiAlert>
        <UiAlert
          v-if="offlineSince && !queuedPick"
          tone="warning"
        >
          Geen verbinding: dit is de bestelling van {{ moment(offlineSince) }}. Je kunt hem wel picken; het wordt verstuurd zodra er weer verbinding is.
        </UiAlert>
        <UiAlert
          v-if="queuedPick"
          tone="success"
        >
          Gepickt. Zonder verbinding: dit wordt verstuurd zodra er weer verbinding is. Pakbon en label maak je daarna in Picken.
        </UiAlert>

        <UiEditArea v-if="order.pickable && result === null && !queuedPick && offlineSince === null" right="magazijn.bewerken" note>
          <OrderpickPickingBar
            :order-id="order.id"
            :status="order.picking"
            @changed="onPickingChanged"
          />
        </UiEditArea>

        <UiAlert
          v-if="order.pickable && order.supplement_unpaid && result === null && !queuedPick"
          tone="warning"
        >
          Er staat nog een bijfactuur open bij deze bestelling. Verstuur hem pas als die is betaald.
        </UiAlert>

        <UiEditArea v-if="goVisible && order.go" right="magazijn.labels">
          <OrderpickGoLabel
            :key="goShipment ?? 'picking'"
            :order-id="order.id"
            :go="order.go"
            :picked="goLines"
            :ready="goShipment !== null || (openCount === 0 && pickedLines.length > 0)"
            :shipped="goShipment !== null"
            @registered="onGoRegistered"
          />
        </UiEditArea>

        <UiCard
          v-if="result !== null"
          title="Gepickt"
        >
          <UiAlert tone="success">
            {{ result.complete ? 'De bestelling is verzonden.' : 'Deze zending is verzonden; de rest blijft op backorder.' }}
          </UiAlert>
        </UiCard>

        <UiEditArea v-if="order.pickable && result === null && lines.length > 0" right="magazijn.bewerken">
          <div
          class="op-scanbox"
        >
            <form
              ref="scanInput"
              class="op-scan"
              @submit.prevent="submitScan"
            >
              <UiInput
              v-model="scanText"
              class="op-scaninput"
              placeholder="Scan of typ de code en druk op Enter"
              aria-label="Streepjescode"
              autocomplete="off"
              inputmode="text"
            />
            </form>
            <div
              v-if="camera.supported"
              class="op-camera"
            >
              <UiButton @click="camera.on.value ? camera.stop() : camera.start()">
                {{ camera.on.value ? 'Camera stoppen' : 'Camera gebruiken' }}
              </UiButton>
              <video
                v-if="camera.on.value"
                :ref="(element) => { camera.video.value = element as HTMLVideoElement | null }"
                class="op-video"
                muted
                playsinline
                aria-label="Camerabeeld om streepjescodes te scannen"
              />
            </div>
            <p
              v-if="camera.error.value"
              class="op-scan-result op-scan-result--wrong"
              role="alert"
            >
              {{ camera.error.value }}
            </p>
            <p
              v-if="scanFeedback && !scanFeedback.ok"
              class="op-scan-result"
              :class="scanFeedback.ok ? 'op-scan-result--ok' : 'op-scan-result--wrong'"
              role="status"
            >
              {{ scanFeedback.text }}
            </p>
          </div>
        </UiEditArea>

        <UiEditArea v-if="order.pickable && result === null && current !== null" right="magazijn.bewerken">
          <UiCard
            class="op-current"
            :class="{ 'op-current--ok': scanned[current.id] }"
          >
            <span class="op-location">{{ current.location || 'Geen locatie' }}</span>
            <span class="op-name">{{ current.name }}</span>
            <span class="op-sub">{{ current.code }}{{ current.packaging ? ` · verpakking van ${current.packaging.factor}` : '' }}</span>
            <span class="op-sub">
              Besteld {{ current.ordered }} {{ current.unit }}<template v-if="current.shipped > 0"> · eerder geleverd {{ current.shipped }} {{ current.unit }}</template>
            </span>
            <OrderpickParts :line="current" />
            <p
              class="op-scan-state"
              :class="{ 'op-scan-state--good': scanned[current.id] }"
            >
              {{ scanned[current.id] ? '✓ Gescand' : current.scan_codes.length === 0 ? 'Van dit artikel is geen EAN of code bekend: bevestig het aantal met OK.' : 'Scan het artikel' }}
            </p>
            <div class="op-stepper">
              <UiButton
                aria-label="Eén minder"
                @click="step(current, -1)"
              >
                −
              </UiButton>
              <input
                class="op-stepper-input"
                :value="quantities[current.id] ?? ''"
                type="text"
                inputmode="numeric"
                autocomplete="off"
                aria-label="Gepickt aantal"
                :aria-invalid="quantityUnclear"
                :aria-describedby="quantityUnclear ? 'pick-quantity-error' : undefined"
                @input="setQuantity(current, ($event.target as HTMLInputElement).value)"
              >
              <UiButton
                aria-label="Eén meer"
                @click="step(current, 1)"
              >
                +
              </UiButton>
              <span class="op-sub">van {{ current.ready }} {{ current.unit }}</span>
            </div>
            <p
              v-if="quantityUnclear"
              id="pick-quantity-error"
              class="op-error"
              role="alert"
            >
              Vul een heel aantal in.
            </p>
            <div class="op-actions-block">
              <UiButton
                variant="primary"
                :disabled="!canConfirm"
                @click="mark(current, 'ok')"
              >
                OK
              </UiButton>
              <UiButton
                class="op-danger"
                @click="mark(current, 'missing')"
              >
                Niet aanwezig
              </UiButton>
              <UiButton
                v-if="needsScan"
                @click="scanned = { ...scanned, [current.id]: true }"
              >
                Barcode werkt niet? Bevestig zonder scan
              </UiButton>
            </div>
          </UiCard>
        </UiEditArea>
        <UiCard v-else-if="order.pickable && result === null && lines.length > 0">
          <span class="op-sub">Alle regels zijn behandeld. Controleer hieronder en meld de order af.</span>
        </UiCard>

        <div
          v-if="order.pickable && result === null && lines.length > 0 && openCount === 0"
          class="op-stack"
        >
          <p class="op-summary">
            <strong>{{ totals.pieces }} stuks</strong> gepickt{{ totals.shortLines > 0 ? `, ${String(totals.shortPieces)} stuks gaan op backorder (${String(totals.shortLines)} ${totals.shortLines === 1 ? 'regel' : 'regels'}).` : '.' }}
          </p>
          <template v-if="reasonOptions.length > 1">
            <div
              v-for="line in lines.filter(staysBehind)"
              :key="line.id"
              class="op-line-actions op-line-actions--top"
            >
              <UiField
                v-slot="{ id, describedBy }"
                :label="`Reden backorder: ${line.name}`"
              >
                <UiSelect
                  :id="id"
                  :model-value="reasonOf(line)"
                  :described-by="describedBy"
                  :options="reasonOptions"
                  @update:model-value="setReason(line, $event)"
                />
              </UiField>
              <UiField
                v-if="reasonOf(line) === 'voorraad_klopte_niet'"
                v-slot="{ id, describedBy, invalid }"
                :error="(actualStock[line.id] ?? '').trim() !== '' && typedInt(actualStock[line.id]) === null ? 'Vul een heel aantal in.' : ''"
                label="Werkelijke voorraad"
                hint="De voorraad wordt hierop gecorrigeerd."
              >
                <UiInput
                  :id="id"
                  class="op-qty"
                  :model-value="actualStock[line.id] ?? ''"
                  :described-by="describedBy"
                  :invalid="invalid"
                  inputmode="numeric"
                  @update:model-value="setActual(line, $event)"
                />
              </UiField>
            </div>
          </template>
          <UiAlert
            v-if="!order.allow_partial && totals.shortLines > 0"
            tone="warning"
          >
            Deellevering is niet toegestaan voor deze bestelling. Pick alle regels volledig of vraag het kantoor.
          </UiAlert>
          <UiAlert
            v-if="goMissing"
            tone="info"
          >
            Er is nog geen GO!-label. Maak het na "Picken afronden", of meteen na "Order gepickt" op dit scherm.
          </UiAlert>
          <div class="op-finish">
            <UiButton
              variant="primary"
              :busy="sending"
              :disabled="!canFinish || (!order.allow_partial && totals.shortLines > 0)"
              @click="finish"
            >
              Order gepickt
            </UiButton>
          </div>
        </div>

        <template v-if="result === null && lines.length > 0">
          <h2 class="op-section">
            Alle regels
          </h2>
          <ul class="op-lines">
            <li
              v-for="line in lines"
              :key="line.id"
            >
              <button
                type="button"
                class="op-row"
                :class="{
                  'op-row--ok': states[line.id] === 'ok',
                  'op-row--missing': states[line.id] === 'missing',
                  'op-row--current': line.id === currentId,
                }"
                :disabled="!order.pickable || line.ready <= 0"
                @click="openLine(line)"
              >
                <span class="op-row-mark">{{ lineMark(line) }}</span>
                <span class="op-row-main">
                  {{ line.name }}
                  <span class="op-row-sub">{{ line.location || 'geen locatie' }} · {{ line.code }}</span>
                </span>
                <span class="op-row-qty">{{ lineRight(line) }}</span>
              </button>
              <OrderpickParts
                v-if="line.id !== currentId"
                :line="line"
              />
            </li>
          </ul>
        </template>

        <UiCard
          v-if="(order.backorder_log ?? []).length > 0"
          title="Backorder-historie"
        >
          <ul class="op-sub">
            <li
              v-for="(entry, index) in order.backorder_log"
              :key="index"
            >
              {{ dateFormat.format(new Date(entry.at)) }} · {{ entry.actor_name }}: {{ entry.qty }} × {{ entry.line_name }} op backorder
              ({{ entry.reason === 'voorraad_klopte_niet' ? 'voorraad klopte niet' : 'onvoldoende voorraad' }}<template v-if="entry.stock_before !== null">, voorraad {{ entry.stock_before }} naar {{ entry.stock_after }}</template>)
            </li>
          </ul>
        </UiCard>

        <UiCard
          v-if="shipmentsToShow.length > 0"
          title="Zendingen"
        >
          <UiAlert
            v-if="documentError"
            tone="error"
          >
            {{ documentError }}
          </UiAlert>
          <ul class="op-shipments">
            <li
              v-for="shipment in shipmentsToShow"
              :key="shipment.id"
            >
              <span class="op-strong">Zending {{ shipment.number }}</span>
              <span class="op-sub">
                {{ moment(shipment.shipped_at) }}{{ shipment.shipped_by_name ? ` · ${shipment.shipped_by_name}` : '' }}{{ shipment.tracking_code ? ` · volgcode ${shipment.tracking_code}` : '' }}
              </span>
              <div class="op-links">
                <a
                  v-if="linkOf('slip', shipment.id)"
                  class="op-link"
                  :href="linkOf('slip', shipment.id)?.url"
                  :download="linkOf('slip', shipment.id)?.filename"
                  target="_blank"
                  rel="noopener"
                >Pakbon openen</a>
                <UiButton
                  v-else
                  :busy="documentBusy === `slip:${shipment.id}`"
                  @click="fetchDocument('slip', shipment)"
                >
                  Pakbon
                </UiButton>
                <template v-if="order.label.needed">
                  <a
                    v-if="linkOf('label', shipment.id)"
                    class="op-link"
                    :href="linkOf('label', shipment.id)?.url"
                    :download="linkOf('label', shipment.id)?.filename"
                    target="_blank"
                    rel="noopener"
                  >Label openen</a>
                  <UiButton
                    v-else
                    :busy="documentBusy === `label:${shipment.id}`"
                    :disabled="!order.label.available && !shipment.has_label"
                    @click="fetchDocument('label', shipment)"
                  >
                    {{ shipment.has_label ? 'Label opnieuw' : 'DPD-label' }}
                  </UiButton>
                  <UiButton
                    v-if="labelPendingId === shipment.id"
                    variant="danger"
                    @click="fetchDocument('label', shipment, true)"
                  >
                    Staat niet bij DPD: maak nieuw label
                  </UiButton>
                </template>
              </div>
            </li>
          </ul>
          <p
            v-if="order.label.needed && !order.label.available"
            class="op-sub"
          >
            De DPD-koppeling is nog niet ingesteld (Beheer > Koppelingen > DPD verzendlabels).
          </p>
        </UiCard>

        <UiAlert
          v-if="!order.pickable && result === null"
          tone="info"
        >
          Deze bestelling staat niet (meer) klaar om te picken. Pakbon en label van eerdere zendingen blijven beschikbaar.
        </UiAlert>
      </div>
    </template>
  </div>
</template>
