<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  addPortalMeldingPhoto,
  fetchPortalMelding,
  meldingMoment,
  meldingTone,
  portalMeldingPhotoUrl,
  removePortalMeldingPhoto,
  withdrawPortalMelding,
  type Melding,
} from '@/api/meldingen'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { resizedImage } from '@/utils/resize-image'

import './portaal.css'

/**
 * One melding in Mijn portaal (ADR 0100): what the customer reported, the answer of the company, and the photos.
 * While the melding is open the customer can add or remove photos (at most 6) and withdraw it.
 */
const MAX_PHOTOS = 6
const route = useRoute()
const id = computed(() => String(route.params.id))
const melding = ref<Melding | null>(null)
const loadError = ref<string | null>(null)
const acting = useSubmit()
const uploading = ref(false)
const fileField = ref<HTMLInputElement | null>(null)
const justCreated = computed(() => route.query.nieuw === '1')

onMounted(async () => {
  try {
    melding.value = await fetchPortalMelding(id.value)
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Deze melding is niet gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

const canAddPhoto = computed(() => melding.value !== null && melding.value.open && melding.value.photos.length < MAX_PHOTOS)

/** Makes each chosen picture smaller in the browser and sends it with a thumbnail, one after the other. */
async function addPhotos(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const files = Array.from(input.files ?? [])
  input.value = ''
  const current = melding.value
  if (current === null || files.length === 0) return
  uploading.value = true
  await acting.run(async () => {
    for (const file of files.slice(0, MAX_PHOTOS - current.photos.length)) {
      const [image, thumb] = await Promise.all([resizedImage(file, 2048), resizedImage(file, 400)])
      melding.value = await addPortalMeldingPhoto(current.id, { image, thumb })
    }
  })
  uploading.value = false
}

/** Removes one photo. */
async function removePhoto(photoId: string): Promise<void> {
  const current = melding.value
  if (current === null) return
  await acting.run(async () => {
    melding.value = await removePortalMeldingPhoto(current.id, photoId)
  })
}

/** Withdraws the melding: the company no longer needs to act on it. */
async function withdraw(): Promise<void> {
  const current = melding.value
  if (current === null) return
  await acting.run(async () => {
    melding.value = await withdrawPortalMelding(current.id)
  })
}
</script>

<template>
  <p class="pt-back">
    <RouterLink :to="{ name: 'portal' }">
      Terug naar Mijn portaal
    </RouterLink>
  </p>

  <UiPageHeader
    :title="melding ? `${melding.number} · ${melding.subject}` : 'Melding'"
    :subtitle="melding ? `${melding.kind_label}${melding.created_at ? ` · gemeld op ${meldingMoment(melding.created_at)}` : ''}` : undefined"
  />

  <div class="pt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="melding === null">
      Laden…
    </p>
    <template v-else>
      <UiAlert
        v-if="justCreated && melding.open"
        tone="success"
      >
        Uw melding is verstuurd. Voeg hieronder foto's toe als dat helpt.
      </UiAlert>
      <UiAlert
        v-if="acting.error.value"
        tone="error"
      >
        {{ acting.error.value }}
      </UiAlert>
      <div class="pt-grid">
        <UiCard title="Uw melding">
          <div class="pt-row">
            <UiPill :tone="meldingTone(melding.status)">
              {{ melding.status_label }}
            </UiPill>
            <UiPill
              v-if="melding.urgent"
              tone="danger"
            >
              Spoed
            </UiPill>
          </div>
          <p class="pt-text">
            {{ melding.description }}
          </p>
          <span
            v-if="melding.address"
            class="pt-sub"
          >Adres: {{ melding.address }}</span>
          <span
            v-if="melding.preferred"
            class="pt-sub"
          >Voorkeur: {{ melding.preferred }}</span>
          <div
            v-if="melding.open"
            class="pt-actions"
          >
            <UiButton
              :busy="acting.busy.value && !uploading"
              @click="withdraw"
            >
              Melding intrekken
            </UiButton>
          </div>
        </UiCard>

        <UiCard title="Antwoord">
          <p
            v-if="melding.reply"
            class="pt-text"
          >
            {{ melding.reply }}
          </p>
          <p
            v-else
            class="pt-empty"
          >
            We hebben uw melding ontvangen en nemen contact met u op.
          </p>
          <span
            v-if="melding.reply && melding.handled_by_name"
            class="pt-sub"
          >{{ melding.handled_by_name }}</span>
          <RouterLink
            v-if="melding.work_order_id"
            :to="{ name: 'portal-workorder', params: { id: melding.work_order_id } }"
          >
            Bekijk de afspraak
          </RouterLink>
        </UiCard>
      </div>

      <UiCard title="Foto's">
        <ul
          v-if="melding.photos.length > 0"
          class="pt-photos"
        >
          <li
            v-for="(photo, index) in melding.photos"
            :key="photo.id"
            class="pt-photo"
          >
            <a
              :href="portalMeldingPhotoUrl(melding.id, photo.id, false)"
              target="_blank"
              rel="noopener"
            >
              <img
                :src="portalMeldingPhotoUrl(melding.id, photo.id, true)"
                :alt="`Foto ${index + 1}`"
                loading="lazy"
              >
            </a>
            <UiButton
              v-if="melding.open"
              variant="ghost"
              @click="removePhoto(photo.id)"
            >
              Weghalen
            </UiButton>
          </li>
        </ul>
        <p
          v-else
          class="pt-empty"
        >
          Nog geen foto's.
        </p>
        <div
          v-if="canAddPhoto"
          class="pt-actions"
        >
          <UiButton
            variant="primary"
            :busy="uploading"
            @click="fileField?.click()"
          >
            Foto's toevoegen
          </UiButton>
          <span class="pt-sub">Hoogstens {{ MAX_PHOTOS }} foto's per melding.</span>
          <input
            ref="fileField"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            multiple
            hidden
            aria-label="Foto's kiezen"
            @change="addPhotos"
          >
        </div>
        <p
          v-if="uploading"
          class="pt-sub"
        >
          Foto's versturen…
        </p>
      </UiCard>
    </template>
  </div>
</template>
