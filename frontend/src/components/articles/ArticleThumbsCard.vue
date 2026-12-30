<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import { downloadImage, fetchPendingThumbs, uploadSizes } from '@/api/articleMedia'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { shopImages } from '@/utils/resize-image'

/**
 * Miniaturen aanmaken on the Import and export page: the smaller pictures for the webshop (cards and product page) are made in the browser
 * (the server has no image library). Pictures that miss one are fetched, shrunk and stored portion by portion; running
 * it again does only what is still missing.
 */

const pending = ref<number | null>(null)
const busy = ref(false)
const made = ref(0)
const failed = ref(0)
const error = ref<string | null>(null)
const finished = ref(false)
const waiting = ref(false)
/** Set when the screen closes: the loop then stops. */
let closed = false
onBeforeUnmount(() => {
  closed = true
})

/** At most this often in a row for one request; the server names the seconds itself. */
const MAX_WAITS = 5

/** Runs a request; when the server says it is asked too often, waits as long as it says and tries again. */
async function patiently<T>(request: () => Promise<T>): Promise<T> {
  for (let attempt = 0; ; attempt++) {
    try {
      return await request()
    } catch (caught) {
      if (!(caught instanceof ApiError) || caught.status !== 429 || attempt >= MAX_WAITS || closed) throw caught
      waiting.value = true
      await new Promise((resolve) => setTimeout(resolve, (caught.retryAfter ?? 10) * 1000))
      waiting.value = false
    }
  }
}

onMounted(async () => {
  try {
    pending.value = (await fetchPendingThumbs()).pending
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})

async function makeOne(articleId: string): Promise<boolean> {
  try {
    const picture = await patiently(() => downloadImage(articleId))
    const sizes = await shopImages(picture.blob)
    if (sizes === null) return false
    await patiently(() => uploadSizes(articleId, sizes))
    return true
  } catch {
    return false
  }
}

async function run(): Promise<void> {
  busy.value = true
  finished.value = false
  error.value = null
  made.value = 0
  failed.value = 0
  try {
    let after = ''
    for (;;) {
      const from = after
      const part = await patiently(() => fetchPendingThumbs(from))
      pending.value = part.pending - made.value - failed.value
      for (const id of part.ids) {
        if (closed) return
        if (await makeOne(id)) made.value += 1
        else failed.value += 1
        pending.value = Math.max(0, part.pending - made.value - failed.value)
      }
      if (part.next === null) break
      after = part.next
    }
    finished.value = true
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiCard title="Miniaturen aanmaken">
    <p>
      De webshop toont verkleinde afbeeldingen op de kaartjes en op de productpagina. Deze worden in je browser gemaakt van de bestaande afbeeldingen.
    </p>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <p
      v-if="pending !== null"
      class="thumbs__count"
    >
      {{ pending === 0 ? 'Alle afbeeldingen hebben miniaturen.' : `${pending} ${pending === 1 ? 'afbeelding heeft' : 'afbeeldingen hebben'} nog niet alle miniaturen.` }}
    </p>
    <p
      v-if="waiting"
      role="status"
    >
      Even wachten: de server verwerkt niet meer afbeeldingen per minuut. Het gaat vanzelf verder.
    </p>
    <UiAlert
      v-if="finished"
      tone="success"
    >
      Klaar: {{ made }} {{ made === 1 ? 'afbeelding' : 'afbeeldingen' }} verkleind<template v-if="failed > 0">, {{ failed }} niet gelukt (opnieuw uitvoeren probeert ze nog eens)</template>.
    </UiAlert>
    <div class="thumbs__actions">
      <UiButton
        variant="primary"
        :busy="busy"
        :disabled="pending === 0"
        @click="run"
      >
        Miniaturen aanmaken
      </UiButton>
    </div>
  </UiCard>
</template>

<style scoped>
.thumbs__count {
  margin: 8px 0;
}

.thumbs__actions {
  display: flex;
  justify-content: flex-end;
  margin-top: 12px;
}
</style>
