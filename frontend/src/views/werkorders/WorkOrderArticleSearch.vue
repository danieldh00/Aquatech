<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { searchExtraArticles, type ExtraArticle } from '@/api/workorder-extras'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { can } from '@/session'
import { formatCents } from '@/utils/money'
import { formatQuantity } from '@/utils/quantity'
import { signalScan, useBarcodeCamera } from '@/views/orderpick/useBarcodeCamera'

/**
 * Finds an article for a work order by typing or scanning: with the free stock and the price of the customer of that
 * work order. A scan that finds exactly one article picks it straight away.
 */
const props = defineProps<{ workOrderId: string; label: string; hint?: string; scan?: boolean }>()
const emit = defineEmits<{ pick: [article: ExtraArticle] }>()

const SEARCH_DELAY_MS = 300

const text = ref('')
const hits = ref<ExtraArticle[]>([])
const searched = ref(false)
const failure = ref<string | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
// Only the answer of the newest search counts.
let requestNumber = 0

async function find(scanned = false): Promise<void> {
  clearTimeout(timer)
  const current = ++requestNumber
  const query = text.value.trim()
  if (query.length < 2) {
    hits.value = []
    searched.value = false
    return
  }
  try {
    const found = await searchExtraArticles(props.workOrderId, query)
    if (current !== requestNumber) return
    hits.value = found
    failure.value = null
    searched.value = true
    if (!scanned) return
    signalScan(found.length > 0)
    const only = found[0]
    if (found.length === 1 && only !== undefined) pick(only)
  } catch (error) {
    if (current !== requestNumber) return
    hits.value = []
    failure.value = error instanceof ApiError ? error.userMessage : 'Zoeken is niet gelukt.'
  }
}

watch(text, () => {
  clearTimeout(timer)
  timer = setTimeout(() => void find(), SEARCH_DELAY_MS)
})
onBeforeUnmount(() => { clearTimeout(timer) })

function pick(article: ExtraArticle): void {
  emit('pick', article)
  requestNumber++
  text.value = ''
  hits.value = []
  searched.value = false
}

const camera = useBarcodeCamera((code) => {
  text.value = code
  camera.stop()
  void find(true)
})
</script>

<template>
  <div class="wo-find">
    <UiField
      v-slot="{ id, describedBy }"
      :label="label"
      :hint="hint"
    >
      <div class="wo-find__row">
        <UiInput
          :id="id"
          v-model="text"
          type="search"
          autocomplete="off"
          placeholder="Code, EAN of naam"
          :described-by="describedBy"
          @keydown.enter.prevent="find(true)"
        />
        <UiButton
          v-if="scan && camera.supported"
          @click="camera.on.value ? camera.stop() : camera.start()"
        >
          {{ camera.on.value ? 'Camera uit' : 'Scannen' }}
        </UiButton>
      </div>
    </UiField>
    <video
      v-if="camera.on.value"
      :ref="(element) => { camera.video.value = element as HTMLVideoElement | null }"
      class="wo-find__video"
      muted
      playsinline
    />
    <UiAlert
      v-if="failure ?? camera.error.value"
      tone="warning"
    >
      {{ failure ?? camera.error.value }}
    </UiAlert>
    <ul
      v-if="hits.length > 0"
      class="wo-find__hits"
    >
      <li
        v-for="hit in hits"
        :key="hit.id"
      >
        <button
          type="button"
          class="wo-find__hit"
          @click="pick(hit)"
        >
          <span class="wo-name">{{ hit.name }}</span>
          <span class="wo-sub">{{ hit.code }} · vrij {{ formatQuantity(hit.free) }} {{ hit.unit }}<template v-if="can('gegevens.artikelprijzen')"> · {{ formatCents(hit.article_price_cents) }} excl. btw</template></span>
        </button>
      </li>
    </ul>
    <p
      v-else-if="searched"
      class="wo-sub"
    >
      Geen artikel gevonden.
    </p>
  </div>
</template>

<style scoped>
.wo-find {
  display: grid;
  gap: 8px;
}

.wo-find__row {
  display: flex;
  gap: 8px;
}

.wo-find__video {
  width: 100%;
  max-height: 40vh;
  object-fit: cover;
  border-radius: 8px;
  background: var(--color-inverse-bg);
}

.wo-find__hits {
  max-height: 320px;
  margin: 0;
  padding: 4px;
  overflow-y: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  list-style: none;
}

.wo-find__hit {
  width: 100%;
  min-height: 44px;
  padding: 4px 8px;
  border: 0;
  background: none;
  color: var(--color-text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.wo-find__hit:hover,
.wo-find__hit:focus-visible {
  border-radius: 6px;
  background: var(--color-popup-hover);
}
</style>
