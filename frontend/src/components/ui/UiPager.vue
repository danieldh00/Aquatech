<script setup lang="ts">
import { computed } from 'vue'

import UiButton from './UiButton.vue'
import UiSelect from './UiSelect.vue'

/** Pager: "1–25 van 312", previous/next and a page-size choice. Hidden when everything fits the smallest size. */
const props = withDefaults(
  defineProps<{
    total: number
    pageSizes?: readonly number[]
    /** Word after the range ("1–2 van 2 klanten"). */
    unit?: string
    /** Like the old lists: always visible, without the page-size choice. */
    simple?: boolean
  }>(),
  { pageSizes: () => [25, 50, 100], unit: '', simple: false },
)

const page = defineModel<number>('page', { default: 1 })
const pageSize = defineModel<number>('pageSize', { default: 25 })

const visible = computed(() => props.simple || props.total > Math.min(...props.pageSizes))
const lastPage = computed(() => Math.max(1, Math.ceil(props.total / pageSize.value)))
const from = computed(() => (props.total === 0 ? 0 : (page.value - 1) * pageSize.value + 1))
const to = computed(() => Math.min(props.total, page.value * pageSize.value))
const sizeOptions = computed(() => props.pageSizes.map((size) => ({ value: String(size), label: `${String(size)} per pagina` })))

/** Changing the page size returns to the first page, so the user never lands past the end. */
function setPageSize(value: string): void {
  pageSize.value = Number(value)
  page.value = 1
}
</script>

<template>
  <nav
    v-if="visible"
    class="ui-pager"
    aria-label="Paginering"
  >
    <p
      class="ui-pager__range"
      aria-live="polite"
    >
      {{ from }}–{{ to }} van {{ total }}{{ unit === '' ? '' : ` ${unit}` }}
    </p>
    <div class="ui-pager__controls">
      <UiSelect
        v-if="!simple"
        :model-value="String(pageSize)"
        :options="sizeOptions"
        aria-label="Aantal per pagina"
        @update:model-value="setPageSize"
      />
      <UiButton
        :disabled="page <= 1"
        aria-label="Vorige pagina"
        @click="page -= 1"
      >
        Vorige
      </UiButton>
      <UiButton
        :disabled="page >= lastPage"
        aria-label="Volgende pagina"
        @click="page += 1"
      >
        Volgende
      </UiButton>
    </div>
  </nav>
</template>

<style scoped>
.ui-pager {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
  margin-top: 10px;
}

.ui-pager__range {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 13px;
}

.ui-pager__controls {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
