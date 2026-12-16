<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import {
  fetchOrderPhotos,
  ORDER_PHOTO_KINDS,
  orderPhotoUrl,
  uploadOrderPhoto,
  type OrderPhoto,
  type OrderPhotoKind,
  type PhotoBase,
} from '@/api/order-photos'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { resizedImage } from '@/utils/resize-image'

/**
 * Photos of a purchase order (Melding: TAK-0036): "Pakbon / CMR" and "Schade + foto" open the camera of the phone; the
 * photo is made smaller in the browser, gets its kind and a note, and lands in the logbook of the order. Used at the
 * receipt (orderpick, `base` receipt) and on the order in the mobile app (`base` order).
 */
const props = withDefaults(defineProps<{ orderId: string; base: PhotoBase; canAdd?: boolean }>(), { canAdd: true })
const emit = defineEmits<(event: 'added', photo: OrderPhoto) => void>()

const PHOTO_SIDE = 2048
const THUMB_SIDE = 400
const kindOptions = Object.entries(ORDER_PHOTO_KINDS).map(([value, label]) => ({ value, label }))

const photos = ref<OrderPhoto[]>([])
const max = ref(50)
const loadError = ref<string | null>(null)
const cameraField = ref<HTMLInputElement | null>(null)
const pending = ref<{ file: File; preview: string } | null>(null)
const kind = ref<OrderPhotoKind>('pakbon')
const caption = ref('')
const uploading = useSubmit()

const captionLabel = computed(() => (kind.value === 'schade' ? 'Wat is er beschadigd?' : 'Opmerking (optioneel)'))
const full = computed(() => photos.value.length >= max.value)

function isKind(value: string): value is OrderPhotoKind {
  return value in ORDER_PHOTO_KINDS
}

function kindLabel(value: string): string {
  return isKind(value) ? ORDER_PHOTO_KINDS[value] : value
}

async function load(): Promise<void> {
  try {
    const list = await fetchOrderPhotos(props.base, props.orderId)
    photos.value = list.data
    max.value = list.max
    loadError.value = null
  } catch {
    loadError.value = "De foto's konden niet worden geladen."
  }
}

/** Opens the camera (or the file picker where there is none) for a photo of this kind. */
function take(choice: OrderPhotoKind): void {
  kind.value = choice
  cameraField.value?.click()
}

function picked(event: Event): void {
  const field = event.target as HTMLInputElement
  const file = field.files?.[0]
  field.value = ''
  if (file === undefined) return
  discard()
  pending.value = { file, preview: URL.createObjectURL(file) }
  caption.value = ''
}

function discard(): void {
  if (pending.value !== null) URL.revokeObjectURL(pending.value.preview)
  pending.value = null
}

async function save(): Promise<void> {
  const chosen = pending.value
  if (chosen === null) return
  const ok = await uploading.run(async () => {
    const [image, thumb] = await Promise.all([resizedImage(chosen.file, PHOTO_SIDE), resizedImage(chosen.file, THUMB_SIDE)])
    const saved = await uploadOrderPhoto(props.base, props.orderId, { image, thumb, kind: kind.value, caption: caption.value.trim() })
    photos.value = [saved, ...photos.value]
    emit('added', saved)
  })
  if (ok) discard()
}

onMounted(() => {
  void load()
})
</script>

<template>
  <UiCard
    title="Foto's"
    start-open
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

    <div
      v-if="canAdd && !full && pending === null"
      class="order-photos__buttons"
    >
      <UiButton @click="take('pakbon')">
        Pakbon / CMR
      </UiButton>
      <UiButton @click="take('schade')">
        Schade + foto
      </UiButton>
    </div>
    <p
      v-else-if="canAdd && full"
      class="order-photos__muted"
    >
      Deze inkooporder heeft het maximum van {{ max }} foto's.
    </p>
    <input
      ref="cameraField"
      type="file"
      accept="image/jpeg,image/png,image/webp"
      capture="environment"
      hidden
      aria-label="Foto maken"
      @change="picked"
    >

    <form
      v-if="pending !== null"
      class="order-photos__form"
      @submit.prevent="save"
    >
      <img
        class="order-photos__preview"
        :src="pending.preview"
        alt="Gemaakte foto"
      >
      <UiField
        v-slot="{ id: fieldId }"
        label="Soort"
      >
        <UiSelect
          :id="fieldId"
          :model-value="kind"
          :options="kindOptions"
          @update:model-value="(value: string) => { if (isKind(value)) kind = value }"
        />
      </UiField>
      <UiField
        v-slot="{ id: fieldId }"
        :label="captionLabel"
      >
        <UiInput
          :id="fieldId"
          v-model="caption"
          autocomplete="off"
        />
      </UiField>
      <div class="order-photos__buttons">
        <UiButton
          type="submit"
          variant="primary"
          :busy="uploading.busy.value"
        >
          Foto opslaan
        </UiButton>
        <UiButton @click="discard">
          Annuleren
        </UiButton>
      </div>
    </form>

    <p
      v-if="photos.length === 0 && pending === null"
      class="order-photos__muted"
    >
      Nog geen foto's. Ze komen ook in het logboek van de inkooporder.
    </p>
    <ul
      v-else-if="photos.length > 0"
      class="order-photos__list"
    >
      <li
        v-for="photo in photos"
        :key="photo.id"
      >
        <a
          :href="orderPhotoUrl(base, orderId, photo.id, false)"
          target="_blank"
          rel="noopener"
        >
          <img
            :src="orderPhotoUrl(base, orderId, photo.id, true)"
            :alt="`Foto ${kindLabel(photo.kind)}`"
            loading="lazy"
          >
        </a>
        <span>
          <strong>{{ kindLabel(photo.kind) }}</strong>
          <template v-if="photo.caption"> · {{ photo.caption }}</template>
        </span>
      </li>
    </ul>
  </UiCard>
</template>

<style scoped>
.order-photos__buttons {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.order-photos__form {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: 12px;
}

.order-photos__preview {
  max-width: 100%;
  max-height: 240px;
  object-fit: contain;
  border-radius: 8px;
}

.order-photos__list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
  gap: 8px;
  margin: 12px 0 0;
  padding: 0;
  list-style: none;
}

.order-photos__list li {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 13px;
  overflow-wrap: anywhere;
}

.order-photos__list img {
  display: block;
  width: 100%;
  aspect-ratio: 1;
  object-fit: cover;
  border-radius: 6px;
  border: 1px solid var(--color-border);
}

.order-photos__muted {
  margin: 8px 0 0;
  font-size: 13px;
  color: var(--color-text-muted);
}
</style>
