<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { categoryLabels, fetchCatalogue } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { bpToPercent, fetchCategoryDiscounts, percentToBp, saveCategoryDiscounts, type CategoryDiscountRule } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

import CategoryRows, { type CategoryRow } from './CategoryRows.vue'

/**
 * Beheer > Webshop > Zakelijke kortingen (ADR 0045, 0122): a discount per article category for business customers.
 * The deepest category with a discount wins; an own business price of the article and a packaging with its own price
 * go first; wholesale takes the highest of tier, customer and category discount; private customers never get it.
 */

const rows = ref<CategoryRow[]>([])
const categories = ref<{ value: string; label: string }[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const formError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

const rowErrors = computed(() => rows.value.map((_, index) => saving.fieldError(`rules.${String(index)}.category_id`)))

function fill(rules: CategoryDiscountRule[]): void {
  rows.value = rules.map((rule, index) => ({ key: index, category_id: rule.category_id, value: bpToPercent(rule.discount_bp) }))
}

onMounted(async () => {
  try {
    const [rules, catalogue] = await Promise.all([fetchCategoryDiscounts(), fetchCatalogue()])
    const labels = categoryLabels(catalogue.categories)
    categories.value = catalogue.categories
      .filter((category) => !category.archived)
      .map((category) => ({ value: category.id, label: labels.get(category.id) ?? category.name }))
      .sort((left, right) => left.label.localeCompare(right.label, 'nl'))
    fill(rules)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

async function submit(): Promise<void> {
  notice.value = null
  formError.value = null
  const filled = rows.value.filter((row) => row.category_id !== '' || row.value.trim() !== '')
  if (filled.some((row) => row.category_id === '')) {
    formError.value = 'Kies bij elke regel een categorie.'
    return
  }
  const rules: CategoryDiscountRule[] = []
  for (const row of filled) {
    const bp = percentToBp(row.value)
    if (bp === null) {
      formError.value = 'Een korting is een percentage van 0,01 tot 90.'
      return
    }
    rules.push({ category_id: row.category_id, discount_bp: bp })
  }
  if (new Set(rules.map((rule) => rule.category_id)).size !== rules.length) {
    formError.value = 'Elke categorie mag maar één keer voorkomen.'
    return
  }
  const ok = await saving.run(async () => {
    fill(await saveCategoryDiscounts(rules))
  })
  if (ok) notice.value = 'De zakelijke kortingen zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="Zakelijke kortingen"
    subtitle="Geef zakelijke klanten een korting op een hele productcategorie. De korting geldt voor de prijzen in de webshop, de winkelwagen en de bestelling, en dus ook voor de factuur die daaruit volgt. Een subcategorie met een eigen korting gaat voor haar hoofdcategorie. Een artikel met een eigen zakelijke prijs (en een verpakking met een eigen prijs) houdt die prijs: de categoriekorting rekent alleen over de verkoopprijs. Bij een groothandelsklant telt de hoogste van staffelkorting, klantkorting en categoriekorting; ze worden niet opgeteld."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De kortingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loading">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="formError ?? saving.error.value"
      tone="error"
    >
      {{ formError ?? saving.error.value }}
    </UiAlert>

    <form
      v-if="!loading && !loadError"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Kortingen per categorie">
        <CategoryRows
          v-model="rows"
          :categories="categories"
          value-label="Korting (%)"
          value-hint="0,01 tot 90."
          inputmode="decimal"
          :errors="rowErrors"
          empty-text="Nog geen kortingen."
        >
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value"
          >
            Kortingen opslaan
          </UiButton>
        </CategoryRows>
      </UiCard>
    </form>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

</style>
