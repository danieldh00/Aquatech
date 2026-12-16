<script setup lang="ts">
import { ref, watch } from 'vue'

import { updateAliases, type Article } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

import { allMessages } from './submit-errors'

/** Card "Oude nummers": the search names of an article as removable chips, saved as one list. */

const props = defineProps<{ article: Article }>()
const emit = defineEmits<{ saved: [article: Article] }>()

const aliases = ref<string[]>([])
const draft = ref('')
const submit = useSubmit()
const block = useDirtyBlock('Oude nummers', () => [aliases.value, draft.value])
/** True right after our own save; another block's save must not wipe what is typed here. */
let savedHere = false

/** Id of the article the rows belong to; a different article always replaces unsaved edits. */
let lastId: string | null = null

watch(() => props.article, (article) => {
  if (article.id === lastId && block.dirty.value && !savedHere) return
  lastId = article.id
  savedHere = false
  aliases.value = article.aliases.map((entry) => entry.alias)
  draft.value = ''
  block.markClean()
}, { immediate: true })

function add(): void {
  const value = draft.value.trim()
  if (value !== '' && !aliases.value.includes(value)) aliases.value = [...aliases.value, value]
  draft.value = ''
}

function remove(alias: string): void {
  aliases.value = aliases.value.filter((entry) => entry !== alias)
}

async function save(): Promise<void> {
  add()
  const result: { article: Article | null } = { article: null }
  const ok = await submit.run(async () => {
    result.article = await updateAliases(props.article.id, aliases.value)
  })
  if (ok && result.article !== null) {
    savedHere = true
    emit('saved', result.article)
  }
}
</script>

<template>
  <UiCard title="Oude nummers">
    <form
      novalidate
      class="aliases"
      @submit.prevent="save"
    >
      <UiAlert
        v-for="message in allMessages(submit.error.value, submit.fieldErrors.value)"
        :key="message"
        tone="error"
      >
        {{ message }}
      </UiAlert>
      <ul
        v-if="aliases.length > 0"
        class="aliases__chips"
      >
        <li
          v-for="alias in aliases"
          :key="alias"
          class="aliases__chip"
        >
          <span>{{ alias }}</span>
          <button
            type="button"
            class="aliases__remove"
            :aria-label="`${alias} verwijderen`"
            @click="remove(alias)"
          >
            ×
          </button>
        </li>
      </ul>
      <UiField
        v-slot="{ id, describedBy }"
        label="Oud nummer toevoegen"
        hint="Oude nummers en EAN's van leveranciers waarop je ook kunt zoeken."
      >
        <UiInput
          :id="id"
          v-model="draft"
          :described-by="describedBy"
          autocomplete="off"
          @keydown.enter.prevent="add"
        />
      </UiField>
      <div class="aliases__buttons">
        <UiButton @click="add">
          Toevoegen
        </UiButton>
        <UiButton
          type="submit"
          variant="primary"
          :busy="submit.busy.value"
        >
          Oude nummers opslaan
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.aliases {
  display: grid;
  gap: 12px;
}

.aliases__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.aliases__chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 4px 2px 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-pill);
  background: var(--color-column);
}

.aliases__remove {
  min-width: var(--target-min);
  min-height: var(--target-min);
  border: 0;
  background: transparent;
  color: var(--color-text-muted);
  font: inherit;
  font-size: 1.25rem;
  cursor: pointer;
}

.aliases__buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
