<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'

import {
  deleteDocument,
  deleteImage,
  downloadDocument,
  fetchMedia,
  imageUrl,
  lookupSpecs,
  readSpecs,
  setDocumentPublic,
  uploadDocument,
  uploadImage,
  type ArticleMediaState,
} from '@/api/articleMedia'
import type { SpecDraft } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import { useSubmit } from '@/composables/useSubmit'
import { resizedImage, thumbnailImage } from '@/utils/resize-image'
import { saveFile } from '@/utils/save-file'

import { allMessages } from './submit-errors'

/**
 * Card "Afbeelding en PDF's": one picture per article (resized in the browser, cleaned by the server) and up to five
 * PDFs, each of which can be shown as a download on the product page. Loaded lazily with the article screen.
 */

const props = defineProps<{ articleId: string; specifications?: ReadonlyArray<{ name: string; value: string }> }>()
const emit = defineEmits<{ specifications: [rows: Array<{ name: string; value: string }>]; drafts: [rows: SpecDraft[]]; image: [has: boolean] }>()
const specsNote = ref('')

const media = ref<ArticleMediaState | null>(null)
const submit = useSubmit()

onMounted(() => { void load() })
watch(media, (state) => { if (state !== null) emit('image', state.image !== null) })

async function load(): Promise<void> {
  await submit.run(async () => {
    media.value = await fetchMedia(props.articleId)
  })
}

function chosen(event: Event): File | null {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0] ?? null
  input.value = ''
  return file
}

async function pickImage(event: Event): Promise<void> {
  const file = chosen(event)
  if (file === null) return
  await submit.run(async () => {
    media.value = await uploadImage(props.articleId, await resizedImage(file), await thumbnailImage(file))
  })
}

async function removeImage(): Promise<void> {
  await submit.run(async () => {
    await deleteImage(props.articleId)
    media.value = media.value === null ? null : { ...media.value, image: null }
  })
}

async function pickDocument(event: Event): Promise<void> {
  const file = chosen(event)
  if (file === null) return
  await submit.run(async () => {
    media.value = await uploadDocument(props.articleId, file)
  })
}

async function readFromPdfs(): Promise<void> {
  await fetchSpecs(readSpecs, 'Geen nieuwe specificaties gevonden die het document bewijst.')
}

/** Looks the specifications up on the internet; what a page of the search results proves is added. */
async function lookUp(): Promise<void> {
  await fetchSpecs(lookupSpecs, 'Geen nieuwe specificaties gevonden die een bron bewijst.')
}

async function fetchSpecs(action: typeof readSpecs, nothing: string): Promise<void> {
  specsNote.value = ''
  await submit.run(async () => {
    const result = await action(props.articleId)
    emit('specifications', result.specifications)
    emit('drafts', result.drafts)
    specsNote.value = result.added.length === 0
      ? nothing
      : `${String(result.added.length)} kenmerk(en) gevonden: controleer ze eerst${result.skipped > 0 ? `, ${String(result.skipped)} overgeslagen` : ''}.`
  })
}

/** Saves the choice; when the server refuses, the checkbox goes back to what is saved. */
async function togglePublic(documentId: string, box: HTMLInputElement): Promise<void> {
  const isPublic = box.checked
  const ok = await submit.run(async () => {
    media.value = await setDocumentPublic(props.articleId, documentId, isPublic)
  })
  if (!ok) box.checked = !isPublic
}

async function removeDocument(documentId: string): Promise<void> {
  await submit.run(async () => {
    await deleteDocument(props.articleId, documentId)
    media.value = media.value === null ? null : { ...media.value, documents: media.value.documents.filter((entry) => entry.id !== documentId) }
  })
}

async function open(documentId: string): Promise<void> {
  await submit.run(async () => {
    const result = await downloadDocument(props.articleId, documentId)
    saveFile(result.blob, result.filename)
  })
}

function size(bytes: number): string {
  return bytes >= 1_000_000 ? `${(bytes / 1_000_000).toFixed(1).replace('.', ',')} MB` : `${String(Math.max(1, Math.round(bytes / 1000)))} kB`
}
</script>

