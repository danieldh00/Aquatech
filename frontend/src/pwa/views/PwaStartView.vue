<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { search, type SearchGroup } from '@/api/search'
import NavIcon from '@/components/NavIcon.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { can, moduleOn, refreshSession, session } from '@/session'

import { fetchAttention, type AttentionOverview, type RecentItem } from '../api/attention'
import { fetchPushState } from '../api/push'
import { TOPIC_LABELS } from '../conversation-text'
import { useAppReturn } from '../in-pwa'
import { screensFor } from '../pwa-screens'
import { enablePush, pushCardLater, pushPermission, pushSupport, showPushCard } from '../push'

/*
 * Start screen of the mobile app (Melding: TAK-0036, screen proposal 1): one search field for articles and purchase
 * orders, big buttons to the screens of the app, "Aandacht nodig" (free time, late, not confirmed) and "Recent
 * vastgelegd". Only what the app itself can open is shown: no links to the pc screens of /app/.
 */
const MIN_LENGTH = 2
const PAUSE_MS = 250

const links = computed(() => screensFor(can, moduleOn).filter((screen) => screen.quick).map((screen) => (screen.to === '/aanvragen' && toAnswer.value > 0 ? { ...screen, hint: `${String(toAnswer.value)} te beantwoorden` } : screen)))
/** Aanvragen that wait for us, on both sites (Melding: TAK-0665). */
const toAnswer = computed(() => (session.user?.inquiries_shop ?? 0) + (session.user?.inquiries_service ?? 0))
useAppReturn(() => {
  // Without a connection the number simply stays.
  if (can('mobiel.klanten')) refreshSession().catch(() => undefined)
})
const text = ref('')
const groups = ref<SearchGroup[]>([])
const searched = ref(false)
const failed = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
let controller: AbortController | undefined

/** Runs the search for the current text; a newer text cancels an older request. */
async function run(): Promise<void> {
  controller?.abort()
  const query = text.value.trim()
  if (query.length < MIN_LENGTH) {
    groups.value = []
    searched.value = false
    return
  }
  controller = new AbortController()
  try {
    groups.value = (await search(query, controller.signal))
      .map((group) => ({ ...group, items: group.items.filter((entry) => pwaPath(entry.href) !== '') }))
      .filter((group) => group.items.length > 0)
    failed.value = false
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') return
    groups.value = []
    failed.value = true
  }
  searched.value = true
}

/** Waits for a short pause in typing before asking the server. */
function onInput(): void {
  clearTimeout(timer)
  timer = setTimeout(() => void run(), PAUSE_MS)
}

const PHOTO_LABELS: Record<string, string> = { pakbon: 'Pakbon', cmr: 'CMR', schade: 'Schade' }
const timeFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })

const purchasing = computed(() => can('mobiel.inkoop') && moduleOn('voorraad'))
const overview = ref<AttentionOverview | null>(null)

/** A search hit of an article or purchase order opens in the mobile app when the role has that part; else empty (the hit is left out). */
function pwaPath(href: string): string {
  const article = /^\/artikelen\/artikel\/([0-9a-f-]{36})$/i.exec(href)
  if (article !== null && can('mobiel.artikelen') && moduleOn('voorraad')) return `/artikelen/${article[1] ?? ''}`
  const order = /^\/inkooporders\/([0-9a-f-]{36})$/i.exec(href)
  if (order !== null && purchasing.value) return `/inkooporders/${order[1] ?? ''}`
  return ''
}

/** "Irriplast – "goods ready 18/12"" or "Irriplast – foto schade". */
function recentTitle(item: RecentItem): string {
  const what = item.kind === 'foto' ? `foto ${(PHOTO_LABELS[item.topic] ?? item.topic).toLowerCase()}` : `"${item.body}"`
  return `${item.supplier} – ${what}`
}

/** "Afspraak · 13 dec 14:02 · IO2026-0041 · Justin". */
function recentMeta(item: RecentItem): string {
  const topic = item.kind === 'gesprek' ? ((TOPIC_LABELS as Record<string, string>)[item.topic] ?? '') : ''
  return [topic, timeFormat.format(new Date(item.occurred_at)), item.order_number, item.by].filter((part) => part !== '').join(' · ')
}

// Asks once for notifications on this phone (Melding: TAK-0146): only while not asked yet and not put off for a week.
const pushCard = ref(moduleOn('pwa-push') && pushSupport() === 'ok' && pushPermission() === 'default' && showPushCard(window.localStorage))
const pushBusy = ref(false)

