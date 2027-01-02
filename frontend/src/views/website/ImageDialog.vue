<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef } from 'vue'

import { ApiError } from '@/api/errors'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiInput from '@/components/ui/UiInput.vue'

import { addSiteImage, imageUrl, loadSiteImages, nameOf, siteImages } from './site-images'

/** All images of the website to choose from, and uploading a new one. */
defineProps<{ title: string }>()
const emit = defineEmits<{ choose: [path: string], close: [] }>()

const search = ref('')
const loading = ref(false)
const uploading = ref(false)
const error = ref('')
const input = useTemplateRef<HTMLInputElement>('input')

const found = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/)
  return siteImages.value.filter((path) => {
    const name = nameOf(path).toLowerCase()
    return words.every((word) => name.includes(word))
  })
})

const messageOf = (problem: unknown, otherwise: string): string => (problem instanceof ApiError ? problem.userMessage : otherwise)

async function upload(): Promise<void> {
  const field = input.value
  const file = field?.files?.[0]
  if (!field || !file || uploading.value) return
  uploading.value = true
  error.value = ''
  try {
    emit('choose', await addSiteImage(file))
  } catch (problem) {
    error.value = messageOf(problem, 'Uploaden is mislukt.')
  } finally {
    uploading.value = false
    field.value = ''
  }
}

onMounted(async () => {
  loading.value = siteImages.value.length === 0
  try {
    await loadSiteImages()
  } catch (problem) {
    error.value = messageOf(problem, 'De afbeeldingen konden niet worden geladen.')
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <UiDialog
    open
    wide
    :title="title"
    @update:open="emit('close')"
  >
    <div class="bar">
      <UiInput
        v-model="search"
        type="search"
        placeholder="Zoek op naam"
        aria-label="Zoek op naam"
      />
      <UiButton
        variant="primary"
        :busy="uploading"
        @click="input?.click()"
      >
        Uploaden…
      </UiButton>
      <input
        ref="input"
        type="file"
        aria-label="Afbeelding uploaden"
        accept="image/jpeg,image/png,image/webp,image/gif"
        hidden
        @change="upload"
      >
    </div>
    <p
      v-if="error"
      class="error"
      role="alert"
    >
      {{ error }}
    </p>
    <div class="images">
      <button
        v-for="path in found"
        :key="path"
        type="button"
        class="image"
        :title="nameOf(path)"
        @click="emit('choose', path)"
      >
        <img
          :src="imageUrl(path)"
          :alt="nameOf(path)"
          loading="lazy"
        >
        <span>{{ nameOf(path) }}</span>
      </button>
    </div>
    <p v-if="loading">
      Afbeeldingen laden…
    </p>
    <p v-else-if="found.length === 0">
      Geen afbeelding gevonden.
    </p>
    <template #actions>
      <UiButton @click="emit('close')">
        Annuleren
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.bar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.bar .ui-input {
  flex: 1;
  width: auto;
  min-width: 160px;
}

.error {
  color: var(--color-danger);
}

.images {
  display: grid;
  max-height: 55vh;
  grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
  gap: 10px;
  margin-top: 12px;
  overflow-y: auto;
}

.image {
  display: grid;
  min-width: 0;
  align-content: start;
  gap: 4px;
  padding: 4px;
  border: 2px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface);
  color: inherit;
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.image:hover {
  border-color: var(--at-teal);
}

.image img {
  width: 100%;
  height: 100px;
  border-radius: 4px;
  object-fit: cover;
}

.image span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
