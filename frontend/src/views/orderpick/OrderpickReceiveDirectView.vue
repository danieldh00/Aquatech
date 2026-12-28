<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  bookedEarlier,
  createDirectReceipt,
  fetchDirectSuppliers,
  lookupDirectArticle,
  type DirectArticle,
  type DirectSupplier,
  type ReadyOrder,
} from '@/api/receipts'
import ReadyOrders from '@/components/stock/ReadyOrders.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

import OrderpickModes from './OrderpickModes.vue'
import { signalScan, useBarcodeCamera } from './useBarcodeCamera'
import { can } from '@/session'
import { round3 } from './receiving-core'
import { inputToPositiveQuantity, quantityToInput } from '@/utils/quantity'
import './orderpick.css'

/**
 * Goods receipt without a purchase order (TAK-0093): choose the supplier, scan or type the articles with a quantity and
 * book them in one go. No price is shown or asked; freight is added later on the slip under Inkoop.
 */

interface Row {
  article: DirectArticle
  quantity: string
}

const suppliers = ref<DirectSupplier[]>([])
const supplierId = ref('')
const reference = ref('')
const rows = ref<Row[]>([])
const scanText = ref('')
const feedback = ref<{ ok: boolean; text: string } | null>(null)
const error = ref<string | null>(null)
const done = ref<string | null>(null)
const ready = ref<ReadyOrder[]>([])
const busy = ref(false)
/** One key per receipt: a retry or a double tap returns the first answer instead of booking again. */
let attemptKey = crypto.randomUUID()

const options = computed(() => [{ value: '', label: 'Kies een leverancier…' }, ...suppliers.value.map((supplier) => ({ value: supplier.id, label: supplier.name }))])
const canBook = computed(() => supplierId.value !== '' && rows.value.length > 0 && rows.value.every((row) => inputToPositiveQuantity(row.quantity) !== undefined))

function errorText(failure: unknown): string {
  return failure instanceof ApiError ? failure.userMessage : 'Onbekende fout'
}

async function scan(raw: string): Promise<void> {
  const code = raw.trim()
  if (code === '') return
  try {
    const article = await lookupDirectArticle(code)
    if (article === null) {
      feedback.value = { ok: false, text: `Onbekend artikel: ${code}` }
      signalScan(false)
      return
    }
    signalScan(true)
    const existing = rows.value.find((row) => row.article.id === article.id)
    if (existing === undefined) rows.value.push({ article, quantity: '1' })
    else existing.quantity = quantityToInput(String(Number(inputToPositiveQuantity(existing.quantity) ?? 0) + 1))
    feedback.value = { ok: true, text: `${article.code} · ${article.name}` }
  } catch (failure) {
    feedback.value = { ok: false, text: errorText(failure) }
  }
}

function submitScan(): void {
  const value = scanText.value
  scanText.value = ''
  void scan(value)
}

const camera = useBarcodeCamera((code) => { void scan(code) })

/** Takes what was booked off the list: goods scanned while the answer was on its way stay, to be booked next. */
function takeOff(lines: { article_id: string; quantity: string }[]): void {
  const booked = new Map(lines.map((line) => [line.article_id, Number(line.quantity)]))
  rows.value = rows.value.flatMap((row) => {
    const typed = inputToPositiveQuantity(row.quantity)
    const quantity = booked.get(row.article.id)
    if (quantity === undefined || typed === undefined) return quantity === undefined ? [row] : []
    const left = round3(Number(typed) - quantity)
    return left > 0 ? [{ ...row, quantity: quantityToInput(String(left)) }] : []
  })
}

