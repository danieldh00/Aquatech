<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { uploadContentImage, type ContentImage } from '@/api/webshop-content'
import UiButton from '@/components/ui/UiButton.vue'
import { resizedImage } from '@/utils/resize-image'

import { imageUrl } from './content-model'

/** A picture on a page is sent at most this wide or high: sharp on a wide screen, and a phone photo stays below the 4 MB limit. */
const PAGE_IMAGE_SIDE = 2000

/**
 * Picture choice of the old screen: the shop's own pictures and the uploaded ones in one list, a small preview and
 * Uploaden… that adds a new picture and chooses it at once.
 */
const props = withDefaults(defineProps<{
  modelValue: string
  images: ContentImage[]
  assets: string[]
  optional?: boolean
  label?: string
  /** Id of the explanation of the field. */
  describedBy?: string
  /** Only the upload button (the picture goes straight into a text). */
  uploadOnly?: boolean
}>(), { optional: false, label: 'Afbeelding kiezen', describedBy: undefined, uploadOnly: false })

const emit = defineEmits<{
  'update:modelValue': [value: string]
  images: [images: ContentImage[]]
  error: [message: string]
}>()

const uploading = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const preview = computed(() => imageUrl(props.modelValue))

function choose(event: Event): void {
  emit('update:modelValue', (event.target as HTMLSelectElement).value)
}

async function upload(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file === undefined) return
  uploading.value = true
  try {
    // Only a JPEG: making it smaller gives a JPEG on white, and a PNG or WebP can be a logo with a transparent background.
    const image = file.type === 'image/jpeg' ? await resizedImage(file, PAGE_IMAGE_SIDE) : file
    const result = await uploadContentImage(image)
    emit('images', result.images)
    emit('update:modelValue', `media:${result.image.id}`)
  } catch (error) {
    emit('error', error instanceof ApiError ? error.userMessage : 'Uploaden is mislukt.')
  } finally {
    uploading.value = false
  }
}
</script>

<template>
  <span class="sc-picker">
    <img
      v-if="preview && !uploadOnly"
      class="sc-thumb"
      :src="preview"
      alt=""
    >
    <select
      v-if="!uploadOnly"
      :value="modelValue"
      :aria-label="label"
      :aria-describedby="describedBy"
      @change="choose"
    >
      <option
        v-if="optional"
        value=""
      >Geen afbeelding</option>
      <optgroup label="Standaardafbeeldingen">
        <option
          v-for="name in assets"
          :key="name"
          :value="`asset:${name}`"
        >{{ name }}</option>
      </optgroup>
      <optgroup
        v-if="images.length"
        label="Eigen afbeeldingen"
      >
        <option
          v-for="image in images"
          :key="image.id"
          :value="`media:${image.id}`"
        >{{ image.name }}</option>
      </optgroup>
    </select>
    <UiButton
      :busy="uploading"
      @click="fileInput?.click()"
    >{{ uploadOnly ? 'Nieuwe afbeelding uploaden…' : 'Uploaden…' }}</UiButton>
    <input
      ref="fileInput"
      type="file"
      accept="image/jpeg,image/png,image/webp"
      hidden
      @change="upload"
    >
  </span>
</template>
