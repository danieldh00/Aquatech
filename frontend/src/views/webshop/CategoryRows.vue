<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

/**
 * Rows of "category + one value" for the webshop settings in Beheer (discounts and delivery methods per category), as
 * the lists of the old Beheer screens: choose a category, fill in the value, remove the row.
 */

export interface CategoryRow {
  key: number
  category_id: string
  value: string
}

const props = defineProps<{
  categories: readonly { value: string; label: string }[]
  valueLabel: string
  valueHint?: string
  placeholder?: string
  /** Text when there are no rows. */
  emptyText?: string
  /** Label of the button that adds a row. */
  addLabel?: string
  inputmode?: 'text' | 'decimal'
  /** Error per row (same order as the rows). */
  errors?: readonly (string | undefined)[]
}>()

const rows = defineModel<CategoryRow[]>({ required: true })

let nextKey = Date.now()

function add(): void {
  rows.value = [...rows.value, { key: nextKey++, category_id: '', value: '' }]
}

function remove(key: number): void {
  rows.value = rows.value.filter((row) => row.key !== key)
}

function update(key: number, field: 'category_id' | 'value', value: string): void {
  rows.value = rows.value.map((row) => (row.key === key ? { ...row, [field]: value } : row))
}

const options = (): { value: string; label: string }[] => [{ value: '', label: 'Kies een categorie…' }, ...props.categories]
</script>

<template>
  <div class="category-rows">
    <p
      v-if="rows.length === 0"
      class="muted"
    >
      {{ emptyText ?? 'Nog geen regels.' }}
    </p>
    <div
      v-for="(row, index) in rows"
      :key="row.key"
      class="category-row"
    >
      <UiField
        v-slot="{ id, describedBy }"
        label="Categorie"
        :error="errors?.[index]"
      >
        <UiSelect
          :id="id"
          :model-value="row.category_id"
          :described-by="describedBy"
          :options="options()"
          @update:model-value="update(row.key, 'category_id', $event)"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        :label="valueLabel"
        :hint="valueHint"
      >
        <UiInput
          :id="id"
          :model-value="row.value"
          :described-by="describedBy"
          :placeholder="placeholder"
          :inputmode="inputmode ?? 'text'"
          autocomplete="off"
          @update:model-value="update(row.key, 'value', $event)"
        />
      </UiField>
      <div class="category-row__remove">
        <UiButton
          variant="danger"
          @click="remove(row.key)"
        >
          Verwijderen
        </UiButton>
      </div>
    </div>
    <div class="category-rows__actions">
      <UiButton
        :disabled="categories.length === 0"
        @click="add"
      >
        {{ addLabel ?? 'Categorie toevoegen' }}
      </UiButton>
      <slot />
    </div>
  </div>
</template>

<style scoped>
.category-rows {
  display: grid;
  gap: 14px;
}

.category-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px 16px;
  align-items: start;
  padding-bottom: 14px;
  border-bottom: 1px solid var(--color-border);
}

@media (min-width: 640px) {
  .category-row {
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto;
  }

  /* Line the button up with the inputs, under the labels. */
  .category-row__remove {
    padding-top: 1.6rem;
  }
}

.category-rows__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.muted {
  color: var(--color-text-muted);
}
</style>
