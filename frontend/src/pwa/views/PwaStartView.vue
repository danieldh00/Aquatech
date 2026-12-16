<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { search, type SearchGroup } from '@/api/search'
import { can, moduleOn } from '@/session'

import { quickLinksFor } from '../quick-links'

/*
 * Start screen of the mobile app (Melding: TAK-0036, screen proposal 1): one search field for articles, orders,
 * customers and suppliers, and big buttons to the screens used most on the road. The ☰ menu holds everything else.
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
        <a
          v-for="entry in group.items"
          :key="entry.id"
          class="pwa-result"
          :href="appHref(entry.href)"
        >
          <span class="pwa-result-title">{{ entry.title }}</span>
          <span
            v-if="entry.subtitle"
            class="pwa-result-sub"
          >{{ entry.subtitle }}</span>
        </a>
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
  </div>
</template>

<style scoped>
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
