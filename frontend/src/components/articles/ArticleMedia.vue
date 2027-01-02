<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'

import {
  deleteDocument,
  downloadDocument,
  fetchMedia,
  setDocumentPublic,
  uploadDocument,
  type ArticleDocument,
  type ArticleMediaState,
} from '@/api/articleMedia'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { patiently } from '@/utils/patiently'
import { saveFile } from '@/utils/save-file'

import ArticleImages from './ArticleImages.vue'
import { allMessages } from './submit-errors'

/**
 * Card "Afbeelding en PDF's": the pictures of the article (ArticleImages) and up to five PDFs. A PDF is a download on the product page unless it is switched off (Melding: TAK-0644). Loaded lazily with the article screen.
 */

const props = defineProps<{ articleId: string; groupId?: string | null; specifications?: ReadonlyArray<{ name: string; value: string }> }>()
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

/** Whether the next PDFs are visible in the shop as soon as they are added. */
const showNew = ref(true)
/** Which file of how many is going up. */
const progress = ref('')
/** Why a chosen file was not added, one line per file. */
const refused = ref<string[]>([])
let closed = false
onBeforeUnmount(() => { closed = true })

function reason(caught: ApiError): string {
  return (caught instanceof ApiValidationError ? Object.values(caught.fieldErrors)[0]?.[0] : undefined) ?? caught.userMessage
}

/** The files go up one by one; one that is refused does not stop the others. */
async function pickDocuments(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const files = [...(input.files ?? [])]
  input.value = ''
  refused.value = []
  const isPublic = showNew.value
  await submit.run(async () => {
    for (const [index, file] of files.entries()) {
      if (closed) return
      progress.value = files.length > 1 ? `PDF ${String(index + 1)} van ${String(files.length)} wordt toegevoegd…` : 'De PDF wordt toegevoegd…'
      try {
        media.value = await patiently(() => uploadDocument(props.articleId, file, isPublic), { stopped: () => closed })
      } catch (caught) {
        if (!(caught instanceof ApiError)) throw caught
        refused.value.push(`${file.name}: ${reason(caught)}`)
      }
    }
  })
  progress.value = ''
}

/** What a customer sees of the PDF, in words and colour. */
function visibility(document: ArticleDocument): { text: string; tone: 'success' | 'warning' | 'neutral' } {
  if (document.public) return { text: 'Zichtbaar', tone: 'success' }
  if (document.publish_pending) return { text: 'Wordt zichtbaar', tone: 'warning' }
  return { text: 'Verborgen', tone: 'neutral' }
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

async function open(documentId: string, articleId = props.articleId): Promise<void> {
  await submit.run(async () => {
    const result = await downloadDocument(articleId, documentId)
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
        v-for="message in [...allMessages(submit.error.value, submit.fieldErrors.value), ...refused]"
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
            <UiPill :tone="visibility(document).tone">
              {{ visibility(document).text }}
            </UiPill>
            <label class="media__check">
              <input
                type="checkbox"
                :checked="document.public || document.publish_pending"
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
            <p
              v-if="document.public_problem !== ''"
              class="media__problem"
            >
              Niet zichtbaar in de webshop: {{ document.public_problem }}
            </p>
          </li>
        </ul>
        <p
          v-else
          class="media__empty"
        >
          Nog geen {{ media && media.group_documents.length > 0 ? 'eigen ' : '' }}PDF's.
        </p>
        <template v-if="groupId && media && media.group_documents.length > 0">
          <p class="media__empty">
            PDF's van het hoofdproduct. Die horen ook bij dit subartikel; je wijzigt ze bij het hoofdproduct.
          </p>
          <ul class="media__documents">
            <li
              v-for="document in media.group_documents"
              :key="document.id"
              class="media__document media__document--group"
            >
              <a
                href="#"
                class="media__link"
                @click.prevent="open(document.id, groupId)"
              >
                {{ document.name }}
              </a>
              <span class="media__size">{{ size(document.size_bytes) }}</span>
              <UiPill :tone="document.public ? 'success' : 'neutral'">
                {{ document.public ? 'Zichtbaar' : 'Verborgen' }}
              </UiPill>
            </li>
          </ul>
        </template>
        <label class="media__check">
          <input
            v-model="showNew"
            type="checkbox"
          >
          Nieuwe PDF's meteen tonen op de productpagina
        </label>
        <UiField
          v-slot="{ id, describedBy }"
          label="PDF's toevoegen"
          hint="Je kunt er meer tegelijk kiezen. Hoogstens 5 PDF's van elk 10 MB. Bestanden met scripts of bijlagen worden geweigerd."
        >
          <input
            :id="id"
            class="media__file"
            type="file"
            accept="application/pdf"
            multiple
            :disabled="submit.busy.value"
            :aria-describedby="describedBy"
            @change="pickDocuments"
          >
        </UiField>
        <p
          v-if="progress"
          class="media__empty"
          role="status"
        >
          {{ progress }}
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

.media__document + .media__document {
  padding-top: 8px;
  border-top: 1px solid var(--color-border);
}

.media__link {
  display: inline-flex;
  align-items: center;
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

.media__problem {
  flex-basis: 100%;
  margin: 0;
  color: var(--color-warn-text);
  font-size: 0.875rem;
}

.media__check {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 24px;
}
</style>
