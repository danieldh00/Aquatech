<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import {
  deletePhoto,
  fetchPhotos,
  PHOTO_KINDS,
  photoUrl,
  updatePhoto,
  uploadPhoto,
  type PhotoKind,
  type WorkOrderPhoto,
} from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiFoldCard from '@/components/ui/UiFoldCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { resizedImage } from '@/utils/resize-image'
import { can } from '@/session'

/**
 * Photos of a work order (ADR 0081): before, during and at delivery. The browser makes a photo smaller (2048 px) and
 * a thumbnail (400 px) before it goes up; on a phone the file picker also offers the camera. "Klant ziet" decides whether
 * the photo shows in the customer portal.
 */
const props = defineProps<{ workOrderId: string }>()
const emit = defineEmits<(event: 'count', count: number) => void>()

const PHOTO_SIDE = 2048
const THUMB_SIDE = 400
const kindOptions = Object.entries(PHOTO_KINDS).map(([value, label]) => ({ value, label }))

const photos = ref<WorkOrderPhoto[]>([])
const max = ref(100)
const loadError = ref<string | null>(null)
const kind = ref<PhotoKind>('oplevering')
const caption = ref('')
const customerVisible = ref(false)
const opened = ref<WorkOrderPhoto | null>(null)
const fileField = ref<HTMLInputElement | null>(null)
const cameraField = ref<HTMLInputElement | null>(null)
const progress = ref<string | null>(null)
const uploading = useSubmit()
const changing = useSubmit()

/** The photos grouped per phase (voor, tijdens, oplevering); empty phases are left out. */
const groups = computed(() =>
  (Object.keys(PHOTO_KINDS) as PhotoKind[])
    .map((phase) => ({ kind: phase, label: PHOTO_KINDS[phase], photos: photos.value.filter((photo) => photo.kind === phase) }))
    .filter((group) => group.photos.length > 0),
)

function isKind(value: string): value is PhotoKind {
  return value in PHOTO_KINDS
}

async function load(): Promise<void> {
  try {
    const list = await fetchPhotos(props.workOrderId)
    photos.value = list.data
    max.value = list.max
    loadError.value = null
    emit('count', list.data.length)
  } catch {
    loadError.value = "De foto's konden niet worden geladen."
  }
}

async function add(event: Event): Promise<void> {
  const field = event.target as HTMLInputElement
  const files = Array.from(field.files ?? [])
  field.value = ''
  if (files.length === 0) return
  await uploading.run(async () => {
    for (const [index, file] of files.entries()) {
      progress.value = files.length > 1 ? `Foto ${String(index + 1)} van ${String(files.length)} uploaden…` : 'Foto uploaden…'
      const [image, thumb] = await Promise.all([resizedImage(file, PHOTO_SIDE), resizedImage(file, THUMB_SIDE)])
      const taken = file.lastModified > 0 ? new Date(file.lastModified).toISOString() : null
      const saved = await uploadPhoto(props.workOrderId, {
        image, thumb, kind: kind.value, caption: caption.value.trim(), customerVisible: customerVisible.value, takenAt: taken,
      })
      photos.value = [...photos.value, saved]
    }
    caption.value = ''
    emit('count', photos.value.length)
  })
  progress.value = null
}

async function change(photo: WorkOrderPhoto, input: { kind?: PhotoKind; caption?: string; customer_visible?: boolean }): Promise<void> {
  await changing.run(async () => {
    const saved = await updatePhoto(props.workOrderId, photo.id, input)
    photos.value = photos.value.map((current) => (current.id === saved.id ? { ...current, ...saved, uploaded_by: current.uploaded_by } : current))
    if (opened.value?.id === saved.id) opened.value = { ...opened.value, ...saved }
  })
}

async function remove(photo: WorkOrderPhoto): Promise<void> {
  await changing.run(async () => {
    await deletePhoto(props.workOrderId, photo.id)
    photos.value = photos.value.filter((current) => current.id !== photo.id)
    opened.value = null
    emit('count', photos.value.length)
  })
}

onMounted(() => {
  void load()
})

// The button Foto's of the block Vandaag links to #fotos; the card only exists once the work order is loaded. The blocks
// around it are still filling then, so the page follows the card until it is complete or the user takes over.
const FOLLOW_MS = 5000
const USER_EVENTS = ['wheel', 'touchstart', 'pointerdown', 'keydown'] as const
let follower: ResizeObserver | null = null
let followTimer: ReturnType<typeof setTimeout> | undefined

function stopFollowing(): void {
  follower?.disconnect()
  follower = null
  clearTimeout(followTimer)
  for (const name of USER_EVENTS) window.removeEventListener(name, stopFollowing)
}

onMounted(() => {
  const card = window.location.hash === '#fotos' ? document.getElementById('fotos') : null
  if (!card) return
  card.scrollIntoView()
  const page = card.closest('main')
  if (!page || typeof ResizeObserver === 'undefined') return
  follower = new ResizeObserver(() => { card.scrollIntoView() })
  follower.observe(page)
  followTimer = setTimeout(stopFollowing, FOLLOW_MS)
  for (const name of USER_EVENTS) window.addEventListener(name, stopFollowing, { passive: true })
})

