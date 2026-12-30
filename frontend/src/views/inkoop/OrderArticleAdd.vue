<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'

import { fetchArticles, type ArticleSummary } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

/** Adding articles: a search over the articles, only orderable ones (no group, not archived). */
/** `taken` tells whether the article is already a loose line on the order. */
const props = defineProps<{ taken: (article: ArticleSummary) => boolean }>()
const emit = defineEmits<{ add: [article: ArticleSummary]; error: [message: string] }>()

const SEARCH_DELAY_MS = 300

const articleSearch = ref('')
const articleResults = ref<ArticleSummary[]>([])
const articleSearching = ref(false)
let searchTimer: ReturnType<typeof setTimeout> | undefined
let searchNumber = 0

async function searchArticles(): Promise<void> {
  const text = articleSearch.value.trim()
  const current = ++searchNumber
  if (text === '') {
    articleResults.value = []
    return
  }
  articleSearching.value = true
  try {
    const page = await fetchArticles({ search: text, show: 'actief', perPage: 20 })
    if (current !== searchNumber) return
    articleResults.value = page.data.filter((article) => !article.is_group && !article.archived)
  } catch (error) {
    if (current === searchNumber) emit('error', error instanceof ApiError ? error.userMessage : 'Onbekende fout')
  } finally {
    if (current === searchNumber) articleSearching.value = false
  }
}

watch(articleSearch, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    void searchArticles()
  }, SEARCH_DELAY_MS)
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})

async function pick(article: ArticleSummary): Promise<void> {
  if (props.taken(article)) {
    emit('error', `${article.code} staat al op de order.`)
    return
  }
  // The app never orders it again by itself; a buyer still can (Melding: TAK-0589).
  if (article.phase_out === true && !(await askConfirm({ title: 'Uitlopend artikel', text: `${article.code} is uitlopend en wordt niet meer bijbesteld. Toch op deze order zetten?`, confirm: 'Toch toevoegen' }))) return
  emit('add', article)
  articleSearch.value = ''
  articleResults.value = []
}
</script>

<template>
  <div class="add">
    <UiField
      v-slot="{ id, describedBy }"
      label="Artikel toevoegen"
      hint="Zoek op code, naam of EAN; artikelgroepen en gearchiveerde artikelen staan er niet tussen."
    >
      <UiInput
        :id="id"
        v-model="articleSearch"
        type="search"
        :described-by="describedBy"
        autocomplete="off"
      />
    </UiField>
    <p
      v-if="articleSearching"
      class="muted"
      role="status"
    >
      Zoeken…
    </p>
    <ul
      v-else-if="articleResults.length > 0"
      class="results"
    >
      <li
        v-for="article in articleResults"
        :key="article.id"
      >
        <span><span class="code">{{ article.code }}</span> {{ article.name }}</span>
        <UiButton
          variant="ghost"
          :aria-label="`${article.code} toevoegen`"
          @click="pick(article)"
        >
          Toevoegen
        </UiButton>
      </li>
    </ul>
    <p
      v-else-if="articleSearch.trim() !== ''"
      class="muted"
    >
      Geen bestelbare artikelen gevonden.
    </p>
  </div>
</template>

<style scoped>
.code {
  font-weight: 600;
}

.muted {
  color: var(--color-text-muted);
}

.add {
  display: grid;
  gap: 8px;
}

.results {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.results li {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  padding: 4px 0;
  border-bottom: 1px solid var(--color-border);
}
</style>