<template>
  <UiCard title="Afbeelding en PDF's">
    <div class="media">
      <UiAlert
        v-for="message in allMessages(submit.error.value, submit.fieldErrors.value)"
        :key="message"
        tone="error"
      >
        {{ message }}
      </UiAlert>

      <section class="media__block">
        <h3 class="media__title">
          Afbeelding
        </h3>
        <img
          v-if="media?.image"
          class="media__image"
          :src="imageUrl(articleId, media.image.hash)"
          :alt="`Afbeelding van het artikel (${media.image.name})`"
          :width="media.image.width"
          :height="media.image.height"
        >
        <p
          v-else
          class="media__empty"
        >
          Nog geen afbeelding.
        </p>
        <UiField
          v-slot="{ id, describedBy }"
          label="Afbeelding kiezen"
          hint="JPEG, PNG of WebP. Een grote foto wordt verkleind."
        >
          <input
            :id="id"
            class="media__file"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            :aria-describedby="describedBy"
            @change="pickImage"
          >
        </UiField>
        <div v-if="media?.image">
          <UiButton
            :busy="submit.busy.value"
            @click="removeImage"
          >
            Afbeelding verwijderen
          </UiButton>
        </div>
      </section>

      <section class="media__block">
        <h3 class="media__title">
          PDF's
        </h3>
        <ul
          v-if="media && media.documents.length > 0"
          class="media__documents"
        >
          <li
            v-for="document in media.documents"
            :key="document.id"
            class="media__document"
          >
            <!-- A link, not a button: it also works in a read-only area. -->
            <a
              href="#"
              class="media__link"
              @click.prevent="open(document.id)"
            >
              {{ document.name }}
            </a>
            <span class="media__size">{{ size(document.size_bytes) }}</span>
            <label class="media__check">
              <input
                type="checkbox"
                :checked="document.public"
                @change="togglePublic(document.id, $event.target as HTMLInputElement)"
              >
              Tonen op de productpagina
            </label>
            <UiButton
              variant="danger"
              :busy="submit.busy.value"
              @click="removeDocument(document.id)"
            >
              Verwijderen
            </UiButton>
          </li>
        </ul>
        <p
          v-else
          class="media__empty"
        >
          Nog geen PDF's.
        </p>
        <UiField
          v-slot="{ id, describedBy }"
          label="PDF toevoegen"
          hint="Hoogstens 5 PDF's van elk 10 MB. Bestanden met scripts of bijlagen worden geweigerd."
        >
          <input
            :id="id"
            class="media__file"
            type="file"
            accept="application/pdf"
            :aria-describedby="describedBy"
            @change="pickDocument"
          >
        </UiField>
        <div class="media__actions">
          <UiButton
            v-if="media && media.documents.length > 0"
            :busy="submit.busy.value"
            @click="readFromPdfs"
          >
            Specificaties uit PDF lezen
          </UiButton>
          <UiButton
            :busy="submit.busy.value"
            @click="lookUp"
          >
            Kenmerken opzoeken
          </UiButton>
        </div>
        <p
          v-if="specsNote"
          class="media__empty"
          role="status"
        >
          {{ specsNote }}
        </p>
        <ul
          v-if="specifications && specifications.length > 0"
          class="media__specs"
          aria-label="Specificaties"
        >
          <li
            v-for="row in specifications"
            :key="row.name"
          >
            <strong>{{ row.name }}:</strong> {{ row.value }}
          </li>
        </ul>
      </section>
    </div>
  </UiCard>
</template>

<style scoped>
.media {
  display: grid;
  gap: 24px;
}

.media__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.media__block {
  display: grid;
  gap: 12px;
}

.media__title {
  margin: 0;
  font-size: 1rem;
}

.media__image {
  max-width: 100%;
  height: auto;
  max-height: 240px;
  object-fit: contain;
  justify-self: start;
  border: 1px solid var(--color-border);
  border-radius: 4px;
}

.media__empty {
  margin: 0;
  color: var(--color-text-muted);
}

.media__file {
  box-sizing: border-box;
  max-width: 100%;
  min-height: var(--target-min);
  padding: 8px 0;
}

.media__documents {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.media__document {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}

.media__link {
  min-height: var(--target-min);
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-accent);
  font: inherit;
  text-align: left;
  text-decoration: underline;
  cursor: pointer;
  overflow-wrap: anywhere;
}

.media__specs {
  display: grid;
  gap: 4px;
  margin: 0;
  padding-left: 20px;
}

.media__size {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.media__check {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 24px;
}
</style>
