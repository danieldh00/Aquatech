<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { fetchArticles, type ArticleSummary } from '@/api/articles'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { can, moduleOn } from '@/session'
import { formatQuantity } from '@/utils/quantity'
import { signalScan, useBarcodeCamera } from '@/views/orderpick/useBarcodeCamera'

import { usePwaActions } from '../in-pwa'
import { screenAllowed } from '../pwa-screens'

/*
 * Voorraadcheck in the mobile app (Melding: TAK-0036): scan a barcode with the camera (or a hand scanner) or type a
 * code or name, and see stock, available and location at once. One hit on a scan opens the article screen straight
 * away. Uses the article list of the API, which also finds EAN codes and old numbers.
 */
const PAUSE_MS = 300
const router = useRouter()
const allowed = computed(() => screenAllowed('/voorraad', can, moduleOn))
const text = ref('')
const articles = ref<ArticleSummary[]>([])
const searched = ref(false)
const failure = ref('')
let timer: ReturnType<typeof setTimeout> | undefined

/** Searches; after a scan a single hit opens the article. */
async function run(scanned = false): Promise<void> {
  clearTimeout(timer)
  const query = text.value.trim()
  if (query.length < 2) {
    articles.value = []
    searched.value = false
    return
  }
  try {
    articles.value = (await fetchArticles({ search: query, perPage: 20 })).data.filter((article) => !article.is_group)
    failure.value = ''
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Zoeken is niet gelukt.'
    articles.value = []
  }
  searched.value = true
  if (scanned) signalScan(articles.value.length > 0)
  const only = articles.value[0]
  if (scanned && articles.value.length === 1 && only !== undefined) void router.push(`/artikelen/${only.id}`)
}

function onInput(): void {
  clearTimeout(timer)
  timer = setTimeout(() => void run(), PAUSE_MS)
}

const camera = useBarcodeCamera((code) => {
  text.value = code
  camera.stop()
  void run(true)
})

usePwaActions(() => (camera.supported
  ? [{ label: camera.on.value ? 'Camera uit' : 'Scannen', primary: true, run: () => { if (camera.on.value) camera.stop(); else void camera.start() } }]
  : []))

onBeforeUnmount(() => { clearTimeout(timer) })
</script>

<template>
  <div class="pwa-page">
    <h1 class="pwa-title">
      Voorraad
    </h1>
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot de voorraad in de mobiele app.
    </UiAlert>
    <template v-else>
      <form
        role="search"
        @submit.prevent="run(true)"
      >
        <input
          v-model="text"
          class="pwa-search-field"
          type="search"
          inputmode="search"
          enterkeyhint="search"
          placeholder="Scan of typ code, EAN of naam"
          aria-label="Artikel zoeken"
          autocomplete="off"
          @input="onInput"
        >
      </form>
      <video
        v-if="camera.on.value"
        :ref="(element) => { camera.video.value = element as HTMLVideoElement | null }"
        class="pwa-video"
        muted
        playsinline
      />
      <p
        v-if="camera.error.value"
        class="pwa-muted"
        role="alert"
      >
        {{ camera.error.value }}
      </p>
      <UiAlert
        v-if="camera.error.value"
        tone="warning"
      >
        {{ camera.error.value }}
      </UiAlert>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <UiCard v-else-if="searched && articles.length === 0">
        <UiEmpty>Geen artikel gevonden voor "{{ text }}".</UiEmpty>
      </UiCard>
      <ul
        v-else-if="articles.length > 0"
        class="pwa-items"
      >
        <li
          v-for="article in articles"
          :key="article.id"
        >
          <RouterLink
            class="pwa-item"
            :to="`/artikelen/${article.id}`"
          >
            <span class="pwa-item-main">
              <strong>{{ article.name }}</strong>
              <span class="pwa-muted">{{ article.code }}<template v-if="article.stock?.location"> · {{ article.stock.location }}</template></span>
            </span>
            <span
              v-if="article.stock"
              class="pwa-item-side"
            >
              <UiPill :tone="article.stock.below_minimum ? 'warning' : 'success'">{{ formatQuantity(article.stock.on_hand) }} {{ article.unit }}</UiPill>
              <span class="pwa-muted">vrij {{ formatQuantity(article.stock.available) }}</span>
            </span>
            <span
              v-else
              class="pwa-item-side pwa-muted"
            >Geen voorraad bijgehouden</span>
          </RouterLink>
        </li>
      </ul>
      <p
        v-else-if="!camera.supported"
        class="pwa-muted"
      >
        Scannen met de camera kan in deze browser niet; een handscanner of typen werkt wel.
      </p>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.pwa-search-field {
  width: 100%;
  min-height: 48px;
  padding: 0 14px;
  font: inherit;
  font-size: 16px;
  color: var(--color-text);
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 24px;
}

.pwa-video {
  width: 100%;
  max-height: 40vh;
  object-fit: cover;
  background: var(--color-inverse-bg);
  border-radius: 8px;
}
</style>
