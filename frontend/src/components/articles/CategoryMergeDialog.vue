<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { categoryLabels, type Category } from '@/api/articles'
import { mergeCategories, previewCategoryMerge, type CategoryMergePreview } from '@/api/categoryMerge'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

/**
 * Dialog "Categorieën samenvoegen" (TAK-0195): the chosen categories merge into one target category. The target is any
 * category that is not itself (inside) a chosen one; the proposal is the common parent. A preview from the server shows
 * what disappears and how many main products and articles move before the admin confirms. Only for `beheer`.
 */
const props = defineProps<{ selected: readonly Category[]; categories: readonly Category[] }>()
const emit = defineEmits<{ done: [message: string] }>()
const open = defineModel<boolean>('open', { default: false })

const targetId = ref('')
const preview = ref<CategoryMergePreview | null>(null)
const previewError = ref<string | null>(null)
const busy = ref(false)
const error = ref<string | null>(null)
let previewRun = 0

const labels = computed(() => categoryLabels(props.categories))

/** The chosen categories and everything below them: they disappear or move, so none of them can be the target. */
const excluded = computed(() => {
  const gone = new Set(props.selected.map((category) => category.id))
  let grew = true
  while (grew) {
    grew = false
    for (const category of props.categories) {
      if (category.parent_id !== null && gone.has(category.parent_id) && !gone.has(category.id)) {
        gone.add(category.id)
        grew = true
      }
    }
  }
  return gone
})

const targetOptions = computed(() => [
  { value: '', label: 'Kies een categorie…' },
  ...props.categories
    .filter((category) => !excluded.value.has(category.id))
    .map((category) => ({ value: category.id, label: labels.value.get(category.id) ?? category.name })),
])

/** The parent all chosen categories share, else the parent of the first one; empty when that is not a possible target. */
function proposal(): string {
  const parents = new Set(props.selected.map((category) => category.parent_id))
  const parentId = parents.size === 1 ? [...parents][0] : props.selected[0]?.parent_id
  return parentId !== null && parentId !== undefined && !excluded.value.has(parentId) ? parentId : ''
}

watch(open, (isOpen) => {
  if (!isOpen) return
  error.value = null
  preview.value = null
  previewError.value = null
  targetId.value = proposal()
})

/** Asks the server what the merge would do whenever the target changes; an answer of an older choice is dropped. */
watch([targetId, open], async () => {
  preview.value = null
  previewError.value = null
  if (!open.value || targetId.value === '') return
  const run = ++previewRun
  try {
    const result = await previewCategoryMerge({ ids: props.selected.map((category) => category.id), target_id: targetId.value })
    if (run === previewRun) preview.value = result
  } catch (caught) {
    if (run === previewRun) previewError.value = refusal(caught)
  }
})

/** The Dutch reason of a refused preview: the messages of the fields, else the general message. */
function refusal(caught: unknown): string {
  if (caught instanceof ApiValidationError) {
    const reasons = Object.values(caught.fieldErrors).flat().join(' ')
    return reasons === '' ? caught.userMessage : reasons
  }
  return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
}

const names = (rows: readonly { name: string }[]): string => rows.map((row) => row.name).join(', ')

async function confirm(): Promise<void> {
  if (preview.value === null) return
  busy.value = true
  error.value = null
  try {
    const result = await mergeCategories({ ids: props.selected.map((category) => category.id), target_id: targetId.value })
    open.value = false
    emit('done', `${String(result.removed)} ${result.removed === 1 ? 'categorie is' : 'categorieën zijn'} samengevoegd met ${result.target}: ${String(result.groups)} ${result.groups === 1 ? 'hoofdproduct' : 'hoofdproducten'} en ${String(result.articles)} ${result.articles === 1 ? 'artikel' : 'artikelen'} verplaatst.`)
  } catch (caught) {
    error.value = refusal(caught)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Categorieën samenvoegen"
  >
    <p>
      {{ selected.length }} {{ selected.length === 1 ? 'categorie gaat' : 'categorieën gaan' }} op in één categorie: {{ names(selected) }}.
    </p>
    <UiField
      v-slot="{ id, describedBy, invalid }"
      label="Samenvoegen in"
      hint="Alleen deze categorie blijft bestaan. Kies bijvoorbeeld de gemeenschappelijke bovenliggende categorie."
      :error="previewError ?? undefined"
    >
      <UiSelect
        :id="id"
        v-model="targetId"
        :options="targetOptions"
        :described-by="describedBy"
        :invalid="invalid"
      />
    </UiField>
    <div
      v-if="preview"
      class="preview flow"
    >
      <p>
        <strong>{{ preview.groups }}</strong> {{ preview.groups === 1 ? 'hoofdproduct' : 'hoofdproducten' }} en <strong>{{ preview.articles }}</strong> {{ preview.articles === 1 ? 'artikel' : 'artikelen' }} gaan naar {{ preview.target.name }}.
      </p>
      <p v-if="preview.moved.length > 0">
        Onderliggende categorieën die onder {{ preview.target.name }} komen: {{ names(preview.moved) }}.
      </p>
      <p>Deze categorieën verdwijnen: {{ names(preview.removed) }}. Hun webshopadres stuurt door naar {{ preview.target.name }}.</p>
      <UiAlert
        v-if="preview.rules > 0"
        tone="warning"
      >
        Aan de samengevoegde categorieën hangen {{ preview.rules }} {{ preview.rules === 1 ? 'regel' : 'regels' }} (prijsfactor, kortingen, vracht, verzendklasse, installatietijd of kenmerken). Die vervallen: {{ preview.target.name }} houdt zijn eigen regels.
      </UiAlert>
      <p class="hint">
        Samenvoegen kan niet ongedaan worden gemaakt.
      </p>
    </div>
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="busy"
        :disabled="preview === null"
        @click="confirm"
      >
        Samenvoegen
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.preview {
  margin-top: 12px;
}

.hint {
  color: var(--color-text-muted);
}
</style>
