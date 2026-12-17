<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'

import { ApiError, ApiValidationError } from '@/api/errors'
import { fetchMergeSuggestions, mergeArticles, type MergeSuggestion } from '@/api/articleMerge'
import type { ArticleSummary } from '@/api/articles'
import ArticlePicker from '@/components/articles/ArticlePicker.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'

/**
 * Artikelen samenvoegen: loose articles that differ only in a size or colour become the sub-articles of one new
 * article group. Every proposal can be changed (code, name, option, a value per article, which articles join) before
 * it is merged. Merging keeps id, code, stock and prices of the articles; it cannot be undone automatically.
 * "Zelf samenstellen" (TAK-0081, TAK-0143) builds the same kind of proposal by hand: search loose articles and add them.
 */

interface Draft {
  suggestion: MergeSuggestion
  code: string
  name: string
  attribute: string
  values: Record<string, string>
  chosen: Record<string, boolean>
  busy: boolean
  error: string | null
  merged: { id: string; code: string } | null
}

const drafts = ref<Draft[]>([])
const loadError = ref<string | null>(null)
const loading = ref(true)

function toDraft(suggestion: MergeSuggestion): Draft {
  return reactive({
    suggestion,
    code: suggestion.code,
    name: suggestion.name,
    attribute: suggestion.attribute_name,
    values: Object.fromEntries(suggestion.items.map((item) => [item.id, item.value])),
    chosen: Object.fromEntries(suggestion.items.map((item) => [item.id, true])),
    busy: false,
    error: null,
    merged: null,
  })
}

/** The proposal put together by hand; it merges like any other. */
const manual = ref<Draft>(toDraft({ attribute_name: 'Maat', name: '', code: '', items: [] }))
const cards = computed(() => [manual.value, ...drafts.value])
const manualIds = computed(() => manual.value.suggestion.items.map((item) => item.id))

/** Adds a loose article from the search to the hand-made proposal, ticked, with an empty value to fill in. */
function addManual(article: ArticleSummary): void {
  const draft = manual.value
  if (draft.suggestion.items.some((item) => item.id === article.id)) return
  draft.suggestion.items.push({ id: article.id, code: article.code, name: article.name, value: '' })
  draft.values[article.id] = ''
  draft.chosen[article.id] = true
  draft.merged = null
}

/** After a hand-made merge, a fresh empty proposal for the next one (the result stays visible until then). */
function startManualAgain(): void {
  manual.value = toDraft({ attribute_name: 'Maat', name: '', code: '', items: [] })
}

async function load(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    drafts.value = (await fetchMergeSuggestions()).map(toDraft)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

onMounted(load)

function chosenIds(draft: Draft): string[] {
  return draft.suggestion.items.filter((item) => draft.chosen[item.id]).map((item) => item.id)
}

async function merge(draft: Draft): Promise<void> {
  const ids = chosenIds(draft)
  if (ids.length < 2) {
    draft.error = 'Kies minstens twee artikelen om samen te voegen.'
    return
  }
  draft.busy = true
  draft.error = null
  try {
    draft.merged = await mergeArticles({
      ids,
      code: draft.code.trim(),
      name: draft.name.trim(),
      attribute_name: draft.attribute.trim(),
      values: Object.fromEntries(ids.map((id) => [id, draft.values[id] ?? ''])),
    })
  } catch (error) {
    draft.error = error instanceof ApiValidationError ? Object.values(error.fieldErrors).flat().join(' ') : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    draft.busy = false
  }
}
</script>

<template>
  <UiPageHeader title="Artikelen samenvoegen" />
  <p class="intro">
    Losse artikelen die alleen in maat of kleur verschillen kunnen één artikelgroep worden. Id, code, voorraad en prijzen van de
    artikelen blijven zoals ze zijn; ze worden subartikelen. Samenvoegen kan niet automatisch ongedaan worden gemaakt.
  </p>
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De voorstellen konden niet worden geladen: {{ loadError }}
  </UiAlert>
  <p v-else-if="loading">
    Voorstellen laden…
  </p>
  <p
    v-else-if="drafts.length === 0"
    class="intro"
  >
    Geen voorstellen: er zijn geen losse artikelen waarvan de omschrijving alleen in maat of kleur verschilt. Stel ze hieronder zelf samen.
  </p>
  <div class="stack">
    <UiCard
      v-for="draft in cards"
      :key="draft === manual ? 'zelf' : draft.suggestion.code"
      :title="draft === manual ? 'Zelf samenstellen' : `${draft.suggestion.name} (${String(draft.suggestion.items.length)} artikelen)`"
    >
      <UiAlert
        v-if="draft.merged"
        tone="success"
      >
        Samengevoegd tot artikelgroep
        <RouterLink :to="{ name: 'article', params: { id: draft.merged.id } }">
          {{ draft.merged.code }}
        </RouterLink>.
      </UiAlert>
      <UiButton
        v-if="draft === manual && draft.merged"
        @click="startManualAgain"
      >
        Nog een samenstellen
      </UiButton>
      <template v-else-if="!draft.merged">
        <template v-if="draft === manual">
          <p class="intro">
            Zoek losse artikelen op code, omschrijving of EAN en voeg ze toe. Vanaf twee artikelen kun je samenvoegen.
          </p>
          <ArticlePicker
            kind="loose"
            label="Artikel zoeken"
            :exclude-ids="manualIds"
            @pick="addManual"
          />
        </template>
        <UiAlert
          v-if="draft.error"
          tone="error"
        >
          {{ draft.error }}
        </UiAlert>
        <div
          v-if="draft.suggestion.items.length > 0"
          class="row"
        >
          <label>Code artikelgroep<input
            v-model="draft.code"
            class="input"
            maxlength="40"
            autocomplete="off"
          ></label>
          <label>Omschrijving<input
            v-model="draft.name"
            class="input"
            maxlength="200"
            autocomplete="off"
          ></label>
          <label>Kenmerk<input
            v-model="draft.attribute"
            class="input"
            maxlength="40"
            autocomplete="off"
          ></label>
        </div>
        <!-- A wide table scrolls in its own box on a phone, never the page (TAK-0122). -->
        <div
          v-if="draft.suggestion.items.length > 0"
          class="table-scroll"
          data-layout-scroll-x
          tabindex="0"
          role="region"
          aria-label="Artikelen van dit voorstel"
        >
          <table class="grid">
            <thead>
              <tr>
                <th>Mee</th>
                <th>Code</th>
                <th>Omschrijving</th>
                <th>Waarde</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="item in draft.suggestion.items"
                :key="item.id"
              >
                <td>
                  <input
                    v-model="draft.chosen[item.id]"
                    type="checkbox"
                    :aria-label="`${item.code} meenemen`"
                  >
                </td>
                <td>{{ item.code }}</td>
                <td>{{ item.name }}</td>
                <td>
                  <input
                    v-model="draft.values[item.id]"
                    class="input"
                    maxlength="40"
                    :aria-label="`Waarde van ${item.code}`"
                  >
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <UiButton
          v-if="draft.suggestion.items.length > 0"
          variant="primary"
          :busy="draft.busy"
          @click="merge(draft)"
        >
          Samenvoegen
        </UiButton>
      </template>
    </UiCard>
  </div>
</template>

<style scoped>
.intro {
  color: var(--color-text-muted);
  max-width: 70ch;
}

.stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.table-scroll {
  overflow-x: auto;
  max-width: 100%;
}

.row {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 16px;
  margin-bottom: 12px;
}

.row label {
  display: grid;
  gap: 4px;
  flex: 1 1 200px;
}
</style>