/** "Aanzetten": the browser asks the permission; the card goes either way (the answer is the browser's to keep). */
async function pushOn(): Promise<void> {
  pushBusy.value = true
  try {
    const state = await fetchPushState()
    if (state.on && state.public_key !== null) await enablePush(state.public_key)
  } catch {
    // The screen Meldingen (account popup) can try again.
  }
  pushBusy.value = false
  pushCard.value = pushPermission() === 'default'
  if (pushCard.value) pushLater()
}

function pushLater(): void {
  pushCardLater(window.localStorage)
  pushCard.value = false
}

onMounted(async () => {
  if (!purchasing.value) return
  try {
    overview.value = await fetchAttention()
  } catch {
    overview.value = null
  }
})

onBeforeUnmount(() => {
  clearTimeout(timer)
  controller?.abort()
})
</script>

<template>
  <div class="pwa-start">
    <h1
      class="hidden-label"
      data-layout-ignore
    >
      Start
    </h1>
    <!-- Reading at the top; the buttons and the search in the lower half, within thumb reach (option B). -->
    <div class="pwa-start-read">
      <UiCard
        v-if="pushCard"
        title="Meldingen op je telefoon?"
      >
        <p class="pwa-push-text">
          Krijg een melding als er een werkorder voor je is ingepland of als er iets aandacht nodig heeft. Per soort zet je
          ze aan of uit bij Meldingen (tik op je initialen).
        </p>
        <div class="pwa-push-actions">
          <UiButton
            variant="primary"
            :busy="pushBusy"
            @click="pushOn"
          >
            Aanzetten
          </UiButton>
          <UiButton
            variant="ghost"
            @click="pushLater"
          >
            Later
          </UiButton>
        </div>
      </UiCard>
      <section
        v-if="overview !== null && overview.attention.length > 0"
        class="pwa-list"
        aria-labelledby="pwa-attention"
      >
        <h2 id="pwa-attention">
          Aandacht nodig
        </h2>
        <template
          v-for="item in overview.attention"
          :key="`${item.kind}-${item.order_id ?? item.shipment_id ?? ''}`"
        >
          <RouterLink
            v-if="item.order_id !== null"
            class="pwa-card"
            :class="`pwa-card--${item.kind}`"
            :to="`/inkooporders/${item.order_id}`"
          >
            <strong>{{ item.title }}</strong>
            <span>{{ item.meta }}</span>
          </RouterLink>
          <div
            v-else
            class="pwa-card"
            :class="`pwa-card--${item.kind}`"
          >
            <strong>{{ item.title }}</strong>
            <span>{{ item.meta }}</span>
          </div>
        </template>
      </section>
      <section
        v-if="overview !== null && overview.recent.length > 0"
        class="pwa-list"
        aria-labelledby="pwa-recent"
      >
        <h2 id="pwa-recent">
          Recent vastgelegd
        </h2>
        <template
          v-for="item in overview.recent"
          :key="item.id"
        >
          <RouterLink
            v-if="item.order_id !== null"
            class="pwa-card"
            :to="`/inkooporders/${item.order_id}`"
          >
            <strong>{{ recentTitle(item) }}</strong>
            <span>{{ recentMeta(item) }}</span>
          </RouterLink>
          <div
            v-else
            class="pwa-card"
          >
            <strong>{{ recentTitle(item) }}</strong>
            <span>{{ recentMeta(item) }}</span>
          </div>
        </template>
      </section>
      <p
        v-if="overview !== null && overview.attention.length === 0 && overview.recent.length === 0"
        class="pwa-start-empty"
      >
        Niets dat aandacht nodig heeft.
      </p>
    </div>
    <div class="pwa-start-reach">
      <section
        v-if="searched || failed"
        class="pwa-results"
        aria-live="polite"
      >
        <p
          v-if="failed"
          class="pwa-empty"
        >
          Zoeken lukt nu niet.
        </p>
        <p
          v-else-if="groups.length === 0"
          class="pwa-empty"
        >
          Niets gevonden.
        </p>
        <div
          v-for="group in groups"
          :key="group.key"
          class="pwa-result-group"
        >
          <h2>{{ group.title }}</h2>
          <template
            v-for="entry in group.items"
            :key="entry.id"
          >
            <RouterLink
              class="pwa-result"
              :to="pwaPath(entry.href)"
            >
              <span class="pwa-result-title">{{ entry.title }}</span>
              <span
                v-if="entry.subtitle"
                class="pwa-result-sub"
              >{{ entry.subtitle }}</span>
            </RouterLink>
          </template>
        </div>
      </section>
      <nav
        v-if="links.length > 0"
        class="pwa-tiles"
        aria-label="Snelknoppen"
      >
        <RouterLink
          v-for="link in links"
          :key="link.to"
          class="pwa-tile"
          :to="link.to"
        >
          <NavIcon :name="link.icon" />
          <span class="pwa-tile-text">
            <strong>{{ link.label }}</strong>
            <span>{{ link.hint }}</span>
          </span>
        </RouterLink>
      </nav>
      <div
        class="pwa-search"
        role="search"
      >
        <input
          v-model="text"
          type="search"
          class="pwa-search-input"
          placeholder="Zoek artikel of inkooporder…"
          aria-label="Zoek artikel of inkooporder"
          autocomplete="off"
          spellcheck="false"
          maxlength="80"
          enterkeyhint="search"
          @input="onInput"
          @keydown.enter.prevent="run"
        >
      </div>
    </div>
  </div>
