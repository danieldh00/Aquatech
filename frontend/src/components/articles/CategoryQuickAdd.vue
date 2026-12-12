<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { categoryLabels, createCategory, type Category } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Nieuwe categorie vanaf het artikelscherm (TAK-0016): kies een bestaande hoofdcategorie of maak er een, geef de
 * tweede categorie (en eventueel een derde) een naam. Alles wat nog niet bestaat wordt achter elkaar aangemaakt; het
 * deepste nieuwe niveau komt terug via `created`, zodat het artikel het meteen kan kiezen.
 */
const props = defineProps<{ categories: readonly Category[] }>()
const emit = defineEmits<{ created: [id: string] }>()

const NEW_MAIN = '__new__'
const open = ref(false)
const mainChoice = ref('')
const mainName = ref('')
const secondName = ref('')
const thirdName = ref('')
const save = useSubmit()
const problem = ref<string | null>(null)

const labels = computed(() => categoryLabels(props.categories))
const mainOptions = computed(() => [
  { value: '', label: 'Kies een hoofdcategorie' },
  ...props.categories
    .filter((category) => category.level === 1 && !category.archived)
    .map((category) => ({ value: category.id, label: category.name })),
  { value: NEW_MAIN, label: 'Nieuwe hoofdcategorie…' },
])
const secondOptions = computed(() => [
  { value: '', label: 'Nieuwe tweede categorie…' },
  ...props.categories
    .filter((category) => category.level === 2 && !category.archived && category.parent_id === mainChoice.value)
    .map((category) => ({ value: category.id, label: labels.value.get(category.id) ?? category.name })),
])
const secondChoice = ref('')

// Een andere hoofdcategorie maakt een eerder gekozen tweede categorie ongeldig.
watch(mainChoice, () => {
  secondChoice.value = ''
  secondName.value = ''
})

/** Maakt de ontbrekende niveaus aan en meldt het deepste id. */
async function submit(): Promise<void> {
  problem.value = null
  const main = mainChoice.value === NEW_MAIN ? mainName.value.trim() : mainChoice.value
  if (main === '') {
    problem.value = 'Kies een hoofdcategorie of geef een naam voor een nieuwe.'
    return
  }
  const wantsSecond = secondChoice.value === '' ? secondName.value.trim() : secondChoice.value
  if (wantsSecond === '' || (thirdName.value.trim() === '' && secondChoice.value !== '')) {
    problem.value = secondChoice.value === '' ? 'Geef de tweede categorie een naam.' : 'Er is niets nieuws: geef de derde categorie een naam of kies een nieuwe tweede categorie.'
    return
  }
  const result: { id: string | null } = { id: null }
  const ok = await save.run(async () => {
    let parentId = main
    if (mainChoice.value === NEW_MAIN) {
      parentId = (await createCategory({ name: main, parent_id: null, sort: null, archived: false })).id
      // Bij een latere fout niet nog eens dezelfde hoofdcategorie aanmaken.
      mainChoice.value = parentId
    }
    if (secondChoice.value === '') {
      parentId = (await createCategory({ name: secondName.value.trim(), parent_id: parentId, sort: null, archived: false })).id
      secondChoice.value = parentId
    } else {
      parentId = secondChoice.value
    }
    if (thirdName.value.trim() !== '') {
      parentId = (await createCategory({ name: thirdName.value.trim(), parent_id: parentId, sort: null, archived: false })).id
    }
    result.id = parentId
  })
  if (!ok || result.id === null) return
  emit('created', result.id)
  open.value = false
  mainChoice.value = ''
  mainName.value = ''
  secondChoice.value = ''
  secondName.value = ''
  thirdName.value = ''
}
</script>

<template>
  <div class="category-quick-add full">
    <UiButton
      v-if="!open"
      type="button"
      @click="open = true"
    >
      Nieuwe categorie aanmaken
    </UiButton>
    <fieldset
      v-else
      class="category-quick-add__box"
    >
      <legend>Nieuwe categorie</legend>
      <UiFormGrid>
        <UiField
          v-slot="{ id, describedBy }"
          label="Hoofdcategorie"
        >
          <UiSelect
            :id="id"
            v-model="mainChoice"
            :described-by="describedBy"
            :options="mainOptions"
          />
        </UiField>
        <UiField
          v-if="mainChoice === NEW_MAIN"
          v-slot="{ id, describedBy }"
          label="Naam nieuwe hoofdcategorie"
        >
          <UiInput
            :id="id"
            v-model="mainName"
            :described-by="describedBy"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-if="mainChoice !== '' && mainChoice !== NEW_MAIN"
          v-slot="{ id, describedBy }"
          label="Tweede categorie"
        >
          <UiSelect
            :id="id"
            v-model="secondChoice"
            :described-by="describedBy"
            :options="secondOptions"
          />
        </UiField>
        <UiField
          v-if="secondChoice === '' && mainChoice !== ''"
          v-slot="{ id, describedBy }"
          label="Naam nieuwe tweede categorie"
        >
          <UiInput
            :id="id"
            v-model="secondName"
            :described-by="describedBy"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-if="mainChoice !== ''"
          v-slot="{ id, describedBy }"
          label="Derde categorie (optioneel)"
          hint="Alleen invullen als het artikel in een derde niveau hoort."
        >
          <UiInput
            :id="id"
            v-model="thirdName"
            :described-by="describedBy"
            autocomplete="off"
          />
        </UiField>
        <UiAlert
          v-if="problem ?? save.error.value"
          class="full"
          tone="error"
        >
          {{ problem ?? save.error.value }}
        </UiAlert>
      </UiFormGrid>
      <div class="category-quick-add__actions">
        <UiButton
          type="button"
          @click="open = false"
        >
          Annuleren
        </UiButton>
        <UiButton
          type="button"
          variant="primary"
          :busy="save.busy.value"
          @click="submit"
        >
          Categorie aanmaken en kiezen
        </UiButton>
      </div>
    </fieldset>
  </div>
</template>

<style scoped>
.category-quick-add__box {
  min-width: 0;
  margin: 0;
  padding: 12px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
}

.category-quick-add__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 12px;
}
</style>
