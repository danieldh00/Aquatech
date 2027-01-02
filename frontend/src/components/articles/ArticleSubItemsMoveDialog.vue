<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { mergeArticles } from '@/api/articleMerge'
import { fetchArticle, linkSubItems, type Article, type ArticleSummary } from '@/api/articles'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'

import ArticlePicker from './ArticlePicker.vue'
import { OPTION_VALUE_LABEL, OPTION_VALUE_PLACEHOLDER } from './optionValue'

type SubRow = Article['sub_items'][number]

/**
 * Dialog "Verplaatsen" of the Subartikelen card, for one or more rows (Melding: TAK-0647): they go in this order to another main product
 * or to a new one, each with its option value. All of them move or none; code, stock and prices stay. A new main product needs the
 * full right, like merging.
 */
const props = defineProps<{ group: Article; rows: readonly SubRow[] }>()
const emit = defineEmits<{ done: [] }>()
const open = defineModel<boolean>('open', { default: false })

const mode = ref<'existing' | 'new'>('existing')
const target = ref<ArticleSummary | null>(null)
const attribute = ref('')
const name = ref('')
const code = ref('')
const values = ref<Record<string, string>>({})
const busy = ref(false)
const error = ref<string | null>(null)

watch(open, (isOpen) => {
  if (!isOpen) return
  mode.value = 'existing'
  target.value = null
  name.value = ''
  code.value = ''
  values.value = Object.fromEntries(props.rows.map((row) => [row.id, Object.values(row.sub_values).join(' · ')]))
  error.value = null
}, { immediate: true })

const title = computed(() => (props.rows.length === 1 ? 'Subartikel verplaatsen' : `${String(props.rows.length)} subartikelen verplaatsen`))
const columns = [{ key: 'code', label: 'Code', sortable: false }, { key: 'value', label: OPTION_VALUE_LABEL, sortable: false }]

function messageOf(caught: unknown): string {
  if (caught instanceof ApiValidationError) return Object.values(caught.fieldErrors).flat().join(' ')
  return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
}

async function pick(article: ArticleSummary): Promise<void> {
  error.value = null
  try {
    attribute.value = (await fetchArticle(article.id)).options?.[0]?.name ?? 'Variant'
    target.value = article
  } catch (caught) {
    error.value = messageOf(caught)
  }
}

const problem = computed(() => {
  if (mode.value === 'existing' && target.value === null) return 'Kies het hoofdartikel waar de subartikelen naartoe gaan.'
  if (mode.value === 'new' && (name.value.trim() === '' || code.value.trim() === '')) return 'Vul de naam en de code van het nieuwe hoofdartikel in.'
  const empty = props.rows.find((row) => (values.value[row.id] ?? '').trim() === '')
  return empty === undefined ? null : `Vul de optiewaarde van ${empty.code} in.`
})

async function confirm(): Promise<void> {
  error.value = problem.value
  if (error.value !== null) return
  busy.value = true
  const ids = props.rows.map((row) => row.id)
  const given = Object.fromEntries(ids.map((id) => [id, (values.value[id] ?? '').trim()]))
  try {
    if (mode.value === 'existing' && target.value !== null) await linkSubItems(target.value.id, ids, attribute.value, given, true)
    else await mergeArticles({ ids, code: code.value.trim(), name: name.value.trim(), attribute_name: props.group.options?.[0]?.name ?? 'Variant', values: given, move: true })
    open.value = false
    emit('done')
  } catch (caught) {
    error.value = messageOf(caught)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    :title="title"
  >
    <div class="move">
      <div
        v-if="can('artikelen.volledig')"
        class="move__modes"
      >
        <label><input
          v-model="mode"
          type="radio"
          value="existing"
        > Bestaand hoofdartikel</label>
        <label><input
          v-model="mode"
          type="radio"
          value="new"
        > Nieuw hoofdartikel</label>
      </div>
      <template v-if="mode === 'existing'">
        <p v-if="target">
          Naar: <strong>{{ target.code }} {{ target.name }}</strong>
        </p>
        <ArticlePicker
          kind="group"
          label="Hoofdartikel zoeken"
          :exclude-ids="[group.id]"
          @pick="pick"
        />
      </template>
      <UiFormGrid v-else>
        <UiField
          v-slot="{ id }"
          label="Naam"
        >
          <UiInput
            :id="id"
            v-model="name"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Code"
        >
          <UiInput
            :id="id"
            v-model="code"
            autocomplete="off"
          />
        </UiField>
      </UiFormGrid>
      <UiTable
        :columns="columns"
        :rows="rows"
        :row-key="(row) => row.id"
        caption="Subartikelen die verplaatst worden"
      >
        <template #cell-value="{ row }">
          <UiInput
            :model-value="values[row.id] ?? ''"
            autocomplete="off"
            :aria-label="`Optiewaarde van ${row.code}`"
            :placeholder="OPTION_VALUE_PLACEHOLDER"
            @update:model-value="values[row.id] = $event"
          />
        </template>
      </UiTable>
      <p class="move__hint">
        Code, voorraad, prijzen, leveranciers, verpakkingen en historie blijven gelijk. De categorie wordt die van het hoofdartikel.
        Wat op het oude hoofdartikel zelf is ingesteld, zoals verzendklasse en gezamenlijke specificaties, gaat niet mee.
        <template v-if="rows.length === group.sub_items.length">
          {{ group.name }} houdt geen subartikelen over.
        </template>
      </p>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
    </div>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="busy"
        @click="confirm"
      >
        Verplaatsen
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.move {
  display: grid;
  gap: 12px;
}

.move p {
  margin: 0;
}

.move__modes {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
}

.move__hint {
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
