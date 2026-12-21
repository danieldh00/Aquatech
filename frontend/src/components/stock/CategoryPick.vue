<script setup lang="ts">
import { computed } from 'vue'

import { categoryLabels, type Category } from '@/api/articles'
import UiSelect from '@/components/ui/UiSelect.vue'

/**
 * Choose one or more categories (the ones below a chosen category are included by the server): a select adds a
 * category as a chip, the chip's button removes it. Used by "Voorraad boeken" and the new count.
 */
const props = defineProps<{ categories: readonly Category[]; id?: string; describedBy?: string }>()
const model = defineModel<string[]>({ default: () => [] })

const labels = computed(() => categoryLabels(props.categories))
const options = computed(() => [
  { value: '', label: model.value.length === 0 ? 'Kies een categorie…' : 'Categorie toevoegen…' },
  ...props.categories
    .filter((category) => !category.archived && !model.value.includes(category.id))
    .map((category) => ({ value: category.id, label: labels.value.get(category.id) ?? category.name })),
])

function add(id: string): void {
  if (id !== '' && !model.value.includes(id)) model.value = [...model.value, id]
}

function remove(id: string): void {
  model.value = model.value.filter((chosen) => chosen !== id)
}
</script>

<template>
  <div class="category-pick">
    <UiSelect
      :id="id"
      :model-value="''"
      :described-by="describedBy"
      :options="options"
      @update:model-value="add"
    />
    <ul
      v-if="model.length > 0"
      class="chips"
    >
      <li
        v-for="chosen in model"
        :key="chosen"
        class="chip"
      >
        <span>{{ labels.get(chosen) ?? chosen }}</span>
        <button
          type="button"
          class="chip__remove"
          :aria-label="`${labels.get(chosen) ?? 'Categorie'} verwijderen`"
          @click="remove(chosen)"
        >
          ×
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.category-pick {
  display: grid;
  gap: 8px;
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 2px 4px 2px 10px;
  border: 1px solid var(--color-border);
  border-radius: 999px;
  background: var(--color-column);
  font-size: 0.875rem;
}

.chip__remove {
  min-width: 24px;
  min-height: 24px;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: var(--color-text-muted);
  font: inherit;
  cursor: pointer;
}
</style>
