<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { createCategory, deleteCategory, updateCategory, type Category } from '@/api/articles'
import FreightRuleCard from '@/components/articles/FreightRuleCard.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

import { toSort } from './indeling-sort'
import { can } from '@/session'
import { inputToCents, numberToInput } from '@/utils/money'

/**
 * Dialog of Artikelen > Indeling to add, change or delete a category (five levels). `editing` is the category being
 * changed (null = new); the form starts over every time the dialog opens. `saved` carries the message after a save.
 */

/** The deepest level a category can have (backend Category::MAX_LEVEL). */
const MAX_CATEGORY_LEVEL = 5

const props = defineProps<{ editing: Category | null; categories: Category[]; labels: Map<string, string> }>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ saved: [message: string] }>()

const form = ref({ name: '', parent_id: '', sort: '', minutes: '', archived: false })
const save = useSubmit()
const confirm = ref(false)
const minutesError = ref<string | undefined>()

/** Parents that can still take a child: levels 1 to 4 (never the category itself). */
const parentOptions = computed(() => [
  { value: '', label: 'Geen (hoofdcategorie)' },
  ...props.categories
    .filter((category) => category.level < MAX_CATEGORY_LEVEL && category.id !== props.editing?.id)
    .map((category) => ({ value: category.id, label: props.labels.get(category.id) ?? category.name })),
])
const generalError = computed(() => {
  const shownAtField = ['name', 'parent_id'].some((name) => save.fieldError(name) !== undefined)
  return shownAtField ? null : save.error.value
})

watch(open, (isOpen) => {
  if (!isOpen) return
  const category = props.editing
  form.value = {
    name: category?.name ?? '',
    parent_id: category?.parent_id ?? '',
    sort: category === null ? '' : String(category.sort),
    minutes: numberToInput(category?.install_minutes_hundredths),
    archived: category?.archived ?? false,
  }
  save.error.value = null
  save.fieldErrors.value = {}
  confirm.value = false
  minutesError.value = undefined
})

async function submit(): Promise<void> {
  const current = form.value
  const editing = props.editing
  const minutes = inputToCents(current.minutes)
  minutesError.value = minutes === undefined ? 'Geen geldig aantal minuten' : undefined
  if (minutes === undefined) return
  const input = { install_minutes_hundredths: minutes, name: current.name, parent_id: current.parent_id === '' ? null : current.parent_id, sort: toSort(current.sort), archived: editing === null ? false : current.archived }
  const ok = await save.run(() => (editing === null ? createCategory(input) : updateCategory(editing.id, input)))
  if (!ok) return
  open.value = false
  emit('saved', editing === null ? `Categorie ${current.name.trim()} is toegevoegd.` : `Categorie ${current.name.trim()} is opgeslagen.`)
}

async function remove(): Promise<void> {
  const editing = props.editing
  if (editing === null) return
  if (!confirm.value) {
    confirm.value = true
    return
  }
  const ok = await save.run(() => deleteCategory(editing.id))
  confirm.value = false
  if (!ok) return
  open.value = false
  emit('saved', `Categorie ${editing.name} is verwijderd.`)
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    :title="editing ? `${editing.name} bewerken` : 'Nieuwe categorie'"
  >
    <form
      id="category-form"
      novalidate
      @submit.prevent="submit"
    >
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          required
          :error="save.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="form.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Bovenliggende categorie"
          :error="save.fieldError('parent_id') ?? save.fieldError('category')"
        >
          <UiSelect
            :id="id"
            v-model="form.parent_id"
            :described-by="describedBy"
            :invalid="invalid"
            :options="parentOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Volgorde"
          hint="Lager komt eerder in de lijst."
          :error="save.fieldError('sort')"
        >
          <UiInput
            :id="id"
            v-model="form.sort"
            type="number"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Installatietijd per eenheid (min)"
          hint="Geldt voor artikelen in deze categorie zonder eigen tijd."
          :error="minutesError ?? save.fieldError('install_minutes_hundredths')"
        >
          <UiInput
            :id="id"
            v-model="form.minutes"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <label
          v-if="editing"
          class="check"
        >
          <input
            v-model="form.archived"
            type="checkbox"
          >
          <span>Gearchiveerd</span>
        </label>
        <UiAlert
          v-if="confirm"
          class="full"
          tone="warning"
        >
          De categorie wordt verwijderd. Klik nogmaals om te bevestigen.
        </UiAlert>
        <UiAlert
          v-if="generalError"
          class="full"
          tone="error"
        >
          {{ generalError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <FreightRuleCard
      v-if="editing"
      subject="categories"
      :subject-id="editing.id"
    />
    <template #actions>
      <UiButton
        v-if="editing && can('artikelen.volledig')"
        :variant="confirm ? 'danger' : 'secondary'"
        :busy="save.busy.value"
        @click="remove"
      >
        {{ confirm ? 'Ja, verwijderen' : 'Verwijderen' }}
      </UiButton>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="category-form"
        :busy="save.busy.value"
      >
        Opslaan
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.check {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 44px;
}
</style>
