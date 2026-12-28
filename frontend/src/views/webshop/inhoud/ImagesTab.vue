<script setup lang="ts">
import { ref } from 'vue'

import { ApiError } from '@/api/errors'
import { contentImageUrl, deleteContentImage, type ContentImage, type ContentView } from '@/api/webshop-content'
import UiButton from '@/components/ui/UiButton.vue'

import ImagePicker from './ImagePicker.vue'
import { can } from '@/session'

/** Tab "Afbeeldingen": the uploaded pictures as a gallery; a picture still used in a block or page cannot be deleted. */
defineProps<{ view: ContentView }>()

const emit = defineEmits<{ images: [images: ContentImage[]], notify: [message: string, isError?: boolean] }>()

const deleting = ref<string | null>(null)

async function remove(id: string): Promise<void> {
  deleting.value = id
  try {
    emit('images', await deleteContentImage(id))
    emit('notify', 'Afbeelding verwijderd')
  } catch (error) {
    emit('notify', error instanceof ApiError ? error.userMessage : 'Verwijderen is mislukt.', true)
  } finally {
    deleting.value = null
  }
}

function uploaded(images: ContentImage[]): void {
  emit('images', images)
  emit('notify', 'Afbeelding geüpload')
}
</script>

<template>
  <p class="sc-muted sc-small">
    Afbeeldingen die je in blokken en pagina's gebruikt (JPEG, PNG of WebP, hoogstens 4 MB). Een JPEG-foto die breder of hoger is dan 2000 pixels wordt voor het uploaden vanzelf verkleind. Een afbeelding in gebruik kan niet worden verwijderd.
  </p>
  <div v-if="can('webshop.bewerken')" class="sc-toolbar">
    <ImagePicker
      model-value=""
      :images="[]"
      :assets="[]"
      upload-only
      @images="uploaded"
      @error="emit('notify', $event, true)"
    />
  </div>
  <div class="sc-gallery">
    <figure
      v-for="image in view.images"
      :key="image.id"
    >
      <img
        :src="contentImageUrl(image.id)"
        :alt="image.name"
        loading="lazy"
      >
      <figcaption>
        <b>{{ image.name }}</b>
        <span class="sc-muted sc-small">{{ image.width }}×{{ image.height }} · {{ Math.round(image.size / 1024) }} kB</span>
        <UiButton
          v-if="can('webshop.volledig')"
          variant="danger"
          :busy="deleting === image.id"
          @click="remove(image.id)"
        >
          Verwijderen
        </UiButton>
      </figcaption>
    </figure>
    <p
      v-if="!view.images.length"
      class="sc-muted"
    >
      Nog geen eigen afbeeldingen.
    </p>
  </div>
</template>
