<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'

import { GROUP_LABELS, REVENUE_GROUPS, searchInvoiceArticles, VAT_RATES, type InvoiceArticleHit } from '@/api/invoices'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { centsToInput, formatCents } from '@/utils/money'

import { blankLine, type InvoiceForm, type LineForm } from './invoice-form'

/** Lines of a draft invoice with article search and the discount fields; amounts come from the server preview. */
const props = defineProps<{
  amounts: (number | null)[] | undefined
  fieldError: (field: string) => string | undefined
}>()
const lines = defineModel<LineForm[]>('lines', { required: true })
const form = defineModel<InvoiceForm>('form', { required: true })

const vatOptions = VAT_RATES.map((rate) => ({ value: String(rate), label: `${String(rate)}%` }))
const groupOptions = REVENUE_GROUPS.map((group) => ({ value: group, label: GROUP_LABELS[group] }))
const discountOptions = [{ value: 'pct', label: 'Percentage' }, { value: 'amount', label: 'Bedrag excl. btw' }]

// Article search: a hit becomes a new line with code, name, unit and sale price.
const articleSearch = ref('')
const articleResults = ref<InvoiceArticleHit[]>([])
let articleTimer: ReturnType<typeof setTimeout> | undefined

watch(articleSearch, (text) => {
  clearTimeout(articleTimer)
  if (text.trim().length < 2) {
    articleResults.value = []
    return
  }
  articleTimer = setTimeout(() => {
    searchInvoiceArticles(text.trim())
      .then((hits) => {
        articleResults.value = hits
      })
      .catch(() => {
        articleResults.value = []
      })
  }, 300)
})
onBeforeUnmount(() => {
  clearTimeout(articleTimer)
})

function pickArticle(hit: InvoiceArticleHit): void {
  const line = blankLine()
  line.article_id = hit.id
  line.code = hit.code ?? ''
  line.description = hit.name
  line.unit = hit.unit ?? ''
  line.price = centsToInput(hit.unit_price_cents)
  line.vat_rate = String(hit.vat_rate)
  const empty = lines.value.length === 1 && lines.value[0]?.description === '' && lines.value[0].price === ''
  lines.value = empty ? [line] : [...lines.value, line]
  articleSearch.value = ''
  articleResults.value = []
}

/** The amount of a line as the server calculated it while typing; empty lines have none. */
function amountOf(line: LineForm): number | null {
  const filled = lines.value.filter((candidate) => candidate.description.trim() !== '')
  const index = filled.indexOf(line)
  return index < 0 ? null : (props.amounts?.[index] ?? null)
}

function addLine(): void {
  lines.value.push(blankLine())
}

function removeLine(key: number): void {
  lines.value = lines.value.filter((line) => line.key !== key)
}

function lineError(index: number, field: string): string | undefined {
  return props.fieldError(`lines.${String(index)}.${field}`)
}
</script>

<template>
  <UiCard title="Regels">
    <UiAlert
      v-if="fieldError('lines')"
      tone="error"
    >
      {{ fieldError('lines') }}
    </UiAlert>
    <div class="iv-article">
      <UiField
        v-slot="{ id, describedBy }"
        label="Artikel zoeken"
        hint="Een artikel wordt een nieuwe regel."
      >
        <UiInput
          :id="id"
          v-model="articleSearch"
          type="search"
          :described-by="describedBy"
          placeholder="Code of naam"
          autocomplete="off"
        />
      </UiField>
      <ul
        v-if="articleResults.length > 0"
        class="iv-results"
      >
        <li
          v-for="hit in articleResults"
          :key="hit.id"
        >
          <UiButton
            variant="ghost"
            @click="pickArticle(hit)"
          >
            {{ hit.code ? `${hit.code} · ` : '' }}{{ hit.name }} · {{ formatCents(hit.unit_price_cents) }}
          </UiButton>
        </li>
      </ul>
    </div>
    <div class="iv-lines">
      <div
        v-for="(line, index) in lines"
        :key="line.key"
        class="iv-line"
      >
        <UiField
          v-slot="{ id, describedBy }"
          label="Code"
          :error="lineError(index, 'code')"
        >
          <UiInput
            :id="id"
            v-model="line.code"
            :described-by="describedBy"
            :maxlength="40"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="iv-line-description"
          label="Omschrijving"
          :error="lineError(index, 'description')"
        >
          <UiInput
            :id="id"
            v-model="line.description"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Aantal"
          :error="lineError(index, 'quantity')"
        >
          <UiInput
            :id="id"
            v-model="line.quantity"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Eenh."
          :error="lineError(index, 'unit')"
        >
          <UiInput
            :id="id"
            v-model="line.unit"
            :described-by="describedBy"
            :maxlength="12"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          :label="form.prices_incl ? 'Prijs incl.' : 'Prijs excl.'"
          :error="lineError(index, 'unit_price_cents')"
        >
          <UiInput
            :id="id"
            v-model="line.price"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Btw"
        >
          <UiSelect
            :id="id"
            v-model="line.vat_rate"
            :described-by="describedBy"
            :options="vatOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Omzetgroep"
        >
          <UiSelect
            :id="id"
            v-model="line.revenue_group"
            :described-by="describedBy"
            :options="groupOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id }"
          label="Totaal"
        >
          <output
            :id="id"
            class="iv-line-total"
          >{{ amountOf(line) === null ? '' : formatCents(amountOf(line)) }}</output>
        </UiField>
        <UiButton
          class="iv-line-remove"
          variant="ghost"
          aria-label="Regel verwijderen"
          @click="removeLine(line.key)"
        >
          ×
        </UiButton>
      </div>
    </div>
    <div class="iv-actions">
      <UiButton @click="addLine">
        Regel toevoegen
      </UiButton>
    </div>
    <UiFormGrid :columns="3">
      <UiField
        v-slot="{ id, describedBy }"
        label="Korting"
      >
        <UiSelect
          :id="id"
          v-model="form.discount_type"
          :described-by="describedBy"
          :options="discountOptions"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        :label="form.discount_type === 'amount' ? 'Kortingsbedrag' : 'Kortingspercentage'"
        :error="fieldError('discount_value')"
      >
        <UiInput
          :id="id"
          v-model="form.discount_value"
          inputmode="decimal"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Kortingstekst"
      >
        <UiInput
          :id="id"
          v-model="form.discount_note"
          :described-by="describedBy"
        />
      </UiField>
    </UiFormGrid>
  </UiCard>
</template>
