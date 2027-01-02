<script setup lang="ts">
import { ref, watch } from 'vue'

import { fetchRelated, updateRelated, type RelatedArticle } from '@/api/articleRelated'
import { fetchArticles } from '@/api/articles'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

import { allMessages } from './submit-errors'

/**
 * Card "Past bij" (module gerelateerde-artikelen): the articles the webshop shows next to this one. Search by code or
 * name, add up to the maximum, remove, save as one list. Only for an article group or a loose article.
 */

const props = defineProps<{ articleId: string }>()

const related = ref<RelatedArticle[]>([])
const max = ref(8)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const query = ref('')
const found = ref<RelatedArticle[]>([])
const searched = ref(false)
const submit = useSubmit()
const block = useDirtyBlock('Past bij', () => related.value.map((entry) => entry.id))

watch(
  () => props.articleId,
  async (id) => {
    loadError.value = null
    try {
      const list = await fetchRelated(id)
      related.value = list.related
      max.value = list.max
      block.markClean()
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

/** Looks up loose articles and groups (no sub-articles) that can still be added. */
async function search(): Promise<void> {
  notice.value = null
  const text = query.value.trim()
  if (text === '') return
  const page = await fetchArticles({ search: text, perPage: 10 })
  const chosen = new Set(related.value.map((entry) => entry.id))
  found.value = page.data
    .filter((entry) => entry.group_id === null && entry.id !== props.articleId && !chosen.has(entry.id))
    .map((entry) => ({ id: entry.id, code: entry.code, name: entry.name, archived: entry.archived }))
  searched.value = true
}

function add(entry: RelatedArticle): void {
  if (related.value.length >= max.value) return
  related.value = [...related.value, entry]
  found.value = found.value.filter((candidate) => candidate.id !== entry.id)
}

function remove(id: string): void {
  related.value = related.value.filter((entry) => entry.id !== id)
}

async function save(): Promise<void> {
  notice.value = null
  const result: { list: Awaited<ReturnType<typeof updateRelated>> | null } = { list: null }
  const ok = await submit.run(async () => {
    result.list = await updateRelated(props.articleId, related.value.map((entry) => entry.id))
  })
  if (!ok || result.list === null) return
  related.value = result.list.related
  block.markClean()
  notice.value = 'De Past bij-lijst is opgeslagen.'
}
</script>

<template>
  <UiCard
    title="Past bij"
    :help="`Deze artikelen staan in de webshop op de pagina van dit artikel, onder Past bij; hoogstens ${String(max)}. Andersom niet: wil je dit artikel ook bij een van hen tonen, zet het dan in de lijst van dat artikel.`"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De Past bij-lijst kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <form
      v-else
      novalidate
      class="related"
      @submit.prevent="save"
    >
      <UiAlert
        v-for="message in allMessages(submit.error.value, submit.fieldErrors.value)"
        :key="message"
        tone="error"
      >
        {{ message }}
      </UiAlert>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <ol
        v-if="related.length > 0"
        class="related__list"
      >
        <li
          v-for="entry in related"
          :key="entry.id"
          class="related__item"
        >
          <span><strong>{{ entry.code }}</strong> {{ entry.name }}<em v-if="entry.archived"> (gearchiveerd)</em></span>
          <button
            type="button"
            class="related__remove"
            :aria-label="`${entry.code} verwijderen`"
            @click="remove(entry.id)"
          >
            ×
          </button>
        </li>
      </ol>
      <UiField
        v-slot="{ id, describedBy }"
        label="Artikel zoeken"
        hint="Zoek op code of naam en kies het artikel."
      >
        <UiInput
          :id="id"
          v-model="query"
          :described-by="describedBy"
          autocomplete="off"
          @keydown.enter.prevent="search"
        />
      </UiField>
      <ul
        v-if="found.length > 0"
        class="related__found"
      >
        <li
          v-for="entry in found"
          :key="entry.id"
        >
          <UiButton
            :disabled="related.length >= max"
            @click="add(entry)"
          >
            {{ entry.code }} · {{ entry.name }}
          </UiButton>
        </li>
      </ul>
      <p
        v-else-if="searched"
        class="related__hint"
      >
        Geen artikel gevonden dat nog kan worden toegevoegd.
      </p>
      <div class="related__buttons">
        <UiButton @click="search">
          Zoeken
        </UiButton>
        <UiButton
          type="submit"
          variant="primary"
          :busy="submit.busy.value"
        >
          Past bij opslaan
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.related {
  display: grid;
  gap: 12px;
}

.related__hint {
  margin: 0;
  color: var(--color-text-muted);
}

.related__list,
.related__found {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.related__item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 4px 8px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
}

.related__remove {
  min-width: var(--target-min);
  min-height: var(--target-min);
  border: 0;
  background: none;
  font-size: 1.25rem;
  cursor: pointer;
}

.related__buttons {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}
</style>
