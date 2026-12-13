<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { search, type SearchGroup } from '@/api/search'

/*
 * Search field at the top of the sidebar, like the old app: types after a short pause, groups per kind, Ctrl+K or /
 * focuses it, Escape closes. Classes live in /app-shell.css.
 */
const MIN_LENGTH = 2
const PAUSE_MS = 250

const text = ref('')
const groups = ref<SearchGroup[]>([])
const open = ref(false)
const failed = ref(false)
const input = ref<HTMLInputElement | null>(null)
const root = ref<HTMLElement | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
let controller: AbortController | undefined

/** Runs the search for the current text; a newer text cancels an older request. */
async function run(): Promise<void> {
  controller?.abort()
  const query = text.value.trim()
  if (query.length < MIN_LENGTH) {
    open.value = false
    groups.value = []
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
  open.value = true
}

/** Waits for a short pause in typing before asking the server. */
function onInput(): void {
  clearTimeout(timer)
  timer = setTimeout(() => void run(), PAUSE_MS)
}

/** Ctrl+K or / (outside a field) focuses the search field. */
function onKey(event: KeyboardEvent): void {
  const target = event.target
  const typing = target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
    event.preventDefault()
    input.value?.focus()
  } else if (event.key === '/' && !typing) {
    event.preventDefault()
    input.value?.focus()
  }
}

/** Closes the results when the click is outside the field. */
function onDocumentClick(event: MouseEvent): void {
  if (root.value && event.target instanceof Node && !root.value.contains(event.target)) open.value = false
}

/** Empties the field after a hit is opened. */
function done(): void {
  open.value = false
  text.value = ''
}

onMounted(() => {
  document.addEventListener('keydown', onKey)
  document.addEventListener('click', onDocumentClick)
})
onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKey)
  document.removeEventListener('click', onDocumentClick)
  clearTimeout(timer)
  controller?.abort()
})
</script>

<template>
  <div
    ref="root"
    class="at-nav-search"
    role="search"
  >
    <svg
      class="ico"
      viewBox="0 0 24 24"
      aria-hidden="true"
      data-layout-ignore
    >
      <circle
        cx="11"
        cy="11"
        r="7"
      />
      <path d="m20 20-3.5-3.5" />
    </svg>
    <input
      ref="input"
      v-model="text"
      type="search"
      class="at-search-input"
      placeholder="Zoeken (Ctrl+K)"
      aria-label="Zoeken in klanten, offertes, werkorders, facturen en artikelen"
      autocomplete="off"
      spellcheck="false"
      maxlength="80"
      aria-controls="at-search-results"
      :aria-expanded="open"
      @input="onInput"
      @focus="open = groups.length > 0 || failed"
      @keydown.esc="open = false"
    >
    <div
      v-show="open"
      id="at-search-results"
      class="at-search-results"
    >
      <p
        v-if="failed"
        class="at-search-empty"
      >
        Zoeken lukt nu niet.
      </p>
      <p
        v-else-if="groups.length === 0"
        class="at-search-empty"
      >
        Niets gevonden.
      </p>
      <div
        v-for="group in groups"
        :key="group.key"
        class="at-search-group"
        role="group"
        :aria-label="group.title"
      >
        <div class="at-search-title">
          {{ group.title }}
        </div>
        <RouterLink
          v-for="entry in group.items"
          :key="entry.id"
          class="at-search-item"
          :to="entry.href"
          @click="done"
        >
          <span class="at-search-main">{{ entry.title }}</span>
          <span
            v-if="entry.subtitle"
            class="at-search-sub"
          >{{ entry.subtitle }}</span>
        </RouterLink>
      </div>
    </div>
  </div>
</template>
