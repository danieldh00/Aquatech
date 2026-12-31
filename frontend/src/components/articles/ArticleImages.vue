<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'

import { deleteImage, fetchMedia, imageUrl, orderImages, uploadImage, type ArticleImage, type ArticleMediaState } from '@/api/articleMedia'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import { useSubmit } from '@/composables/useSubmit'
import { patiently } from '@/utils/patiently'
import { resizedImage, shopImages } from '@/utils/resize-image'

import { allMessages } from './submit-errors'

/**
 * The pictures of an article (Melding: TAK-0634): the first one is the main picture that the shop shows everywhere. Adding
 * never replaces a picture. Dragging changes the order. A variant without its own pictures shows those of its main product.
 */
const props = defineProps<{ articleId: string }>()
const media = defineModel<ArticleMediaState>({ required: true })

const HELP = 'JPEG, PNG of WebP, hoogstens 20 per artikel. Je kunt er meer tegelijk kiezen; een grote foto wordt verkleind. De hoofdfoto staat in de webshop overal vooraan. Sleep een foto om de volgorde te veranderen.'

const submit = useSubmit()
const picker = ref<HTMLInputElement | null>(null)
/** Which file of how many is going up. */
const progress = ref('')
/** Why a chosen file was not added, one line per file. */
const refused = ref<string[]>([])
const dragged = ref<number | null>(null)
let closed = false
onBeforeUnmount(() => { closed = true })

function reason(caught: ApiError): string {
  return (caught instanceof ApiValidationError ? Object.values(caught.fieldErrors)[0]?.[0] : undefined) ?? caught.userMessage
}

/** The files go up one by one, so they keep their order; one that is refused does not stop the others. */
async function add(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const files = [...(input.files ?? [])]
  input.value = ''
  refused.value = []
  await submit.run(async () => {
    for (const [index, file] of files.entries()) {
      if (closed) return
      progress.value = files.length > 1 ? `Foto ${String(index + 1)} van ${String(files.length)} wordt toegevoegd…` : 'De foto wordt toegevoegd…'
      const picture = await resizedImage(file)
      const sizes = await shopImages(file)
      try {
        media.value = await patiently(() => uploadImage(props.articleId, picture, sizes), { stopped: () => closed })
      } catch (caught) {
        if (!(caught instanceof ApiError)) throw caught
        refused.value.push(`${file.name}: ${reason(caught)}`)
      }
    }
  })
  progress.value = ''
}

async function remove(image: ArticleImage): Promise<void> {
  await submit.run(async () => {
    await deleteImage(props.articleId, image.id)
    const images = media.value.images.filter((entry) => entry.id !== image.id)
    // Without own pictures a variant shows those of its main product; only the server knows which.
    media.value = images.length > 0 ? { ...media.value, images } : await fetchMedia(props.articleId)
  })
}

async function order(ids: string[]): Promise<void> {
  await submit.run(async () => {
    media.value = await orderImages(props.articleId, ids)
  })
}

/**
 * Dragging is an extra for the mouse; with the keyboard "Maak hoofdfoto" puts a picture in front. Bound as props: `v-on` with
 * an object adds a helper of Vue to the main bundle.
 */
function dragEvents(index: number): Record<string, (event: DragEvent) => void> {
  return {
    onDragstart: () => { dragged.value = index },
    onDragend: () => { dragged.value = null },
    onDragover: (event) => { event.preventDefault() },
    onDrop: (event) => {
      event.preventDefault()
      void drop(index)
    },
  }
}

async function drop(target: number): Promise<void> {
  const from = dragged.value
  dragged.value = null
  if (from === null || from === target) return
  const ids = media.value.images.map((image) => image.id)
  ids.splice(target, 0, ...ids.splice(from, 1))
  await order(ids)
}
</script>