onBeforeUnmount(stopFollowing)
</script>

<template>
  <UiFoldCard
    part="fotos"
    title="Foto's"
    :summary="photos.length === 0 ? 'Nog geen foto\'s' : `${photos.length} ${photos.length === 1 ? 'foto' : 'foto\'s'}`"
    :changed="caption.trim() !== ''"
    :error="(loadError ?? uploading.error.value ?? changing.error.value) !== null"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="uploading.error.value"
      tone="error"
    >
      {{ uploading.error.value }}
    </UiAlert>
    <UiAlert
      v-if="changing.error.value"
      tone="error"
    >
      {{ changing.error.value }}
    </UiAlert>

    <p class="wo-lead">
      Leg vast hoe de installatie is aangelegd en opgeleverd; de foto's komen in het klantdossier. Foto's worden verkleind en zonder locatiegegevens versleuteld opgeslagen.
    </p>

    <div
      v-if="photos.length < max"
      class="wo-photo-bar"
    >
      <UiButton
        v-if="can('werkorders.bewerken')"
        variant="primary"
        :busy="uploading.busy.value"
        @click="cameraField?.click()"
      >
        {{ uploading.busy.value ? (progress ?? 'Bezig…') : 'Foto maken' }}
      </UiButton>
      <UiButton v-if="can('werkorders.bewerken')" @click="fileField?.click()">
        Foto's kiezen
      </UiButton>
      <UiField
        v-slot="{ id: fieldId }"
        label="Fase"
        class="wo-photo-bar__kind"
      >
        <UiSelect
          :id="fieldId"
          :model-value="kind"
          :options="kindOptions"
          @update:model-value="(value: string) => { if (isKind(value)) kind = value }"
        />
      </UiField>
      <UiField
        v-slot="{ id: fieldId, describedBy }"
        label="Bijschrift (optioneel)"
        class="wo-photo-bar__kind"
      >
        <UiInput
          :id="fieldId"
          v-model="caption"
          :described-by="describedBy"
          autocomplete="off"
        />
      </UiField>
      <label class="wo-check">
        <input
          v-model="customerVisible"
          type="checkbox"
        >
        <span>Zichtbaar voor de klant</span>
      </label>
      <input
        ref="cameraField"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        capture="environment"
        hidden
        aria-label="Foto maken"
        @change="add"
      >
      <input
        ref="fileField"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        multiple
        hidden
        aria-label="Foto's kiezen"
        @change="add"
      >
    </div>
    <p
      v-else
      class="wo-sub"
    >
      Maximaal {{ max }} foto's per werkorder.
    </p>

    <section
      v-for="group in groups"
      :key="group.kind"
      class="wo-photo-group"
    >
      <h3>{{ group.label }} ({{ group.photos.length }})</h3>
      <ul class="wo-photos">
        <li
          v-for="photo in group.photos"
          :key="photo.id"
        >
          <button
            type="button"
            class="wo-photo"
            @click="opened = photo"
          >
            <img
              :src="photoUrl(workOrderId, photo.id, true)"
              alt=""
              loading="lazy"
              width="160"
              height="120"
            >
            <span class="wo-photo__badge">{{ group.label }} · {{ photo.customer_visible ? 'Klant ziet dit' : 'Alleen intern' }}</span>
            <span
              v-if="photo.caption"
              class="wo-sub"
            >{{ photo.caption }}</span>
          </button>
        </li>
      </ul>
    </section>
    <p
      v-if="photos.length === 0 && !loadError"
      class="wo-sub"
    >
      Nog geen foto's.
    </p>

    <div
      v-if="opened"
      class="wo-photo-open"
      role="dialog"
      aria-modal="true"
      aria-label="Foto"
    >
      <img
        :src="photoUrl(workOrderId, opened.id, false)"
        alt=""
      >
      <div class="wo-photo-open__bar">
        <UiSelect
          :model-value="opened.kind"
          :options="kindOptions"
          aria-label="Soort"
          @update:model-value="(value: string) => { if (opened && isKind(value)) void change(opened, { kind: value }) }"
        />
        <label class="wo-check">
          <input
            type="checkbox"
            :checked="opened.customer_visible"
            @change="(event) => { if (opened) void change(opened, { customer_visible: (event.target as HTMLInputElement).checked }) }"
          >
          <span>Klant ziet</span>
        </label>
        <UiButton
          v-if="can('werkorders.bewerken')"
          variant="danger"
          :busy="changing.busy.value"
          @click="opened && remove(opened)"
        >
          Verwijderen
        </UiButton>
        <UiButton @click="opened = null">
          Sluiten
        </UiButton>
      </div>
      <p
        v-if="opened.caption"
        class="wo-photo-open__caption"
      >
        {{ opened.caption }}
      </p>
    </div>
  </UiFoldCard>
</template>

<style scoped>
/* Room for the fixed header when the page scrolls to this card. */
#fotos {
  scroll-margin-top: 84px;
}
</style>
