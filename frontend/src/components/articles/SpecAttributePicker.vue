<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { attributeLabel, SPEC_TYPE_LABELS, type SpecAttribute } from '@/api/specifications'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

/**
 * Dialog to add several attributes to a category in one go (Melding: TAK-0630): search, tick, "4 kenmerken toevoegen".
 * What is ticked stays ticked while searching; "Alles selecteren" works on the attributes that are shown.
 */
const props = defineProps<{ attributes: SpecAttribute[] }>()
const emit = defineEmits<{ add: [attributeIds: string[]] }>()
const open = defineModel<boolean>('open', { default: false })

const search = ref('')
const selected = ref<string[]>([])

const shown = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/).filter((word) => word !== '')
  return props.attributes.filter((attribute) => words.every((word) => attributeLabel(attribute).toLowerCase().includes(word)))
})
const allShownSelected = computed(() => shown.value.length > 0 && shown.value.every((attribute) => selected.value.includes(attribute.id)))
const addLabel = computed(() => {
  if (selected.value.length === 0) return 'Toevoegen'
  return selected.value.length === 1 ? '1 kenmerk toevoegen' : `${String(selected.value.length)} kenmerken toevoegen`
})

watch(open, (isOpen) => {
  if (!isOpen) return
  search.value = ''
  selected.value = []
})

/** Ticks or clears every attribute that is shown; the ones hidden by the search stay as they are. */
function toggleShown(): void {
  const ids = shown.value.map((attribute) => attribute.id)
  const others = selected.value.filter((id) => !ids.includes(id))
  selected.value = allShownSelected.value ? others : [...others, ...ids]
}

/** In the order of the list, not in the order of ticking. */
function add(): void {
  const ids = props.attributes.map((attribute) => attribute.id).filter((id) => selected.value.includes(id))
  if (ids.length === 0) return
  emit('add', ids)
  open.value = false
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Kenmerken toevoegen"
  >
    <UiEmpty v-if="attributes.length === 0">
      Alle kenmerken staan al bij deze categorie. Maak een nieuw kenmerk aan onder "Alle kenmerken".
    </UiEmpty>
    <form
      v-else
      id="spec-attribute-picker"
      class="spec-picker"
      @submit.prevent="add"
    >
      <UiField
        v-slot="{ id, describedBy }"
        label="Zoeken"
      >
        <UiInput
          :id="id"
          v-model="search"
          type="search"
          autocomplete="off"
          :described-by="describedBy"
          @keydown.enter.prevent
        />
      </UiField>
      <UiEmpty v-if="shown.length === 0">
        Geen kenmerk gevonden.
      </UiEmpty>
      <template v-else>
        <label class="spec-picker__option spec-picker__option--all">
          <input
            type="checkbox"
            :checked="allShownSelected"
            @change="toggleShown"
          >
          Alles selecteren
        </label>
        <ul class="spec-picker__list">
          <li
            v-for="attribute in shown"
            :key="attribute.id"
          >
            <label class="spec-picker__option">
              <input
                v-model="selected"
                type="checkbox"
                :value="attribute.id"
              >
              <span>{{ attributeLabel(attribute) }} <span class="spec-picker__type">{{ SPEC_TYPE_LABELS[attribute.type] }}</span></span>
            </label>
          </li>
        </ul>
      </template>
    </form>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        v-if="attributes.length > 0"
        type="submit"
        form="spec-attribute-picker"
        variant="primary"
        :disabled="selected.length === 0"
      >
        {{ addLabel }}
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.spec-picker {
  display: grid;
  gap: 8px;
}

.spec-picker__list {
  max-height: 45vh;
  margin: 0;
  padding: 0;
  overflow-y: auto;
  list-style: none;
}

.spec-picker__option {
  display: flex;
  gap: 8px;
  align-items: center;
  min-height: 32px;
  cursor: pointer;
}

.spec-picker__type {
  color: var(--color-text-muted);
}

.spec-picker__option--all {
  border-bottom: 1px solid var(--color-border);
  font-weight: 600;
}
</style>
