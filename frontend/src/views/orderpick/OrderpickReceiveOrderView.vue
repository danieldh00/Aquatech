<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchReceipt, receiveReceipt, type ReceiptLine, type ReceiptOrder, type ReceiptResult } from '@/api/receipts'
import { can, session } from '@/session'
import ReadyOrders from '@/components/stock/ReadyOrders.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

import {
  canFinish,
  clampQuantity,
  findLine,
  initialStates,
  nextOpenLine,
  quantityText,
  receiveBody,
  receivableLines,
  signatureOf,
  summarize,
  type ReceiptStates,
} from './receiving-core'
import { signalScan, useBarcodeCamera } from './useBarcodeCamera'
import OrderPhotosCard from './OrderPhotosCard.vue'
import OrderpickHead from './OrderpickHead.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { shortDay } from '@/utils/day'
import { readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'
import { quantityToInput } from '@/utils/quantity'
import './orderpick.css'

/**
 * Goods receipt, step 2 (ADR 0141): one purchase order. Per line scan the article, check the quantity (prefilled with what
 * is open; less is a partial receipt, more than ordered needs a check) and confirm with OK or "Niet geleverd"; then book.
 * Progress is kept on the device (a day, only for this order in this state) so a reload costs nothing. Photos of the
 * packing slip, the CMR and damage go with the order into its logbook (Melding: TAK-0036).
 */

const route = useRoute()

const order = ref<ReceiptOrder | null>(null)
const states = ref<ReceiptStates>({})
const currentId = ref<string | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const sending = ref(false)
const sendError = ref<string | null>(null)
const result = ref<ReceiptResult | null>(null)
const scanText = ref('')
const scanFeedback = ref<{ ok: boolean; text: string } | null>(null)
const scanField = ref<HTMLElement | null>(null)

const lines = computed<ReceiptLine[]>(() => order.value?.lines ?? [])
const current = computed<ReceiptLine | null>(() => receivableLines(order.value ?? emptyOrder).find((line) => line.id === currentId.value) ?? null)
const currentState = computed(() => (current.value === null ? null : (states.value[current.value.id] ?? null)))
const totals = computed(() => (order.value === null ? null : summarize(order.value, states.value)))
const finish = computed(() => (order.value === null ? { ok: false, reason: '' } : canFinish(order.value, states.value)))
/** What is typed in the quantity field, kept as typed; null while the field shows the known quantity. */
const typed = ref<string | null>(null)
const quantityField = computed(() => typed.value ?? quantityToInput(String(currentState.value?.qty ?? '')))
const quantityError = computed(() => {
  const value = readNumber(quantityField.value)
  return value === undefined || value?.startsWith('-') === true ? UNREADABLE_NUMBER : undefined
})
watch(currentId, () => { typed.value = null })
const needsScan = computed(() => currentState.value?.scanned !== true && (current.value?.scan_codes.length ?? 0) > 0)
const canConfirm = computed(() => current.value !== null && currentState.value !== null && quantityError.value === undefined && !needsScan.value)
const overText = computed(() => {
  const line = current.value
  const state = currentState.value
  if (line === null || state === null || state.qty <= Number(line.open)) return ''
  return quantityText(line, Math.round((state.qty - Number(line.open)) * 1000) / 1000)
})

const emptyOrder: ReceiptOrder = { id: '', number: '', supplier_name: '', supplier_reference: '', expected_on: null, ordered_at: null, line_count: 0, open_quantity: '0', partial: false, lines: [] }

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

// ---- progress on the device ----
const storageKey = (): string => `aquatech_orderpick_receipt:${session.user?.id ?? 'unknown'}`

function saveProgress(): void {
  if (order.value === null || result.value !== null) return
  try {
    localStorage.setItem(storageKey(), JSON.stringify({ orderId: order.value.id, signature: signatureOf(order.value), states: states.value, savedAt: Date.now() }))
  } catch {
    // Storage full or blocked: the screen keeps working.
  }
}

function clearProgress(): void {
  try {
    localStorage.removeItem(storageKey())
  } catch {
    // Nothing to remove.
  }
}

interface SavedProgress {
  orderId?: string
  signature?: string
  states?: ReceiptStates
  savedAt?: number
}

function readSaved(): SavedProgress | null {
  try {
    return JSON.parse(localStorage.getItem(storageKey()) ?? 'null') as SavedProgress | null
  } catch {
    return null
  }
}

function restoreProgress(found: ReceiptOrder): ReceiptStates | null {
  const saved = readSaved()
  if (saved === null || saved.orderId !== found.id || saved.signature !== signatureOf(found) || Date.now() - (saved.savedAt ?? 0) > 24 * 60 * 60 * 1000) return null
  const restored = initialStates(found)
  for (const line of receivableLines(found)) {
    const old = saved.states?.[line.id]
    if (old !== undefined && (old.status === 'received' || old.status === 'skipped')) {
      restored[line.id] = { status: old.status, qty: old.status === 'skipped' ? 0 : clampQuantity(old.qty), scanned: old.scanned }
    }
  }
  return restored
}

// ---- loading ----
async function load(id: string): Promise<void> {
  loading.value = true
  result.value = null
  sendError.value = null
  scanFeedback.value = null
  try {
    const found = await fetchReceipt(id)
    order.value = found
    states.value = restoreProgress(found) ?? initialStates(found)
    currentId.value = nextOpenLine(found, states.value)?.id ?? null
    loadError.value = null
    const first = route.query.scan
    if (typeof first === 'string' && first !== '') handleScan(first)
  } catch (error) {
    order.value = null
    loadError.value = errorText(error)
  } finally {
    loading.value = false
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

function focusScan(): void {
  if (typeof window.matchMedia === 'function' && window.matchMedia('(pointer: fine)').matches) scanField.value?.querySelector('input')?.focus()
}

function setState(lineId: string, patch: Partial<ReceiptStates[string]>): void {
  const old = states.value[lineId]
  if (old === undefined) return
  states.value = { ...states.value, [lineId]: { ...old, ...patch } }
  saveProgress()
}

// ---- scanning ----
function handleScan(raw: string): void {
  const code = raw.trim()
  if (order.value === null || code === '') return
  const found = findLine(order.value, states.value, code, currentId.value)
  if (found === null || !found.open) {
    scanFeedback.value = { ok: false, text: found === null ? `${code} hoort niet bij deze inkooporder.` : `${found.line.name} is al behandeld. Tik de regel hieronder aan om hem te wijzigen.` }
    signalScan(false)
    return
  }
  currentId.value = found.line.id
  setState(found.line.id, { scanned: true })
  scanFeedback.value = { ok: true, text: `Gescand: ${found.line.name}` }
  signalScan(true)
}

function submitScan(): void {
  handleScan(scanText.value)
  scanText.value = ''
  focusScan()
}

const camera = useBarcodeCamera(handleScan)

// ---- the current line ----
function advance(): void {
  if (order.value === null) return
  currentId.value = nextOpenLine(order.value, states.value, currentId.value)?.id ?? null
  scanFeedback.value = null
  focusScan()
}

function typeQuantity(text: string): void {
  typed.value = text
  if (current.value !== null && quantityError.value === undefined) setState(current.value.id, { qty: clampQuantity(readNumber(text)) })
}

function step(delta: number): void {
  if (current.value === null || currentState.value === null) return
  typed.value = null
  setState(current.value.id, { qty: clampQuantity(currentState.value.qty + delta) })
}

function confirmLine(): void {
  const line = current.value
  const state = currentState.value
  if (line === null || state === null) return
  setState(line.id, { status: state.qty > 0 ? 'received' : 'skipped' })
  advance()
}

function skipLine(): void {
  if (current.value === null) return
  setState(current.value.id, { status: 'skipped', qty: 0 })
  advance()
}

function confirmWithoutScan(): void {
  if (current.value !== null) setState(current.value.id, { scanned: true })
}

/** Reopens a handled line (to change the quantity or scan it again). */
function openLine(line: ReceiptLine): void {
  const state = states.value[line.id]
  if (state === undefined) return
  typed.value = null
  currentId.value = line.id
  if (state.status !== 'pending') setState(line.id, { status: 'pending', qty: state.qty > 0 ? state.qty : Number(line.open) })
  scanFeedback.value = null
  focusScan()
}

function lineMark(line: ReceiptLine): string {
  const state = states.value[line.id]
  if (state === undefined || state.status === 'received') return '✓'
  return state.status === 'skipped' ? '✗' : '○'
}

function lineRight(line: ReceiptLine): string {
  const state = states.value[line.id]
  if (state === undefined) return `ontvangen ${quantityText(line, line.received)}`
  if (state.status === 'received') return quantityText(line, state.qty)
  return state.status === 'skipped' ? 'niet geleverd' : quantityText(line, line.open)
}

// ---- booking ----
async function book(): Promise<void> {
  const found = order.value
  if (found === null || !finish.value.ok || sending.value) return
  const body = receiveBody(found, states.value)
  sending.value = true
  sendError.value = null
  try {
    result.value = await receiveReceipt(found.id, body.lines, body.allowOver)
    clearProgress()
    camera.stop()
  } catch (error) {
    sendError.value = errorText(error)
    if (error instanceof ApiError && error.status === 409) {
      // Received meanwhile or no longer open: show the order as it is now.
      const message = sendError.value
      clearProgress()
      await load(found.id)
      sendError.value = message
    }
  } finally {
    sending.value = false
  }
}

onBeforeUnmount(() => { camera.stop() })
</script>

<template>
  <div class="op">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De inkooporder kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loading && order === null">
      Inkooporder laden…
    </p>

    <template v-if="order !== null">
      <OrderpickHead
        :title="order.number"
        :back-to="{ name: 'orderpick-receive' }"
        :note="[order.supplier_name, order.supplier_reference, order.expected_on ? `verwacht ${shortDay(order.expected_on)}` : ''].filter(Boolean).join(' · ')"
      />

      <div class="op-stack">
        <UiAlert
          v-if="sendError"
          tone="error"
        >
          {{ sendError }}
        </UiAlert>

        <UiCard
          v-if="result !== null"
          :title="`${result.number} ontvangen`"
        >
          <UiAlert tone="success">
            {{ result.pieces }} stuks ingeboekt in de voorraad{{ result.complete ? ': de inkooporder is volledig ontvangen.' : '. De rest van de order staat nog open.' }}
          </UiAlert>
          <ReadyOrders :orders="result.ready_orders" />
          <div class="op-links">
            <RouterLink
              class="op-link"
              :to="{ name: 'orderpick-receive' }"
            >
              Volgende ontvangst
            </RouterLink>
            <RouterLink
              class="op-link"
              :to="{ name: 'orderpick' }"
            >
              Naar picken
            </RouterLink>
          </div>
        </UiCard>

        <template v-else>
          <div
        class="op-scanbox"
      >
            <form
              ref="scanField"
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
            <UiAlert
              v-if="camera.error.value"
              tone="error"
            >
              {{ camera.error.value }}
            </UiAlert>
            <p
              v-if="scanFeedback"
              class="op-scan-result"
              :class="scanFeedback.ok ? 'op-scan-result--ok' : 'op-scan-result--wrong'"
              role="status"
            >
              {{ scanFeedback.text }}
            </p>
          </div>

          <UiCard
            v-if="current !== null && currentState !== null"
            class="op-current"
          >
            <span class="op-location">{{ current.location || 'Geen locatie' }}</span>
            <span class="op-strong">{{ current.name }}</span>
            <span class="op-sub">{{ current.code }}{{ current.supplier_sku ? ` · leverancier ${current.supplier_sku}` : '' }}</span>
            <span class="op-sub">
              Besteld {{ quantityText(current, current.ordered) }}<template v-if="Number(current.received) > 0"> · eerder ontvangen {{ quantityText(current, current.received) }}</template>
            </span>
            <p
              class="op-scan-state"
              :class="{ 'op-scan-state--good': currentState.scanned }"
            >
              {{ currentState.scanned ? '✓ Gescand' : current.scan_codes.length === 0 ? 'Van dit artikel is geen EAN of code bekend: bevestig het aantal met OK.' : 'Scan het artikel' }}
            </p>
            <div class="op-line-actions op-quantity-row">
              <UiButton
                aria-label="Eén minder"
                @click="step(-1)"
              >
                −
              </UiButton>
              <UiField
                v-slot="{ id, describedBy, invalid }"
                :error="quantityError"
                label="Ontvangen aantal"
                :status="`van ${quantityText(current, current.open)} open`"
              >
                <UiInput
                  :id="id"
                  class="op-qty"
                  :model-value="quantityField"
                  :described-by="describedBy"
                  :invalid="invalid"
                  inputmode="decimal"
                  @update:model-value="typeQuantity"
                />
              </UiField>
              <UiButton
                aria-label="Eén meer"
                @click="step(1)"
              >
                +
              </UiButton>
            </div>
            <UiAlert
              v-if="overText"
              tone="warning"
            >
              Let op: {{ overText }} meer dan besteld.
            </UiAlert>
            <div class="op-actions-block">
              <UiButton
                variant="primary"
                :disabled="!canConfirm"
                @click="confirmLine"
              >
                OK
              </UiButton>
              <UiButton @click="skipLine">
                Niet geleverd
              </UiButton>
              <UiButton
                v-if="needsScan"
                @click="confirmWithoutScan"
              >
                Bevestig zonder scan
              </UiButton>
            </div>
          </UiCard>
          <UiAlert
            v-else
            tone="info"
          >
            {{ receivableLines(order).length > 0 ? 'Alle regels zijn behandeld. Controleer hieronder en boek de ontvangst.' : 'Deze order is helemaal ontvangen.' }}
          </UiAlert>

          <UiCard
            v-if="totals !== null && totals.open === 0"
            title="Ontvangst boeken"
          >
            <p>
              <strong>{{ totals.pieces }} stuks</strong> ontvangen{{ totals.shortPieces > 0 ? `, ${String(totals.shortPieces)} stuks moeten nog komen.` : '.' }}
            </p>
            <UiAlert
              v-if="totals.overLines > 0"
              tone="warning"
            >
              Bij {{ totals.overLines }} {{ totals.overLines === 1 ? 'regel' : 'regels' }} is meer ontvangen dan besteld ({{ totals.overPieces }} stuks extra). Controleer dat voor je boekt.
            </UiAlert>
            <UiAlert
              v-if="!finish.ok"
              tone="warning"
            >
              {{ finish.reason }}
            </UiAlert>
            <div class="op-finish">
              <UiButton
                v-if="can('magazijn.bewerken|voorraad.bewerken')"
                variant="primary"
                :busy="sending"
                :disabled="!finish.ok"
                @click="book"
              >
                Ontvangst boeken
              </UiButton>
            </div>
          </UiCard>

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
                  'op-row--ok': states[line.id] === undefined || states[line.id]?.status === 'received',
                  'op-row--missing': states[line.id]?.status === 'skipped',
                  'op-row--current': line.id === currentId,
                }"
                :disabled="states[line.id] === undefined"
                @click="openLine(line)"
              >
                <span class="op-row-mark">{{ lineMark(line) }}</span>
                <span class="op-row-main">
                  {{ line.name }}
                  <span class="op-row-sub">{{ line.location || 'geen locatie' }} · {{ line.code }}</span>
                </span>
                <span class="op-row-qty">{{ lineRight(line) }}</span>
              </button>
            </li>
          </ul>
        </template>

        <UiEditArea right="magazijn.bewerken|voorraad.bewerken">
          <OrderPhotosCard
            :order-id="order.id"
            base="receipt"
          />
        </UiEditArea>
      </div>
    </template>
  </div>
</template>