<template>
  <section class="images">
    <h3 class="images__title">
      Afbeeldingen
    </h3>
    <UiAlert
      v-for="message in [...allMessages(submit.error.value, submit.fieldErrors.value), ...refused]"
      :key="message"
      tone="error"
    >
      {{ message }}
    </UiAlert>
    <ul
      v-if="media.images.length > 0"
      class="images__row"
    >
      <li
        v-for="(image, index) in media.images"
        :key="image.id"
        class="images__item"
        :class="{ 'images__item--dragged': dragged === index }"
        draggable="true"
        v-bind="dragEvents(index)"
      >
        <span class="images__frame">
          <img
            :src="imageUrl(articleId, image.hash, 'thumb')"
            :alt="`Foto ${String(index + 1)}: ${image.name}`"
            draggable="false"
          >
          <button
            type="button"
            class="images__remove"
            :aria-label="`Foto ${String(index + 1)} verwijderen`"
            title="Verwijderen"
            :disabled="submit.busy.value"
            @click="remove(image)"
          >
            ×
          </button>
        </span>
        <strong
          v-if="index === 0"
          class="images__main"
        >★ Hoofdfoto</strong>
        <button
          v-else
          type="button"
          class="images__choose"
          :aria-label="`Maak hoofdfoto van foto ${String(index + 1)}`"
          :disabled="submit.busy.value"
          @click="order([image.id])"
        >
          Maak hoofdfoto
        </button>
      </li>
    </ul>
    <template v-else-if="media.inherited">
      <p class="images__note">
        Dit artikel toont de afbeeldingen van het hoofdproduct.
      </p>
      <ul class="images__row">
        <li
          v-for="(image, index) in media.inherited.images"
          :key="image.id"
          class="images__item"
        >
          <span class="images__frame">
            <img
              :src="imageUrl(media.inherited.article_id, image.hash, 'thumb')"
              :alt="`Foto ${String(index + 1)} van het hoofdproduct: ${image.name}`"
            >
          </span>
        </li>
      </ul>
    </template>
    <p
      v-else
      class="images__note"
    >
      Nog geen afbeeldingen.
    </p>
    <div class="images__add">
      <UiHelp :text="HELP">
        <UiButton
          :busy="submit.busy.value"
          @click="picker?.click()"
        >
          + Afbeeldingen toevoegen
        </UiButton>
      </UiHelp>
      <input
        ref="picker"
        type="file"
        multiple
        hidden
        aria-label="Afbeeldingen toevoegen"
        accept="image/jpeg,image/png,image/webp"
        @change="add"
      >
      <span role="status">{{ progress }}</span>
    </div>
  </section>
</template>

<style scoped>
.images {
  display: grid;
  /* Not wider than the card: then the row wraps on a phone. */
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.images__title,
.images__note {
  margin: 0;
}

.images__title {
  font-size: 1rem;
}

.images__note {
  color: var(--color-text-muted);
}

.images__row {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(124px, 1fr));
  gap: 16px;
  max-width: 820px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.images__item {
  display: grid;
  gap: 4px;
  justify-items: start;
}

.images__item[draggable='true'] {
  cursor: grab;
}

.images__item--dragged {
  opacity: 0.5;
}

.images__frame {
  position: relative;
  display: block;
  box-sizing: border-box;
  width: 100%;
  aspect-ratio: 1;
  border: 1px solid var(--color-border);
  border-radius: 4px;
  background: var(--color-surface);
  overflow: hidden;
}

.images__frame img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.images__remove {
  position: absolute;
  top: 4px;
  right: 4px;
  width: 32px;
  height: 32px;
  padding: 0;
  border: 1px solid var(--color-border);
  border-radius: 50%;
  background: var(--color-surface);
  color: var(--color-danger);
  font-size: 1.25rem;
  line-height: 1;
  cursor: pointer;
}

.images__main,
.images__choose {
  min-height: 32px;
  font-size: 0.875rem;
  line-height: 32px;
}

.images__choose {
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-accent);
  font-family: inherit;
  text-decoration: underline;
  cursor: pointer;
}

.images__add {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}
</style>
