<script setup lang="ts">
import { computed, ref } from 'vue'

import { fetchArticles, type ArticleSummary } from '@/api/articles'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

/**
 * Search field with a short result list to choose one article: either an article group ("main product") or a loose
 * article (not in a group, not archived, not a group), or any article that can be in stock (`any`: also a sub-article). The choice goes out as `pick`; nothing is saved here.
 * With `multiple` every result has a checkbox and "N toevoegen" sends the ticked ones as `pickMany`; the search stays (TAK-0647).
 */
const props = defineProps<{ kind: 'group' | 'loose' | 'any'; label: string; excludeIds?: readonly string[]; multiple?: boolean }>()
/** What the server lists per kind; it filters before the page is cut off at 25 (Melding: TAK-0391). */
const PICKS = { group: 'groep', loose: 'los', any: 'artikel' } as const
const emit = defineEmits<{ pick: [article: ArticleSummary]; pickMany: [articles: ArticleSummary[]] }>()

const search = ref('')
const found = ref<ArticleSummary[]>([])
const results = computed(() => found.value.filter((row) => !(props.excludeIds ?? []).includes(row.id)))
const ticked = ref<string[]>([])
const busy = ref(false)
const error = ref<string | null>(null)
const searched = ref(false)

/** Looks the text up on code, name, EAN and old number (the list's own search). */
async function find(): Promise<void> {
  if (search.value.trim() === '') return
  busy.value = true
  error.value = null
  try {
    const page = await fetchArticles({ search: search.value.trim(), show: 'actief', pick: PICKS[props.kind], perPage: 25 })
    found.value = page.data
    ticked.value = []
    searched.value = true
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}

function choose(article: ArticleSummary): void {
  emit('pick', article)
  found.value = []
  search.value = ''
  searched.value = false
}

function addTicked(): void {
  emit('pickMany', results.value.filter((row) => ticked.value.includes(row.id)))
  ticked.value = []
}
</script>

<template>
  <div class="picker flow">
    <UiField
      v-slot="{ id, describedBy }"
      :label="label"
    >
      <div class="picker__row">
        <UiInput
          :id="id"
          v-model="search"
          autocomplete="off"
          :described-by="describedBy"
          @keydown.enter.prevent="find"
        />
        <UiButton
          :busy="busy"
          @click="find"
        >
          Zoeken
        </UiButton>
      </div>
    </UiField>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <ul
      v-if="results.length > 0"
      class="picker__results"
    >
      <li
        v-for="article in results"
        :key="article.id"
      >
        <label
          v-if="multiple"
          class="picker__choice picker__tick"
        >
          <input
            v-model="ticked"
            type="checkbox"
            :value="article.id"
          >
          {{ article.code }} {{ article.name }}
        </label>
        <button
          v-else
          type="button"
          class="picker__choice"
          @click="choose(article)"
        >
          {{ article.code }} {{ article.name }}
        </button>
      </li>
    </ul>
    <p
      v-else-if="searched && found.length === 0"
      class="picker__none"
    >
      Niets gevonden.
    </p>
    <UiButton
      v-if="multiple && results.length > 0"
      :disabled="ticked.length === 0"
      @click="addTicked"
    >
      {{ ticked.length }} toevoegen
    </UiButton>
  </div>
</template>

<style scoped>
.picker__row {
  display: flex;
  gap: 8px;
}

/* The button keeps its width in a narrow dialog; the field gives way. */
.picker__row :deep(.ui-button) {
  flex: none;
}

.picker__row :deep(.ui-input) {
  min-width: 0;
}

.picker__results {
  margin: 4px 0 0;
  padding: 0;
  list-style: none;
  max-height: 10rem;
  overflow-y: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}

.picker__choice {
  width: 100%;
  padding: 6px 10px;
  border: 0;
  background: transparent;
  color: var(--color-text);
  text-align: left;
  cursor: pointer;
}

/* Together with the line height this keeps the row at least 24 px high to tick. */
.picker__tick {
  display: flex;
  gap: 8px;
  align-items: center;
  box-sizing: border-box;
}

.picker__tick input {
  width: 20px;
  height: 20px;
  margin: 0;
  flex: none;
  accent-color: var(--color-accent);
}

.picker__choice:hover {
  background: var(--color-popup-hover);
}

.picker__none {
  color: var(--color-text-muted);
}
</style>