async function book(): Promise<void> {
  const lines = rows.value.map((row) => ({ article_id: row.article.id, quantity: inputToPositiveQuantity(row.quantity) ?? '0' }))
  const sentReference = reference.value
  busy.value = true
  error.value = null
  done.value = null
  ready.value = []
  try {
    const result = await createDirectReceipt({
      supplier_id: supplierId.value,
      supplier_reference: sentReference,
      lines,
    }, attemptKey)
    attemptKey = crypto.randomUUID()
    done.value = `Ontvangen als ${result.number}: ${String(result.lines)} regels, ${result.pieces} stuks.`
    ready.value = result.ready_orders ?? []
    takeOff(lines)
    if (reference.value === sentReference) reference.value = ''
  } catch (failure) {
    const earlier = bookedEarlier(failure)
    if (earlier === null) {
      error.value = errorText(failure)
      return
    }
    // The answer of the earlier attempt got lost, but it was booked: only what came after it is still to be booked.
    attemptKey = crypto.randomUUID()
    takeOff(earlier.lines)
    done.value = `${errorText(failure)} ${rows.value.length === 0 ? 'Er is niets meer te boeken.' : 'Hieronder staat wat je daarna hebt toegevoegd: controleer het en boek het apart.'}`
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  try {
    suppliers.value = await fetchDirectSuppliers()
  } catch (failure) {
    error.value = errorText(failure)
  }
})
</script>

<template>
  <div class="op">
    <OrderpickModes active="receive" />
    <div class="op-head">
      <h1>Ontvangen zonder inkooporder</h1>
      <RouterLink
        class="op-link"
        :to="{ name: 'orderpick-receive' }"
      >
        Terug naar inkooporders
      </RouterLink>
    </div>
    <div class="op-stack">
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <UiAlert
        v-if="done"
        tone="success"
      >
        {{ done }}
      </UiAlert>
      <ReadyOrders :orders="ready" />
      <UiCard>
        <div class="op-stack">
          <UiSelect
            v-model="supplierId"
            :options="options"
            aria-label="Leverancier"
          />
          <UiInput
            v-model="reference"
            placeholder="Pakbon of referentie van de leverancier (optioneel)"
            aria-label="Referentie"
            autocomplete="off"
          />
        </div>
      </UiCard>
      <div class="op-scanbox">
        <form
          class="op-scan"
          @submit.prevent="submitScan"
        >
          <UiInput
            v-model="scanText"
            class="op-scaninput"
            placeholder="Scan of typ een artikel"
            aria-label="Scan artikel"
            autocomplete="off"
            enterkeyhint="go"
          />
          <UiButton
            v-if="camera.supported"
            type="button"
            @click="camera.on.value ? camera.stop() : camera.start()"
          >
            {{ camera.on.value ? 'Camera uit' : 'Camera' }}
          </UiButton>
        </form>
        <p
          v-if="feedback"
          class="op-scan-result"
          :class="feedback.ok ? 'op-scan-result--ok' : 'op-scan-result--wrong'"
          role="status"
        >
          {{ feedback.text }}
        </p>
        <p
          v-if="camera.error.value"
          class="op-scan-result op-scan-result--wrong"
          role="alert"
        >
          {{ camera.error.value }}
        </p>
        <div
          v-if="camera.on.value"
          class="op-camera"
        >
          <video
            :ref="(element) => { camera.video.value = element as HTMLVideoElement | null }"
            class="op-video"
            playsinline
            muted
          />
        </div>
      </div>
      <UiCard v-if="rows.length > 0">
        <ul class="op-lines">
          <li
            v-for="row in rows"
            :key="row.article.id"
            class="op-row op-row--entry"
          >
            <span class="op-row-main">
              {{ row.article.name }}
              <span class="op-row-sub">{{ row.article.code }} · {{ row.article.unit }}</span>
            </span>
            <UiInput
              v-model="row.quantity"
              class="op-qty"
              inputmode="decimal"
              :aria-label="`Aantal ${row.article.code}`"
              autocomplete="off"
            />
            <UiButton
              variant="ghost"
              :aria-label="`Weg: ${row.article.code}`"
              @click="rows = rows.filter((other) => other !== row)"
            >
              Weg
            </UiButton>
          </li>
        </ul>
      </UiCard>
      <UiButton
        v-if="can('magazijn.bewerken|voorraad.bewerken')"
        variant="primary"
        :busy="busy"
        :disabled="!canBook"
        @click="book()"
      >
        Ontvangst boeken
      </UiButton>
    </div>
  </div>
</template>
