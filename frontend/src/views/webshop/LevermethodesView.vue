<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { categoryLabels, fetchCatalogue } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { fetchDeliveryRules, parseRulesText, rulesText, saveDeliveryRules, type DeliveryCategory } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

import CategoryRows, { type CategoryRow } from './CategoryRows.vue'

/**
 * Beheer > Webshop > Levermethodes (ADR 0093): which delivery methods are allowed per article category, with quantity
 * limits, as "dpd:1-99, pallet:100-". A rule of the article itself (Artikelen) goes first; pickup is always possible.
 */

const rows = ref<CategoryRow[]>([])
const categories = ref<{ value: string; label: string }[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const formError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

const rowErrors = computed(() => rows.value.map((_, index) => saving.fieldError(`categories.${String(index)}.category_id`) ?? saving.fieldError(`categories.${String(index)}.rules`)))

function fill(entries: DeliveryCategory[]): void {
  rows.value = entries.map((entry, index) => ({ key: index, category_id: entry.category_id, value: rulesText(entry.rules) }))
}

onMounted(async () => {
  try {
    const [entries, catalogue] = await Promise.all([fetchDeliveryRules(), fetchCatalogue()])
    const labels = categoryLabels(catalogue.categories)
    categories.value = catalogue.categories
      .filter((category) => !category.archived)
      .map((category) => ({ value: category.id, label: labels.get(category.id) ?? category.name }))
      .sort((left, right) => left.label.localeCompare(right.label, 'nl'))
    fill(entries)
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
  const entries: DeliveryCategory[] = []
  for (const row of filled) {
    const rules = parseRulesText(row.value)
    if (rules === null || rules.length === 0) {
      formError.value = 'Vul bij elke categorie minstens één regel in, bijvoorbeeld dpd:1-99 (methodes: dpd, eigen, pallet).'
      return
    }
    entries.push({ category_id: row.category_id, rules })
  }
  if (new Set(entries.map((entry) => entry.category_id)).size !== entries.length) {
    formError.value = 'Elke categorie mag maar één keer voorkomen.'
    return
  }
  const ok = await saving.run(async () => {
    fill(await saveDeliveryRules(entries))
  })
  if (ok) notice.value = 'De levermethodes zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="Levermethodes"
    subtitle="Welke bezorgmethodes per productcategorie mogen, met aantalgrenzen."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De levermethodes konden niet worden geladen: {{ loadError }}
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
      <UiCard title="Methodes per categorie">
        <p class="muted">
          Schrijf per methode het aantal (in de basiseenheid) van-tot, bijvoorbeeld <code>dpd:1-99, pallet:100-</code>.
          Een regel van het artikel of de artikelgroep gaat voor; de diepste categorie met regels telt. Afhalen kan altijd.
          Een gemengde winkelwagen gaat met de zwaarste methode mee.
        </p>
        <CategoryRows
          v-model="rows"
          :categories="categories"
          value-label="Toegestane methodes"
          placeholder="bijv. dpd:1-99, pallet:100-"
          :errors="rowErrors"
        />
      </UiCard>
      <div class="actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-end;
}
</style>
