<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import { fetchPendingThumbs } from '@/api/articleMedia'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'

import { makeShopImages } from './shop-image-run'

/**
 * Miniaturen aanmaken on the Import and export page: shows how many pictures still miss a smaller version for the
 * webshop. The app makes them by itself behind the screens (`makeShopImagesQuietly`); the button does it at once.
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

onMounted(async () => {
  try {
    pending.value = (await fetchPendingThumbs()).pending
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})

async function run(): Promise<void> {
  busy.value = true
  finished.value = false
  error.value = null
  try {
    const result = await makeShopImages({
      stopped: () => closed,
      onProgress: (progress) => {
        pending.value = progress.pending
        made.value = progress.made
        failed.value = progress.failed
      },
      onWaiting: (now) => { waiting.value = now },
    })
    finished.value = result !== 'stopped'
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
      De webshop toont verkleinde afbeeldingen op de kaartjes en op de productpagina. De app maakt ze vanzelf op de achtergrond. Met de knop gebeurt het meteen.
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
