<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'

import {
  deleteDocument,
  downloadDocument,
  fetchMedia,
  setDocumentPublic,
  uploadDocument,
  type ArticleMediaState,
} from '@/api/articleMedia'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'

import ArticleImages from './ArticleImages.vue'
import { allMessages } from './submit-errors'

/**
 * Card "Afbeelding en PDF's": the pictures of the article (ArticleImages) and up to five PDFs, each of which can be shown as a download on the product page. Loaded lazily with the article screen.
 */

const props = defineProps<{ articleId: string; specifications?: ReadonlyArray<{ name: string; value: string }> }>()
const emit = defineEmits<{ image: [has: boolean] }>()

const media = ref<ArticleMediaState | null>(null)
const submit = useSubmit()

onMounted(() => { void load() })
watch(media, (state) => { if (state !== null) emit('image', state.images.length > 0) })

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

async function pickDocument(event: Event): Promise<void> {
  const file = chosen(event)
  if (file === null) return
  await submit.run(async () => {
    media.value = await uploadDocument(props.articleId, file)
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

      <ArticleImages
        v-if="media"
        v-model="media"
        :article-id="articleId"
      />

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
  grid-template-columns: minmax(0, 1fr);
  gap: 24px;
}

.media__block {
  display: grid;
  gap: 12px;
}

.media__title {
  margin: 0;
  font-size: 1rem;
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
