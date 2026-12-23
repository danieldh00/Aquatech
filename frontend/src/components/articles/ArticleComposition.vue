<script setup lang="ts">
import { computed } from 'vue'

import type { ArticleSummary, Composition } from '@/api/articles'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'
import { formatCents } from '@/utils/money'

import type { ArticleFormState, PartFormRow } from './article-form'
import ArticlePicker from './ArticlePicker.vue'

/** The block Samenstelling of a composed product (Melding: TAK-0373): its parts with quantity and prices. Saved with the article. */
const props = defineProps<{
  articleId: string
  amounts: Composition | null
  amountsError: string | null
  error: string | undefined
  busy: boolean
}>()
const emit = defineEmits<{ submit: [] }>()
const form = defineModel<ArticleFormState>('form', { required: true })

const columns = [
  { key: 'name', label: 'Artikel', sortable: false },
  { key: 'quantity', label: 'Aantal', width: 'small', sortable: false },
  { key: 'cost', label: 'Kostprijs per eenheid', align: 'right', sortable: false, right: 'gegevens.inkoopprijzen' },
  { key: 'sale', label: 'Verkoopprijs per eenheid', align: 'right', sortable: false, right: 'gegevens.artikelprijzen' },
  { key: 'total', label: 'Verkoop totaal', align: 'right', sortable: false, right: 'gegevens.artikelprijzen' },
  { key: 'actions', label: '', sortable: false },
] as const

/** The article itself and the parts already chosen cannot be picked again. */
const chosen = computed(() => [props.articleId, ...form.value.parts.map((row) => row.articleId)])
const lines = computed(() => new Map((props.amounts?.lines ?? []).map((line) => [line.article_id, line])))

function add(article: ArticleSummary): void {
  form.value.parts = [...form.value.parts, { articleId: article.id, code: article.code, name: article.name, unit: article.unit, quantity: '1' }]
}

function remove(row: PartFormRow): void {
  form.value.parts = form.value.parts.filter((part) => part.articleId !== row.articleId)
}
</script>

<template>
  <form
    novalidate
    @submit.prevent="emit('submit')"
  >
    <UiCard
      title="Samenstelling"
      start-open
    >
      <p class="muted">
        Alleen zichtbaar in beheer. Klanten zien dit niet in de webshop of op documenten.
      </p>
      <UiAlert
        v-if="error ?? amountsError"
        tone="error"
      >
        {{ error ?? amountsError }}
      </UiAlert>
      <UiTable
        :columns="columns"
        :rows="form.parts"
        :row-key="(row) => row.articleId"
        caption="Onderdelen van dit artikel"
        empty="Nog geen onderdelen."
      >
        <template #cell-name="{ row }">
          <RouterLink
            class="code"
            :to="{ name: 'article', params: { id: row.articleId } }"
          >
            {{ row.code }}
          </RouterLink>
          <span class="sub">{{ row.name }}{{ lines.get(row.articleId)?.archived ? ' (gearchiveerd)' : '' }}</span>
        </template>
        <template #cell-quantity="{ row }">
          <span class="quantity">
            <UiInput
              v-model="row.quantity"
              inputmode="decimal"
              autocomplete="off"
              :disabled="!can('artikelen.prijzen')"
              :aria-label="`Aantal ${row.code}`"
            />
            {{ row.unit }}
          </span>
        </template>
        <template #cell-cost="{ row }">
          {{ formatCents(lines.get(row.articleId)?.cost_price_cents ?? null) }}
        </template>
        <template #cell-sale="{ row }">
          {{ formatCents(lines.get(row.articleId)?.sale_price_cents ?? null) }}
        </template>
        <template #cell-total="{ row }">
          {{ formatCents(lines.get(row.articleId)?.sale_total_cents ?? null) }}
        </template>
        <template #cell-actions="{ row }">
          <UiButton
            v-if="can('artikelen.prijzen')"
            variant="danger"
            :aria-label="`${row.code} verwijderen`"
            @click="remove(row)"
          >
            Verwijderen
          </UiButton>
        </template>
      </UiTable>
      <ArticlePicker
        v-if="can('artikelen.prijzen')"
        class="picker"
        kind="any"
        label="+ Artikel toevoegen (code of naam)"
        :exclude-ids="chosen"
        @pick="add"
      />
      <div
        v-if="can('artikelen.prijzen')"
        class="card-actions"
      >
        <UiButton
          type="submit"
          variant="primary"
          :busy="busy"
        >
          Opslaan
        </UiButton>
      </div>
    </UiCard>
  </form>
</template>

<style scoped>
.muted {
  margin: 0 0 8px;
  color: var(--color-text-muted);
}

.code {
  text-decoration: underline;
}

.quantity {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-width: 7rem;
}

.picker {
  margin-top: 16px;
}

.card-actions {
  margin-top: 16px;
}
</style>
