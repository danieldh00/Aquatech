<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { fetchBlindLines, fetchOpenCount, recordBlindCount, type CountLine, type OpenCount } from '@/api/blind-counts'
import { ApiError } from '@/api/errors'
import {
  cachedCountLines,
  cachedOpenCount,
  enqueueWork,
  isOffline,
  queuedCounts,
  rememberCountLines,
  rememberOpenCount,
} from '@/offline/orderpick-offline'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'

import { findLine, locationName, newClientId, nextOpenLine, summarize, totalOf, parseQuantity } from './counting-core'
import OrderpickModes from './OrderpickModes.vue'
import { queueState, refreshQueue, userId } from './useOrderpickQueue'
import { signalScan, useBarcodeCamera } from './useBarcodeCamera'
import { inPwa } from '@/pwa/in-pwa'

import OrderpickHead from './OrderpickHead.vue'
import { can } from '@/session'
import { inputToInt, readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'
import './orderpick.css'
import { shortDay } from '@/utils/day'

/**
 * Blind counting (ADR 0030, as in the old orderpick app): choose a location of the running count, scan or tap an
 * article, fill in what you see (loose pieces and packagings) and save. The screen never knows an expected quantity or a
 * price. Every entry has its own key, so a repeated tap or send never counts twice; an article may be counted again (the
 * last count counts).
 */

const route = useRoute()

const count = ref<OpenCount | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const lines = ref<CountLine[]>([])
const currentId = ref<string | null>(null)
const loose = ref('')
const packs = ref<string[]>([])
const saving = ref(false)
const saveError = ref<string | null>(null)
const scanText = ref('')
const feedback = ref<{ ok: boolean; text: string } | null>(null)
const scanField = ref<HTMLElement | null>(null)
const offlineSince = ref<string | null>(null)
const pendingKeys = new Map<string, { clientId: string; at: string }>()

/** `?locatie=` present (also empty = "Geen locatie") means one location is open. */
const location = computed<string | null>(() => (typeof route.query.locatie === 'string' ? route.query.locatie : null))
const current = computed<CountLine | null>(() => lines.value.find((line) => line.id === currentId.value) ?? null)
const progress = computed(() => summarize(lines.value))
const entered = computed(() => totalOf(loose.value, (current.value?.packagings ?? []).map((pack, index) => ({ factor: pack.factor, count: packs.value[index] ?? '' }))))

/** The message at a field with text that is not a number; packagings are whole numbers. */
const looseError = computed(() => (readNumber(loose.value) === undefined ? UNREADABLE_NUMBER : undefined))
const packErrors = computed(() => packs.value.map((text) => (inputToInt(text) === undefined ? 'Vul een heel aantal in.' : undefined)))

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

/** Keeps every location of the count for counting without a connection (a hall without reception); silent. */
async function prefetchLocations(found: OpenCount): Promise<void> {
  for (const entry of found.locations) {
    try {
      rememberCountLines(userId(), found.id, entry.location, await fetchBlindLines(found.id, entry.location))
    } catch {
      return
    }
  }
}

async function loadCount(): Promise<void> {
  loading.value = true
  try {
    count.value = await fetchOpenCount()
    loadError.value = null
    offlineSince.value = null
    if (userId() !== '') {
      rememberOpenCount(userId(), count.value)
      if (count.value !== null) void prefetchLocations(count.value)
    }
  } catch (error) {
    const cached = userId() === '' ? null : cachedOpenCount(userId())
    if (isOffline(error) && cached !== null) {
      count.value = cached.value
      offlineSince.value = cached.at
      loadError.value = null
    } else {
      loadError.value = errorText(error)
    }
  } finally {
    loading.value = false
  }
}

/** The lines as the screen shows them: a count that waits to be sent already counts as counted. */
function withQueued(found: CountLine[], countId: string): CountLine[] {
  const waiting = userId() === '' ? new Map<string, string>() : queuedCounts(userId(), countId)
  return found.map((line) => (waiting.has(line.id) ? { ...line, status: 'geteld', counted_qty: waiting.get(line.id) ?? null } : line))
}

/** Only the answer for the screen that is open now counts: a slow answer for another location is thrown away. */
let lastShow = 0

async function loadLocation(place: string, turn: number): Promise<void> {
  const found = count.value
  if (found === null || turn !== lastShow) return
  loading.value = true
  try {
    const fetched = await fetchBlindLines(found.id, place)
    if (userId() !== '') rememberCountLines(userId(), found.id, place, fetched)
    if (turn !== lastShow) return
    lines.value = withQueued(fetched, found.id)
    currentId.value = nextOpenLine(lines.value)?.id ?? null
    resetEntry()
    loadError.value = null
  } catch (error) {
    if (turn !== lastShow) return
    const cached = userId() === '' ? null : cachedCountLines(userId(), found.id, place)
    if (isOffline(error) && cached !== null) {
      lines.value = withQueued(cached.value, found.id)
      currentId.value = nextOpenLine(lines.value)?.id ?? null
      offlineSince.value = cached.at
      resetEntry()
      loadError.value = null
    } else {
      loadError.value = errorText(error)
      if (error instanceof ApiError && (error.status === 404 || error.code === 'closed')) await loadCount()
    }
  } finally {
    if (turn === lastShow) loading.value = false
  }
  await nextTick()
  focusScan()
}

/** Counts from the queue were sent: load the state again, but leave the article and quantity the counter is busy with. */
async function refreshAfterSending(): Promise<void> {
  const place = location.value
  const found = count.value
  if (place === null || found === null) {
    await show()
    return
  }
  try {
    let before: CountLine[]
    let fetched: CountLine[]
    // A count saved while the list was on its way is not in it yet: then the list is asked again.
    do {
      before = lines.value
      fetched = await fetchBlindLines(found.id, place)
      if (location.value !== place) return
    } while (lines.value !== before)
    rememberCountLines(userId(), found.id, place, fetched)
    lines.value = withQueued(fetched, found.id)
    offlineSince.value = null
  } catch {
    // The list on the screen stays; the next save or the list of locations shows what is wrong.
  }
}

async function show(): Promise<void> {
  const turn = ++lastShow
  feedback.value = null
  saveError.value = null
  if (location.value === null) {
    await loadCount()
    return
  }
  if (count.value === null) await loadCount()
  await loadLocation(location.value, turn)
}

watch(() => route.query.locatie, () => { void show() })
watch(() => queueState.tick, () => { void refreshAfterSending() })
/** In the mobile app: the count refreshes itself on return to the foreground instead of a Vernieuwen button. */
const appPage = inPwa()

/** Back in the foreground on the list of locations: load the count again (not while counting a location). */
function onVisible(): void {
  if (appPage && document.visibilityState === 'visible' && location.value === null) void loadCount()
}

onMounted(() => {
  void show()
  document.addEventListener('visibilitychange', onVisible)
})
onBeforeUnmount(() => { document.removeEventListener('visibilitychange', onVisible) })

function resetEntry(): void {
  loose.value = ''
  packs.value = []
}

function focusScan(): void {
  if (typeof window.matchMedia === 'function' && window.matchMedia('(pointer: fine)').matches) scanField.value?.querySelector('input')?.focus()
}

function pick(line: CountLine): void {
  currentId.value = line.id
  feedback.value = null
  saveError.value = null
  resetEntry()
}

function handleScan(raw: string): void {
  const code = raw.trim()
  if (code === '') return
  const line = findLine(lines.value, code)
  if (line === null) {
    feedback.value = { ok: false, text: `Deze code hoort niet bij deze locatie (${code}).` }
    signalScan(false)
    return
  }
  pick(line)
  feedback.value = { ok: true, text: `Gescand: ${line.name}` }
  signalScan(true)
}

function submitScan(): void {
  handleScan(scanText.value)
  scanText.value = ''
}

const camera = useBarcodeCamera(handleScan)

/** After saving: on to the next article, unless the counter chose another one meanwhile and is typing there. */
function moveOn(savedId: string): void {
  if (currentId.value !== savedId) return
  currentId.value = nextOpenLine(lines.value, savedId)?.id ?? null
  resetEntry()
  feedback.value = null
  void nextTick(focusScan)
}

async function save(fixed: number | null): Promise<void> {
  const line = current.value
  const found = count.value
  if (line === null || found === null || saving.value) return
  if (fixed === null && (looseError.value !== undefined || packErrors.value.some((error) => error !== undefined))) return
  const quantity = fixed ?? (line.packagings !== undefined && line.packagings.length > 0 ? entered.value : parseQuantity(loose.value))
  if (quantity === null) {
    saveError.value = 'Vul het getelde aantal in (0 of meer).'
    return
  }
  const key = `${line.id}:${String(quantity)}`
  const pending = pendingKeys.get(key) ?? { clientId: newClientId(), at: new Date().toISOString() }
  pendingKeys.set(key, pending)
  saving.value = true
  saveError.value = null
  try {
    const saved = await recordBlindCount(found.id, line.id, String(quantity), pending.clientId, pending.at)
    pendingKeys.delete(key)
    lines.value = lines.value.map((entry) => (entry.id === line.id ? { ...saved, packagings: entry.packagings } : entry))
    signalScan(true)
    moveOn(line.id)
  } catch (error) {
    if (isOffline(error) && userId() !== '') {
      // No connection: the count waits in the queue (with its own key) and the line counts as counted for now.
      enqueueWork(userId(), { kind: 'count', clientId: pending.clientId, countId: found.id, lineId: line.id, lineName: line.name, quantity: String(quantity), countedAt: pending.at, queuedAt: new Date().toISOString() })
      refreshQueue()
      pendingKeys.delete(key)
      lines.value = lines.value.map((entry) => (entry.id === line.id ? { ...entry, status: 'geteld', counted_qty: String(quantity) } : entry))
      moveOn(line.id)
    } else {
      saveError.value = currentId.value === line.id ? errorText(error) : `${line.name} is niet opgeslagen: ${errorText(error)}`
      if (error instanceof ApiError && (error.status === 404 || error.code === 'closed')) await loadCount()
    }
  } finally {
    saving.value = false
  }
}

function lineRight(line: CountLine): string {
  if (line.status === 'geteld') return `${line.counted_qty ?? ''}${line.unit === '' ? '' : ` ${line.unit}`}`
  return line.status === 'hertellen' ? 'hertellen' : ''
}

onBeforeUnmount(() => { camera.stop() })
</script>

<template>
  <div class="op">
    <OrderpickModes
      v-if="location === null"
      active="count"
    />

    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De telling kon niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiAlert
      v-if="offlineSince"
      tone="warning"
    >
      Geen verbinding: dit is de telling van {{ new Date(offlineSince).toLocaleString('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' }) }}. Tel gewoon door; wat je invult wordt verstuurd zodra er weer verbinding is.
    </UiAlert>

    <!-- Locations of the running count -->
    <template v-if="location === null">
      <div class="op-head">
        <h1>{{ count ? `Telling ${count.number}` : 'Voorraad tellen' }}</h1>
        <!-- The app refreshes by itself on return to the foreground; only the pc keeps the button. -->
        <UiButton
          v-if="!appPage"
          :busy="loading"
          @click="loadCount()"
        >
          Vernieuwen
        </UiButton>
      </div>
      <p class="op-sub op-note">
        {{ count ? `Peildatum ${shortDay(count.reference_date)}. Kies een locatie en tel wat je daar ziet: je ziet niet hoeveel er volgens de administratie ligt.` : 'Tel de voorraad per locatie.' }}
      </p>
      <UiCard>
        <UiEmpty v-if="!loading && count === null && !loadError">
          Er loopt nu geen voorraadtelling. Een beheerder start die in Artikelen.
        </UiEmpty>
        <ul
          v-else-if="count"
          class="op-orders"
        >
          <li
            v-for="entry in count.locations"
            :key="entry.location"
          >
            <RouterLink
              class="op-order"
              :to="{ name: 'orderpick-count', query: { locatie: entry.location } }"
            >
              <span>
                <span class="op-strong">{{ locationName(entry.location) }}</span>
                <span class="op-sub">{{ entry.lines }} {{ entry.lines === 1 ? 'artikel' : 'artikelen' }}</span>
              </span>
              <span>
                <UiPill
                  v-if="entry.open === 0"
                  tone="success"
                >Klaar</UiPill>
                <UiPill
                  v-else
                  tone="info"
                >{{ entry.lines - entry.open }} van {{ entry.lines }} geteld</UiPill>
                <UiPill
                  v-if="entry.recount > 0"
                  tone="warning"
                >{{ entry.recount }} hertellen</UiPill>
              </span>
            </RouterLink>
          </li>
        </ul>
      </UiCard>
    </template>

    <!-- One location -->
    <template v-else>
      <OrderpickHead
        :title="locationName(location)"
        :back-to="{ name: 'orderpick-count' }"
        back-label="← Locaties"
        :note="`${progress.counted} van ${progress.total} geteld${progress.recount > 0 ? ` · ${String(progress.recount)} hertellen` : ''}`"
      />
      <div class="op-stack">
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
          <p
            v-if="camera.error.value"
            class="op-scan-result op-scan-result--wrong"
            role="alert"
          >
            {{ camera.error.value }}
          </p>
          <p
            v-if="feedback"
            class="op-scan-result"
            :class="feedback.ok ? 'op-scan-result--ok' : 'op-scan-result--wrong'"
            role="status"
          >
            {{ feedback.text }}
          </p>
        </div>

        <UiCard
          v-if="current"
          class="op-current"
        >
          <span class="op-location">{{ locationName(location) }}</span>
          <span class="op-strong">{{ current.name }}</span>
          <span class="op-sub">{{ current.code }}{{ current.ean ? ` · ${current.ean}` : '' }}</span>
          <p
            class="op-scan-state"
            :class="{ 'op-scan-state--good': current.status === 'geteld' }"
          >
            {{ current.status === 'hertellen' ? 'Tel dit artikel opnieuw' : current.status === 'geteld' ? `✓ Geteld: ${current.counted_qty ?? ''} ${current.unit}. Je kunt het opnieuw invullen.` : 'Tel het artikel en vul het aantal in' }}
          </p>
          <UiAlert
            v-if="saveError"
            tone="error"
          >
            {{ saveError }}
          </UiAlert>
          <div class="op-line-actions">
            <UiField
              v-for="(pack, index) in current.packagings ?? []"
              :key="pack.name"
              v-slot="{ id, describedBy, invalid }"
              :label="`${pack.name} (${String(pack.factor)} ${current.unit})`"
              :error="packErrors[index]"
            >
              <UiInput
                :id="id"
                class="op-qty"
                :model-value="packs[index] ?? ''"
                :described-by="describedBy"
                :invalid="invalid"
                inputmode="numeric"
                @update:model-value="packs[index] = $event"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              :error="looseError"
              :label="(current.packagings ?? []).length > 0 ? 'Losse stuks' : `Aantal${current.unit ? ` (${current.unit})` : ''}`"
            >
              <UiInput
                :id="id"
                v-model="loose"
                class="op-qty"
                :described-by="describedBy"
                :invalid="invalid"
                inputmode="decimal"
                @keydown.enter.prevent="save(null)"
              />
            </UiField>
          </div>
          <p
            v-if="(current.packagings ?? []).length > 0 && entered !== null"
            class="op-sub"
          >
            Totaal: {{ entered }}{{ current.unit ? ` ${current.unit}` : '' }}
          </p>
          <div class="op-actions-block">
            <UiButton
              v-if="can('magazijn.bewerken|voorraad.bewerken')"
              variant="primary"
              :busy="saving"
              @click="save(null)"
            >
              Opslaan
            </UiButton>
            <UiButton
              v-if="can('magazijn.bewerken|voorraad.bewerken')"
              :disabled="saving"
              @click="save(0)"
            >
              Niets aanwezig (0)
            </UiButton>
          </div>
        </UiCard>
        <UiAlert
          v-else-if="!loading"
          tone="info"
        >
          {{ lines.length > 0 ? 'Alles op deze locatie is geteld. Kies een andere locatie of tik een artikel hieronder aan om opnieuw te tellen.' : 'Er staan geen artikelen op deze locatie.' }}
        </UiAlert>

        <template v-if="lines.length > 0">
          <h2 class="op-section">
            Alle artikelen op deze locatie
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
                  'op-row--ok': line.status === 'geteld',
                  'op-row--missing': line.status === 'hertellen',
                  'op-row--current': line.id === currentId,
                }"
                @click="pick(line)"
              >
                <span class="op-row-mark">{{ line.status === 'geteld' ? '✓' : line.status === 'hertellen' ? '↻' : '○' }}</span>
                <span class="op-row-main">
                  {{ line.name }}
                  <span class="op-row-sub">{{ line.code }}{{ line.ean ? ` · ${line.ean}` : '' }}</span>
                </span>
                <span class="op-row-qty">{{ lineRight(line) }}</span>
              </button>
            </li>
          </ul>
        </template>
      </div>
    </template>
  </div>
</template>
