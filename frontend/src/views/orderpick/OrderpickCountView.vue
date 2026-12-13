<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { fetchBlindLines, fetchOpenCount, recordBlindCount, type CountLine, type OpenCount } from '@/api/blind-counts'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'

import { findLine, locationName, newClientId, nextOpenLine, summarize, totalOf, parseQuantity } from './counting-core'
import OrderpickModes from './OrderpickModes.vue'
import { signalScan, useBarcodeCamera } from './useBarcodeCamera'
import './orderpick.css'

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
const pendingKeys = new Map<string, { clientId: string; at: string }>()

/** `?locatie=` present (also empty = "Geen locatie") means one location is open. */
const location = computed<string | null>(() => (typeof route.query.locatie === 'string' ? route.query.locatie : null))
const current = computed<CountLine | null>(() => lines.value.find((line) => line.id === currentId.value) ?? null)
const progress = computed(() => summarize(lines.value))
const entered = computed(() => totalOf(loose.value, (current.value?.packagings ?? []).map((pack, index) => ({ factor: pack.factor, count: packs.value[index] ?? '' }))))

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

async function loadCount(): Promise<void> {
  loading.value = true
  try {
    count.value = await fetchOpenCount()
    loadError.value = null
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
}

async function loadLocation(place: string): Promise<void> {
  const found = count.value
  if (found === null) return
  loading.value = true
  try {
    lines.value = await fetchBlindLines(found.id, place)
    currentId.value = nextOpenLine(lines.value)?.id ?? null
    resetEntry()
    loadError.value = null
  } catch (error) {
    loadError.value = errorText(error)
    if (error instanceof ApiError && (error.status === 404 || error.code === 'closed')) await loadCount()
  } finally {
    loading.value = false
  }
  await nextTick()
  focusScan()
}

async function show(): Promise<void> {
  feedback.value = null
  saveError.value = null
  if (count.value === null) await loadCount()
  if (location.value !== null) await loadLocation(location.value)
  else await loadCount()
}

watch(() => route.query.locatie, () => { void show() })
onMounted(() => { void show() })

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

async function save(fixed: number | null): Promise<void> {
  const line = current.value
  const found = count.value
  if (line === null || found === null || saving.value) return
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
    currentId.value = nextOpenLine(lines.value, line.id)?.id ?? null
    resetEntry()
    feedback.value = null
  } catch (error) {
    saveError.value = errorText(error)
    if (error instanceof ApiError && (error.status === 404 || error.code === 'closed')) await loadCount()
  } finally {
    saving.value = false
  }
  await nextTick()
  focusScan()
}

function lineRight(line: CountLine): string {
  if (line.status === 'geteld') return `${line.counted_qty ?? ''}${line.unit === '' ? '' : ` ${line.unit}`}`
  return line.status === 'hertellen' ? 'hertellen' : ''
}

onBeforeUnmount(() => { camera.stop() })
</script>

<template>
  <OrderpickModes active="count" />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De telling kon niet worden geladen: {{ loadError }}
  </UiAlert>

  <!-- Locations of the running count -->
  <template v-if="location === null">
    <UiPageHeader
      :title="count ? `Telling ${count.number}` : 'Voorraad tellen'"
      :subtitle="count ? `Peildatum ${count.reference_date}. Kies een locatie en tel wat je daar ziet: je ziet niet hoeveel er volgens de administratie ligt.` : 'Tel de voorraad per locatie.'"
    >
      <template #actions>
        <UiButton
          :busy="loading"
          @click="loadCount()"
        >
          Vernieuwen
        </UiButton>
      </template>
    </UiPageHeader>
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
    <p class="op-back">
      <RouterLink :to="{ name: 'orderpick-count' }">
        ← Terug naar de locaties
      </RouterLink>
    </p>
    <UiPageHeader
      :title="locationName(location)"
      :subtitle="`${progress.counted} van ${progress.total} geteld${progress.recount > 0 ? ` · ${String(progress.recount)} hertellen` : ''}`"
    />
    <div class="op-stack">
      <UiCard title="Scannen">
        <form
          ref="scanField"
          class="op-scan"
          @submit.prevent="submitScan"
        >
          <UiField
            v-slot="{ id, describedBy }"
            label="Streepjescode"
            hint="Scan met de scanner of typ de code en druk op Enter."
          >
            <UiInput
              :id="id"
              v-model="scanText"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <UiButton
            type="submit"
            variant="primary"
          >
            Zoek
          </UiButton>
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
          v-if="feedback"
          class="op-scan-result"
          :class="feedback.ok ? 'op-scan-result--ok' : 'op-scan-result--wrong'"
          role="status"
        >
          {{ feedback.text }}
        </p>
      </UiCard>

      <UiCard
        v-if="current"
        class="op-current"
        title="Nu tellen"
      >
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
            v-slot="{ id, describedBy }"
            :label="`${pack.name} (${String(pack.factor)} ${current.unit})`"
          >
            <UiInput
              :id="id"
              class="op-qty"
              :model-value="packs[index] ?? ''"
              :described-by="describedBy"
              type="number"
              inputmode="numeric"
              @update:model-value="packs[index] = $event"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            :label="(current.packagings ?? []).length > 0 ? 'Losse stuks' : `Aantal${current.unit ? ` (${current.unit})` : ''}`"
          >
            <UiInput
              :id="id"
              v-model="loose"
              class="op-qty"
              :described-by="describedBy"
              type="number"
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
        <div class="op-line-actions">
          <UiButton
            variant="primary"
            :busy="saving"
            @click="save(null)"
          >
            Opslaan
          </UiButton>
          <UiButton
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

      <UiCard
        v-if="lines.length > 0"
        title="Artikelen"
      >
        <ul class="op-lines">
          <li
            v-for="line in lines"
            :key="line.id"
            class="op-line"
            :class="{
              'op-line--ok': line.status === 'geteld',
              'op-line--missing': line.status === 'hertellen',
              'op-line--current': line.id === currentId,
            }"
          >
            <button
              type="button"
              class="op-line-button"
              @click="pick(line)"
            >
              <span class="op-strong">{{ line.name }}</span>
              <span class="op-sub">{{ line.code }}{{ line.ean ? ` · ${line.ean}` : '' }}</span>
              <UiPill
                v-if="lineRight(line)"
                :tone="line.status === 'hertellen' ? 'warning' : 'success'"
              >
                {{ lineRight(line) }}
              </UiPill>
            </button>
          </li>
        </ul>
      </UiCard>
    </div>
  </template>
</template>
