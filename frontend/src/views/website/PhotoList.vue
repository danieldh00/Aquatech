<script setup lang="ts">
import { ref } from 'vue'

import type { ContentPhoto } from '@/api/website'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'

import ImageChoice from './ImageChoice.vue'
import ImageDialog from './ImageDialog.vue'
import RichField from './RichField.vue'

/** The photos of a service or a project, each with a text when `texts`. They are saved together with the form. */
const props = defineProps<{ texts: boolean }>()
const photos = defineModel<(ContentPhoto & { key: string })[]>({ required: true })
const emit = defineEmits<{ fail: [message: string] }>()

const choosing = ref(false)
let added = 0

function add(image: string): void {
  choosing.value = false
  photos.value = [...photos.value, { key: `new-${String(++added)}`, id: null, image, text: null }]
}

function change(key: string, values: Partial<ContentPhoto>): void {
  photos.value = photos.value.map((photo) => (photo.key === key ? { ...photo, ...values } : photo))
}
</script>

<template>
  <UiCard title="Foto's bij deze pagina">
    <p v-if="photos.length === 0">
      Er zijn nog geen foto's.
    </p>
    <ul class="photos">
      <li
        v-for="(photo, index) in photos"
        :key="photo.key"
      >
        <div class="photo-row">
          <ImageChoice
            :model-value="photo.image"
            :label="`Foto ${index + 1}`"
            required
            @update:model-value="change(photo.key, { image: $event })"
          />
          <UiButton
            variant="danger"
            :aria-label="`Foto ${index + 1} weghalen`"
            @click="photos = photos.filter((other) => other.key !== photo.key)"
          >
            Weghalen
          </UiButton>
        </div>
        <RichField
          v-if="props.texts"
          :id="`photo-text-${photo.key}`"
          :label="`Tekst bij foto ${index + 1}`"
          :model-value="photo.text ?? ''"
          @update:model-value="change(photo.key, { text: $event })"
          @fail="emit('fail', $event)"
        />
      </li>
    </ul>
    <UiButton @click="choosing = true">
      Foto toevoegen…
    </UiButton>
    <ImageDialog
      v-if="choosing"
      title="Foto toevoegen"
      @choose="add"
      @close="choosing = false"
    />
  </UiCard>
</template>

<style scoped>
.photos {
  display: grid;
  gap: 16px;
  margin: 0 0 12px;
  padding: 0;
  list-style: none;
}

.photos li {
  display: grid;
  min-width: 0;
  gap: 8px;
}

.photo-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
</style>
