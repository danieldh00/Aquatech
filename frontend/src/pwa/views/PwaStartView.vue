<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { search, type SearchGroup } from '@/api/search'
import { can, moduleOn } from '@/session'

import { fetchAttention, type AttentionItem, type AttentionOverview, type RecentItem } from '../api/attention'
import { TOPIC_LABELS } from '../conversation-text'
import { quickLinksFor } from '../quick-links'

/*
 * Start screen of the mobile app (Melding: TAK-0036, screen proposal 1): one search field for articles, orders,
 * customers and suppliers, big buttons to the screens used most on the road, "Aandacht nodig" (free time, late, not
 * confirmed) and "Recent vastgelegd". The ☰ menu holds everything else.
 */
const MIN_LENGTH = 2
const PAUSE_MS = 250

const links = computed(() => quickLinksFor(can, moduleOn))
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
    groups.value = await search(query, controller.signal)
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

/** A hit names a screen of the app (`/klanten/…`); the mobile app opens it under /app/. */
function appHref(href: string): string {
  return `/app${href}`
}

const PHOTO_LABELS: Record<string, string> = { pakbon: 'Pakbon', cmr: 'CMR', schade: 'Schade' }
const timeFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })

const purchasing = computed(() => can('pwa.inkoop') && moduleOn('voorraad'))
const overview = ref<AttentionOverview | null>(null)

/** A search hit of an article or purchase order opens in the mobile app when the role has that part; else empty. */
function pwaPath(href: string): string {
  const article = /^\/artikelen\/artikel\/([0-9a-f-]{36})$/i.exec(href)
  if (article !== null && can('pwa.artikel') && moduleOn('voorraad')) return `/artikelen/${article[1] ?? ''}`
  const order = /^\/inkooporders\/([0-9a-f-]{36})$/i.exec(href)
  if (order !== null && purchasing.value) return `/inkooporders/${order[1] ?? ''}`
  return ''
}

/** Where an attention line about a shipment leads: the shipment on the screen of the app. */
function attentionHref(item: AttentionItem): string {
  return item.shipment_id === null ? '/app/zendingen' : `/app/zendingen/${item.shipment_id}`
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

onMounted(async () => {
  if (!purchasing.value) return
  try {
    overview.value = await fetchAttention()
  } catch {
    overview.value = null
  }
})

/** A button to a screen of the mobile app itself opens without reloading: its path inside /pwa, else empty. */
function inApp(href: string): string {
  return href.startsWith('/pwa/') ? href.slice('/pwa'.length) : ''
}

onBeforeUnmount(() => {
  clearTimeout(timer)
  controller?.abort()
})
</script>

<template>
  <div class="pwa-start">
    <h1 class="hidden-label">
      Start
    </h1>
    <div
      class="pwa-search"
      role="search"
    >
      <input
        v-model="text"
        type="search"
        class="pwa-search-input"
        placeholder="Zoek artikel, order, klant, leverancier…"
        aria-label="Zoek artikel, order, klant of leverancier"
        autocomplete="off"
        spellcheck="false"
        maxlength="80"
        enterkeyhint="search"
        @input="onInput"
        @keydown.enter.prevent="run"
      >
    </div>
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
            v-if="pwaPath(entry.href)"
            class="pwa-result"
            :to="pwaPath(entry.href)"
          >
            <span class="pwa-result-title">{{ entry.title }}</span>
            <span
              v-if="entry.subtitle"
              class="pwa-result-sub"
            >{{ entry.subtitle }}</span>
          </RouterLink>
          <a
            v-else
            class="pwa-result"
            :href="appHref(entry.href)"
          >
            <span class="pwa-result-title">{{ entry.title }}</span>
            <span
              v-if="entry.subtitle"
              class="pwa-result-sub"
            >{{ entry.subtitle }}</span>
          </a>
        </template>
      </div>
    </section>
    <nav
      v-if="links.length > 0"
      class="pwa-tiles"
      aria-label="Snelknoppen"
    >
      <template
        v-for="link in links"
        :key="link.href"
      >
        <RouterLink
          v-if="inApp(link.href)"
          class="pwa-tile"
          :to="inApp(link.href)"
        >
          <strong>{{ link.label }}</strong>
          <span>{{ link.hint }}</span>
        </RouterLink>
        <a
          v-else
          class="pwa-tile"
          :href="link.href"
        >
          <strong>{{ link.label }}</strong>
          <span>{{ link.hint }}</span>
        </a>
      </template>
    </nav>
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
        <a
          v-else
          class="pwa-card"
          :class="`pwa-card--${item.kind}`"
          :href="attentionHref(item)"
        >
          <strong>{{ item.title }}</strong>
          <span>{{ item.meta }}</span>
        </a>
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
  </div>
</template>

<style scoped>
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
  gap: 16px;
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
  flex-direction: column;
  justify-content: center;
  gap: 2px;
  min-height: 72px;
  padding: 12px;
  color: var(--color-text);
  text-align: center;
  text-decoration: none;
  background: var(--color-surface);
  border: 1px solid var(--color-border-strong);
  border-radius: 10px;
}

.pwa-tile strong {
  font-size: 16px;
}

.pwa-tile span {
  font-size: 13px;
  color: var(--color-text-muted);
}

.pwa-tile:hover,
.pwa-tile:focus-visible {
  border-color: var(--color-accent);
}
</style>