</template>

<style scoped>
.pwa-push-text {
  margin: 0 0 12px;
}

.pwa-push-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.pwa-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.pwa-list h2 {
  margin: 0;
  padding-bottom: 4px;
  font-size: 16px;
  border-bottom: 2px solid var(--color-border-strong);
}

.pwa-card {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-height: 44px;
  padding: 10px 12px;
  color: var(--color-text);
  text-decoration: none;
  background: var(--color-surface);
  border: 1px solid var(--color-border-strong);
  border-left-width: 4px;
  border-radius: 8px;
  overflow-wrap: anywhere;
}

.pwa-card span {
  font-size: 13px;
  color: var(--color-text-muted);
}

.pwa-card--free_time,
.pwa-card--late {
  border-left-color: var(--color-danger);
}

.pwa-card--not_confirmed {
  border-left-color: var(--color-warning);
}

.pwa-start {
  display: flex;
  flex-direction: column;
  flex: 1 0 auto;
  gap: 16px;

  /* Fills the space the shell leaves (flex, no calc), so the reach block sits at the bottom without overflow. */
}

.pwa-start-read {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-start-empty {
  margin: 0;
  padding: 24px 0;
  font-size: 14px;
  color: var(--color-text-muted);
  text-align: center;
}

/* Buttons and search at the bottom, after the reading part. Not sticky: with all app parts on, the block is taller than
   half a phone screen and would cover the reading part for good. */
.pwa-start-reach {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: auto;
  padding-top: 8px;
  background: var(--color-bg);
}

.pwa-search-input {
  width: 100%;
  min-height: 48px;
  padding: 0 16px;
  font: inherit;
  font-size: 16px;
  color: var(--color-text);
  background: var(--color-surface);
  border: 1px solid var(--color-border-strong);
  border-radius: 24px;
}

.pwa-results {
  max-height: 40dvh;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 12px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 8px;
}

.pwa-result-group h2 {
  margin: 0 0 4px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--color-text-muted);
}

.pwa-result {
  display: flex;
  flex-direction: column;
  min-height: 44px;
  justify-content: center;
  padding: 6px 8px;
  color: inherit;
  text-decoration: none;
  border-radius: 6px;
}

.pwa-result:hover,
.pwa-result:focus-visible {
  background: var(--color-popup-hover);
}

.pwa-result-title {
  font-weight: 600;
  overflow-wrap: anywhere;
}

.pwa-result-sub,
.pwa-empty {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.pwa-tiles {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.pwa-tile {
  display: flex;
  gap: 10px;
  align-items: center;
  min-width: 0;
  min-height: 64px;
  padding: 10px 12px;
  color: var(--color-text);
  text-align: left;
  text-decoration: none;
  background: var(--color-surface);
  border: 1px solid var(--color-border-strong);
  border-radius: 10px;
}

.pwa-tile :deep(svg) {
  flex: none;
  width: 24px;
  height: 24px;
  color: var(--at-navy);
}

.pwa-tile-text {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.pwa-tile strong {
  font-size: 15px;
  overflow-wrap: anywhere;
}

.pwa-tile-text span {
  font-size: 12px;
  color: var(--color-text-muted);
}

.pwa-tile:hover,
.pwa-tile:focus-visible {
  border-color: var(--color-accent);
}
</style>
