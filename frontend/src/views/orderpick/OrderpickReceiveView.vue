<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchReceipts, lookupReceipt, type ReceiptSummary } from '@/api/receipts'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'

import { AUTO_REFRESH_MS, inPwa, usePwaActions } from '@/pwa/in-pwa'

import OrderpickModes from './OrderpickModes.vue'
import { signalScan, useBarcodeCamera } from './useBarcodeCamera'
import './orderpick.css'

/**
 * Goods receipt, step 1 (ADR 0141): the ordered purchase orders, earliest expected first. A scan (hand scanner with
 * Enter, or the camera) of an order number or supplier reference opens that order; a scan of an article shows the
 * orders it is still open on (one order opens at once, with that article already scanned).
 */

const router = useRouter()
const route = useRoute()
/** Receiving without a purchase order is the same screen with `?zonder=1` (keeps the main bundle small). */
const direct = computed(() => route.query.zonder === '1')
const DirectView = defineAsyncComponent(() => import('./OrderpickReceiveDirectView.vue'))
const orders = ref<ReceiptSummary[]>([])
const note = ref('')
const loading = ref(true)
const loadError = ref<string | null>(null)
const lookupText = ref('')
const lookupFeedback = ref<{ ok: boolean; text: string } | null>(null)

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

async function load(): Promise<void> {
  loading.value = true
  try {
    orders.value = await fetchReceipts()
    note.value = ''
    loadError.value = null
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
}

async function lookup(raw: string): Promise<void> {
  const code = raw.trim()
  if (code === '') return
  try {
    const found = await lookupReceipt(code)
    if (found.orders.length === 0) {
      lookupFeedback.value = { ok: false, text: `Geen open inkooporder gevonden voor ${code}.` }
      signalScan(false)
      return
    }
    signalScan(true)
    lookupFeedback.value = null
    const [only] = found.orders
    if (found.orders.length === 1 && only !== undefined) {
      await router.push({ name: 'orderpick-receive-order', params: { id: only.id }, query: found.kind === 'article' ? { scan: code } : {} })
      return
    }
    orders.value = found.orders
    note.value = found.kind === 'article' ? `${String(found.orders.length)} orders met dit artikel. Kies de order van de levering.` : `${String(found.orders.length)} orders gevonden.`
  } catch (error) {
    lookupFeedback.value = { ok: false, text: errorText(error) }
  }
}

function submitLookup(): void {
  const value = lookupText.value
  lookupText.value = ''
  void lookup(value)
}

const camera = useBarcodeCamera((code) => { void lookup(code) })

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium' })

function expected(date: string | null): string {
  return date === null ? '' : dateFormat.format(new Date(`${date}T12:00:00`))
}

/** Whether the list is a scan result (orders with the scanned article), which a refresh must not replace. */
function showsScanResult(): boolean {
  return note.value !== ''
}

/**
 * Refreshes the list in the background: no busy state, and not while a scan result (a narrowed list with its note) is
 * shown or a code is being typed, so the order someone is about to tap stays where it is.
 */
async function refreshQuietly(): Promise<void> {
  if (document.visibilityState !== 'visible' || showsScanResult() || lookupText.value !== '') return
  try {
    const fresh = await fetchReceipts()
    if (!showsScanResult()) orders.value = fresh
  } catch {
    // Keep the list on screen; the next round tries again.
  }
}

function onVisible(): void {
  void refreshQuietly()
}

/** In the mobile app: the page, which refreshes itself every minute and on return to the foreground. */
const appPage = inPwa()
let refreshTimer: number | undefined

usePwaActions(() => appPage && !direct.value
  ? [{ label: 'Ontvangen zonder inkooporder', primary: true, to: { name: 'orderpick-receive', query: { zonder: '1' } } }]
  : [])

onMounted(() => {
  void load()
  document.addEventListener('visibilitychange', onVisible)
  if (appPage) refreshTimer = window.setInterval(() => { void refreshQuietly() }, AUTO_REFRESH_MS)
})
onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', onVisible)
  window.clearInterval(refreshTimer)
})
</script>

<template>
  <DirectView v-if="direct" />
  <div
    v-else
    class="op"
  >
    <OrderpickModes active="receive" />
    <div class="op-head">
      <h1>Goederen ontvangen</h1>
      <div class="op-links">
        <!-- In the mobile app this is a button in the bar above the tab bar (thumb reach, usePwaActions). -->
        <RouterLink
          v-if="!appPage"
          class="op-link"
          :to="{ name: 'orderpick-receive', query: { zonder: '1' } }"
        >
          Ontvangen zonder inkooporder
        </RouterLink>
        <!-- The app refreshes the list by itself; only the pc keeps the button. -->
        <UiButton
          v-if="!appPage"
          :busy="loading"
          @click="load()"
        >
          Vernieuwen
        </UiButton>
      </div>
    </div>

    <div
      class="op-stack"
      :aria-busy="loading ? 'true' : 'false'"
    >
      <div class="op-scanbox">
        <form
          class="op-scan"
          @submit.prevent="submitLookup"
        >
          <UiInput
            v-model="lookupText"
            class="op-scaninput"
            placeholder="Scan het ordernummer of een artikel"
            aria-label="Scan of zoek"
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
          v-if="lookupFeedback"
          class="op-scan-result"
          :class="lookupFeedback.ok ? 'op-scan-result--ok' : 'op-scan-result--wrong'"
          role="status"
        >
          {{ lookupFeedback.text }}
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
        <UiAlert
          v-if="camera.error.value"
          tone="error"
        >
          {{ camera.error.value }}
        </UiAlert>
      </div>

      <UiAlert
        v-if="loadError"
        tone="error"
      >
        De inkooporders konden niet worden geladen: {{ loadError }}
      </UiAlert>
      <p
        v-if="note"
        class="op-sub"
      >
        {{ note }}
      </p>

      <UiCard>
        <UiEmpty v-if="!loading && orders.length === 0 && !loadError">
          Er zijn geen bestelde inkooporders om te ontvangen.
        </UiEmpty>
        <ul
          v-else
          class="op-orders"
        >
          <li
            v-for="order in orders"
            :key="order.id"
          >
            <RouterLink
              class="op-order"
              :to="{ name: 'orderpick-receive-order', params: { id: order.id } }"
            >
              <span>
                <span class="op-strong">{{ order.number }}</span>
                <span class="op-sub">
                  {{ order.supplier_name }}{{ order.supplier_reference ? ` · ${order.supplier_reference}` : '' }}{{ order.expected_on ? ` · verwacht ${expected(order.expected_on)}` : '' }}
                </span>
                <span class="op-sub">{{ order.line_count }} {{ order.line_count === 1 ? 'regel' : 'regels' }} · {{ order.open_quantity }} te ontvangen</span>
              </span>
              <UiPill
                v-if="order.partial"
                tone="info"
              >
                Deels ontvangen
              </UiPill>
            </RouterLink>
          </li>
        </ul>
      </UiCard>
    </div>
  </div>
</template>
