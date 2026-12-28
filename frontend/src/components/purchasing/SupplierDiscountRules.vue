<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { categoryLabels, fetchCatalogue, type Category } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { fetchDiscountRules, updateDiscountRules, type DiscountRuleInput, type DiscountRules } from '@/api/supplierPrices'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'
import { rowKey } from '@/utils/row-key'

/**
 * Purchase discounts of a supplier per category or article (ADR 0127, Melding: TAK-0015). A price list with gross prices
 * uses, per article: the rule for the article, else for its category or the nearest parent category, else the discount
 * of the list or the supplier's default.
 */

const props = defineProps<{ supplierId: string }>()

interface RuleRow {
  kind: 'categorie' | 'artikel'
  categoryId: string
  articleCode: string
  pct: string
}

const loaded = ref<DiscountRules | null>(null)
const categories = ref<Category[]>([])
const rows = ref<RuleRow[]>([])
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const block = useDirtyBlock('Inkoopkortingen', () => rows.value)

const KINDS = [
  { value: 'categorie', label: 'Categorie' },
  { value: 'artikel', label: 'Artikel' },
]

const categoryOptions = computed(() => {
  const labels = categoryLabels(categories.value)
  const options = categories.value
    .filter((category) => !category.archived)
    .map((category) => ({ value: category.id, label: labels.get(category.id) ?? category.name }))
  return [{ value: '', label: 'Kies een categorie' }, ...options]
})

function fill(rules: DiscountRules): void {
  loaded.value = rules
  rows.value = rules.rules.map((rule) => ({
    kind: rule.category_id !== null ? 'categorie' : 'artikel',
    categoryId: rule.category_id ?? '',
    articleCode: rule.article_code ?? '',
    pct: rule.discount_pct.replace('.', ','),
  }))
  block.markClean()
}

onMounted(async () => {
  try {
    const [rules, catalogue] = await Promise.all([fetchDiscountRules(props.supplierId), fetchCatalogue()])
    categories.value = catalogue.categories
    fill(rules)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

function add(): void {
  rows.value = [...rows.value, { kind: 'categorie', categoryId: '', articleCode: '', pct: '' }]
}

function remove(index: number): void {
  rows.value = rows.value.filter((_, position) => position !== index)
}

/** Saves the rules as a whole; false when something is wrong, with the reason at the rule. */
async function save(): Promise<boolean> {
  notice.value = null
  const percentages = rows.value.map((row) => readNumber(row.pct))
  if (saving.refuse(Object.fromEntries(percentages.map((pct, index) => [`rules.${String(index)}.discount_pct`, pct === undefined && UNREADABLE_NUMBER])))) return false
  const input: DiscountRuleInput[] = rows.value.map((row, index) =>
    row.kind === 'categorie'
      ? { category_id: row.categoryId, discount_pct: percentages[index] ?? '' }
      : { article_code: row.articleCode.trim(), discount_pct: percentages[index] ?? '' },
  )
  const result: { saved: DiscountRules | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await updateDiscountRules(props.supplierId, input)
  })
  if (!ok || result.saved === null) return false
  fill(result.saved)
  notice.value = 'De kortingen zijn opgeslagen.'
  return true
}

// The dialog of the supplier saves typed rules together with the supplier.
defineExpose({ dirty: block.dirty, save })

/** The first error of a rule, its field or the rule itself. */
function errorOf(index: number, field: string): string | undefined {
  return saving.fieldError(`rules.${String(index)}.${field}`) ?? saving.fieldError(`rules.${String(index)}`)
}
</script>

<template>
  <section class="rules flow">
    <h3 class="subtitle">
      Inkoopkortingen per categorie of artikel
    </h3>
    <p class="muted">
      Voor prijslijsten met brutoprijzen. Een regel voor een artikel gaat voor een categorie; een categorie geldt ook voor
      haar subcategorieën. Zonder regel geldt de korting van de lijst of de standaardkorting
      <template v-if="loaded?.default_discount_pct">
        ({{ loaded.default_discount_pct.replace('.', ',') }}%)
      </template>.
    </p>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De kortingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <form
      v-else-if="loaded"
      novalidate
      @submit.prevent="save"
    >
      <div
        v-for="(row, index) in rows"
        :key="rowKey(row)"
        class="rule"
      >
        <UiField
          v-slot="{ id, describedBy }"
          label="Soort"
        >
          <UiSelect
            :id="id"
            :model-value="row.kind"
            :options="KINDS"
            :described-by="describedBy"
            @update:model-value="row.kind = $event === 'artikel' ? 'artikel' : 'categorie'"
          />
        </UiField>
        <UiField
          v-if="row.kind === 'categorie'"
          v-slot="{ id, describedBy, invalid }"
          label="Categorie"
          :error="errorOf(index, 'category_id')"
        >
          <UiSelect
            :id="id"
            v-model="row.categoryId"
            :options="categoryOptions"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-else
          v-slot="{ id, describedBy, invalid }"
          label="Artikelcode"
          :error="errorOf(index, 'article_code')"
        >
          <UiInput
            :id="id"
            v-model="row.articleCode"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Korting (%)"
          :error="errorOf(index, 'discount_pct')"
        >
          <UiInput
            :id="id"
            v-model="row.pct"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiButton
          variant="ghost"
          class="remove"
          :aria-label="`Kortingsregel ${String(index + 1)} weghalen`"
          @click="remove(index)"
        >
          Weghalen
        </UiButton>
      </div>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <div class="buttons">
        <UiButton @click="add">
          + Kortingsregel
        </UiButton>
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Kortingen opslaan
        </UiButton>
      </div>
    </form>
  </section>
</template>

<style scoped>
.rules {
  margin-top: 24px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.subtitle {
  margin: 0 0 8px;
  font-size: 1rem;
}

.muted {
  margin: 0 0 12px;
  color: var(--color-text-muted);
}

.rule {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  align-items: end;
  margin-bottom: 12px;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 12px;
}

@media (min-width: 640px) {
  .rule {
    grid-template-columns: minmax(0, 1fr) minmax(0, 2fr) minmax(0, 1fr) auto;
  }
}
</style>
