<script setup lang="ts">
import { computed, watch } from 'vue'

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
    /** Layout of the old list screens: "Per pagina [25] 1–25 van 403" left, "‹ Vorige  Pagina 1 van 17  Volgende ›" right. */
    classic?: boolean
  }>(),
  { pageSizes: () => [25, 50, 100], unit: '', simple: false, classic: false },
)

const page = defineModel<number>('page', { default: 1 })
const pageSize = defineModel<number>('pageSize', { default: 25 })

const visible = computed(() => props.simple || props.classic || props.total > Math.min(...props.pageSizes))
const lastPage = computed(() => Math.max(1, Math.ceil(props.total / pageSize.value)))
const from = computed(() => (props.total === 0 ? 0 : (page.value - 1) * pageSize.value + 1))
const to = computed(() => Math.min(props.total, page.value * pageSize.value))
const sizeOptions = computed(() => props.pageSizes.map((size) => ({ value: String(size), label: props.classic ? String(size) : `${String(size)} per pagina` })))

// An old link or a shorter list can ask for a page that is not there (any more): show the last one.
watch(() => props.total, (total) => {
  if (total > 0 && page.value > lastPage.value) page.value = lastPage.value
}, { immediate: true })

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
    :class="{ 'ui-pager--classic': classic }"
    aria-label="Paginering"
  >
    <div
      v-if="classic"
      class="ui-pager__left"
    >
      <label class="ui-pager__size">Per pagina
        <UiSelect
          :model-value="String(pageSize)"
          :options="sizeOptions"
          aria-label="Aantal per pagina"
          @update:model-value="setPageSize"
        />
      </label>
      <p
        class="ui-pager__range"
        aria-live="polite"
      >
        {{ from }}–{{ to }} van {{ total }}{{ unit === '' ? '' : ` ${unit}` }}
      </p>
    </div>
    <p
      v-else
      class="ui-pager__range"
      aria-live="polite"
    >
      {{ from }}–{{ to }} van {{ total }}{{ unit === '' ? '' : ` ${unit}` }}
    </p>
    <div class="ui-pager__controls">
      <UiButton
        v-if="classic"
        :disabled="page <= 1"
        aria-label="Vorige pagina"
        @click="page -= 1"
      >
        ‹ Vorige
      </UiButton>
      <span
        v-if="classic"
        class="ui-pager__page"
      >Pagina {{ page }} van {{ lastPage }}</span>
      <UiButton
        v-if="classic"
        :disabled="page >= lastPage"
        aria-label="Volgende pagina"
        @click="page += 1"
      >
        Volgende ›
      </UiButton>
      <UiSelect
        v-if="!simple && !classic"
        :model-value="String(pageSize)"
        :options="sizeOptions"
        aria-label="Aantal per pagina"
        @update:model-value="setPageSize"
      />
      <UiButton
        v-if="!classic"
        :disabled="page <= 1"
        aria-label="Vorige pagina"
        @click="page -= 1"
      >
        Vorige
      </UiButton>
      <UiButton
        v-if="!classic"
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

.ui-pager__left,
.ui-pager__size {
  white-space: nowrap;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
}

.ui-pager__size :deep(select) {
  width: auto;
  min-width: 5rem;
}

.ui-pager__page {
  color: var(--color-text-muted);
  font-size: 13px;
}

.ui-pager--classic {
  margin: 10px 0;
}

.ui-pager__controls {
  align-items: center;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
