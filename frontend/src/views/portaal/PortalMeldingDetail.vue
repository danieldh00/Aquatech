<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  addPortalMeldingPhoto,
  fetchPortalMelding,
  portalMeldingPhotoUrl,
  removePortalMeldingPhoto,
  withdrawPortalMelding,
  type Melding,
} from '@/api/meldingen'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { resizedImage } from '@/utils/resize-image'

import { longDay, mediumMoment, REQUEST_KIND, REQUEST_STATUS, requestTone } from './portal-format'
import PortalModal from './PortalModal.vue'
import PortalPhotoView from './PortalPhotoView.vue'

/**
 * One melding as a window over Mijn portaal (ADR 0100): what the customer reported, the answer of the company and the
 * photos. While it is open the customer can add or remove photos (at most 6) or withdraw it.
 */
const props = defineProps<{ id: string; plannedDate?: string | null }>()
const emit = defineEmits<{ close: []; changed: []; openWork: [id: string] }>()

const MAX_PHOTOS = 6
const melding = ref<Melding | null>(null)
const loadError = ref<string | null>(null)
const enlarged = ref<{ src: string; caption: string } | null>(null)
const confirming = ref(false)
const { error: actionError, run } = useSubmit()

onMounted(async () => {
  try {
    melding.value = await fetchPortalMelding(props.id)
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Kan de melding niet openen: Melding niet gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

const canAdd = computed(() => melding.value !== null && melding.value.open && melding.value.photos.length < MAX_PHOTOS)

/** Makes each chosen picture smaller in the browser and sends it with a thumbnail, one after the other. */
async function addPhotos(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const files = Array.from(input.files ?? [])
  input.value = ''
  const current = melding.value
  if (current === null || files.length === 0) return
  await run(async () => {
    for (const file of files.slice(0, MAX_PHOTOS - current.photos.length)) {
      const [image, thumb] = await Promise.all([resizedImage(file, 2048), resizedImage(file, 400)])
      melding.value = await addPortalMeldingPhoto(current.id, { image, thumb })
    }
  })
  emit('changed')
}

/** Removes one photo. */
async function removePhoto(photoId: string): Promise<void> {
  const current = melding.value
  if (current === null) return
  if (await run(async () => { melding.value = await removePortalMeldingPhoto(current.id, photoId) })) emit('changed')
}

/** Withdraws the melding, after the customer has said yes. */
async function withdraw(): Promise<void> {
  const current = melding.value
  if (current === null) return
  confirming.value = false
  if (await run(async () => { melding.value = await withdrawPortalMelding(current.id) })) emit('changed')
}
</script>

<template>
  <PortalModal
    label="Melding"
    @close="emit('close')"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="melding === null">
      Laden…
    </p>
    <div
      v-else
      class="pt-dossier flow"
    >
      <h2>Melding: {{ melding.subject }}</h2>
      <div class="pt-pills">
        <UiPill :tone="requestTone(melding.status)">
          {{ REQUEST_STATUS[melding.status] ?? melding.status }}
        </UiPill>
        <UiPill
          v-if="melding.urgent"
          tone="danger"
        >
          Spoed
        </UiPill>
      </div>
      <dl class="pt-kv">
        <dt>Nummer</dt><dd>{{ melding.number }}</dd>
        <dt>Soort</dt><dd>{{ REQUEST_KIND[melding.kind] ?? melding.kind }}</dd>
        <dt>Gemeld</dt><dd>{{ mediumMoment(melding.created_at) }}</dd>
        <template v-if="melding.address">
          <dt>Adres</dt><dd>{{ melding.address }}</dd>
        </template>
        <template v-if="melding.phone">
          <dt>Telefoon</dt><dd>{{ melding.phone }}</dd>
        </template>
        <template v-if="melding.preferred">
          <dt>Voorkeur</dt><dd>{{ melding.preferred }}</dd>
        </template>
      </dl>
      <h3>Uw omschrijving</h3>
      <div class="pt-notes">
        {{ melding.description }}
      </div>
      <template v-if="melding.reply">
        <h3>Onze reactie</h3>
        <div class="pt-reply">
          {{ melding.reply }}
        </div>
      </template>
      <template v-if="melding.work_order_id">
        <h3>Werkzaamheden</h3>
        <p>
          <template v-if="props.plannedDate">
            Ingepland op <b>{{ longDay(props.plannedDate) }}</b>.
          </template>
          <template v-else>
            Wij plannen de werkzaamheden in en laten u weten wanneer we komen.
          </template>
        </p>
        <div class="pt-actions">
          <UiButton @click="emit('openWork', melding.work_order_id)">
            Bekijk de werkzaamheden
          </UiButton>
        </div>
      </template>
      <template v-if="melding.photos.length > 0">
        <h3>Foto's</h3>
        <div class="pt-photos">
          <figure
            v-for="(photo, index) in melding.photos"
            :key="photo.id"
          >
            <button
              type="button"
              title="Vergroten"
              @click="enlarged = { src: portalMeldingPhotoUrl(melding.id, photo.id, false), caption: `Foto bij melding ${melding.number}` }"
            >
              <img
                :src="portalMeldingPhotoUrl(melding.id, photo.id, true)"
                :alt="`Foto ${String(index + 1)}`"
                loading="lazy"
              >
            </button>
            <figcaption v-if="melding.open">
              <UiButton variant="danger" @click="removePhoto(photo.id)">
                Verwijderen
              </UiButton>
            </figcaption>
          </figure>
        </div>
      </template>
      <UiAlert
        v-if="actionError"
        tone="error"
      >
        {{ actionError }}
      </UiAlert>
      <div
        v-if="melding.open"
        class="pt-actions pt-actions--top"
      >
        <label
          v-if="canAdd"
          class="pt-filebtn"
        >Foto toevoegen<input
          type="file"
          accept="image/*"
          multiple
          hidden
          @change="addPhotos"
        ></label>
        <UiButton
          v-if="!confirming"
          @click="confirming = true"
        >
          Melding intrekken
        </UiButton>
        <template v-else>
          <span class="pt-muted-small">Weet u zeker dat u deze melding wilt intrekken?</span>
          <UiButton
            variant="danger"
            @click="withdraw"
          >
            Ja, intrekken
          </UiButton>
          <UiButton @click="confirming = false">
            Nee
          </UiButton>
        </template>
      </div>
    </div>
    <PortalPhotoView
      v-if="enlarged"
      :src="enlarged.src"
      :caption="enlarged.caption"
      @close="enlarged = null"
    />
  </PortalModal>
</template>
