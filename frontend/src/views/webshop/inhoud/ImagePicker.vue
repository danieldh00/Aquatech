<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { uploadContentImage, type ContentImage } from '@/api/webshop-content'
import UiButton from '@/components/ui/UiButton.vue'

import { imageUrl } from './content-model'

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
  /** Only the upload button (the picture goes straight into a text). */
  uploadOnly?: boolean
}>(), { optional: false, label: 'Afbeelding kiezen', uploadOnly: false })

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
    const result = await uploadContentImage(file)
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
