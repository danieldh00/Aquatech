<script setup lang="ts">
import { ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { DELIVERY_METHODS, fetchArticleDelivery, updateArticleDelivery, type ArticleDelivery, type DeliveryRule } from '@/api/articleDelivery'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { rowKey } from '@/utils/row-key'

/**
 * Card "Levermethode en levertijd" of an article (ADR 0093, Melding: TAK-0101): which delivery methods may carry the
 * article (a rule per method with a minimum and optional maximum quantity in the base unit) and an own lead time in
 * days. Without rules the article follows its artikelgroep, then its category (Beheer > Webshop > Levermethodes).
 */

const props = defineProps<{ articleId: string; inheritsFromGroup: boolean }>()

interface RuleRow {
  method: string
  min: string
  max: string
}

const MAX_RULES = 12
const loaded = ref<ArticleDelivery | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const rows = ref<RuleRow[]>([])
const leadMin = ref('')
const leadMax = ref('')
const localError = ref<string | null>(null)
const saving = useSubmit()
const block = useDirtyBlock('Levermethode en levertijd', () => [rows.value, leadMin.value, leadMax.value])

/** Fills the form from what the server sent. */
function fill(delivery: ArticleDelivery): void {
  loaded.value = delivery
  rows.value = delivery.delivery_rules.map((rule) => ({ method: rule.method, min: String(rule.min_qty), max: rule.max_qty === null ? '' : String(rule.max_qty) }))
  leadMin.value = delivery.lead_days_min === null ? '' : String(delivery.lead_days_min)
  leadMax.value = delivery.lead_days_max === null ? '' : String(delivery.lead_days_max)
  block.markClean()
}

watch(
  () => props.articleId,
  async (id) => {
    loadError.value = null
    notice.value = null
    try {
      fill(await fetchArticleDelivery(id))
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

function addRule(): void {
  if (rows.value.length < MAX_RULES) rows.value.push({ method: 'dpd', min: '1', max: '' })
}

function removeRule(index: number): void {
  rows.value.splice(index, 1)
}

/** A whole number from a field; null for empty, undefined for unreadable text. */
function wholeNumber(text: string): number | null | undefined {
  const trimmed = text.trim()
  if (trimmed === '') return null
  return /^\d{1,7}$/.test(trimmed) ? Number(trimmed) : undefined
}

async function save(): Promise<void> {
  notice.value = null
  localError.value = null
  const rules: DeliveryRule[] = []
  for (const row of rows.value) {
    const min = wholeNumber(row.min)
    const max = wholeNumber(row.max)
    if (min === undefined || min === null || max === undefined) {
      localError.value = 'Vul bij elke regel een heel aantal in voor minimaal en optioneel maximaal.'
      return
    }
    rules.push({ method: row.method as 'dpd' | 'eigen' | 'pallet', min_qty: min, max_qty: max })
  }
  const lowest = wholeNumber(leadMin.value)
  const highest = wholeNumber(leadMax.value)
  if (lowest === undefined || highest === undefined || (lowest === null) !== (highest === null)) {
    localError.value = 'Vul de levertijd in met zowel vanaf als tot, of laat beide leeg.'
    return
  }
  const result: { saved: ArticleDelivery | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await updateArticleDelivery(props.articleId, { delivery_rules: rules, lead_days_min: lowest, lead_days_max: highest })
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'De levermethode en levertijd zijn opgeslagen.'
}
</script>

<template>
  <UiCard
    v-if="loadError"
    title="Levermethode en levertijd"
  >
    <UiAlert tone="error">
      De levermethode kon niet worden geladen: {{ loadError }}
    </UiAlert>
  </UiCard>
  <form
    v-else-if="loaded"
    novalidate
    @submit.prevent="save"
  >
    <UiCard title="Levermethode en levertijd">
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="localError ?? (saving.error.value && Object.keys(saving.fieldErrors.value).length === 0 ? saving.error.value : null)"
        tone="error"
      >
        {{ localError ?? saving.error.value }}
      </UiAlert>
      <p class="muted">
        Een regel laat een levermethode toe voor dit aantal (in de basiseenheid). Alleen pallet toelaten kan voor zware of
        grote artikelen.
        <template v-if="inheritsFromGroup && rows.length === 0">
          Zonder eigen regels volgt dit subartikel de regels van zijn artikelgroep.
        </template>
        <template v-else-if="rows.length === 0">
          Zonder regels gelden de regels van de categorie, anders is elke methode toegestaan.
        </template>
      </p>

      <div
        v-for="(row, index) in rows"
        :key="rowKey(row)"
        class="rule"
      >
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Methode"
          >
            <UiSelect
              :id="id"
              v-model="row.method"
              :options="[...DELIVERY_METHODS]"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Vanaf aantal"
            :error="saving.fieldError(`delivery_rules.${index}.min_qty`)"
          >
            <UiInput
              :id="id"
              v-model="row.min"
              inputmode="numeric"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Tot aantal"
            hint="Leeg: geen maximum."
            :error="saving.fieldError(`delivery_rules.${index}.max_qty`)"
          >
            <UiInput
              :id="id"
              v-model="row.max"
              inputmode="numeric"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </UiFormGrid>
        <UiButton
          type="button"
          @click="removeRule(index)"
        >
          Regel verwijderen
        </UiButton>
      </div>
      <div class="actions">
        <UiButton
          type="button"
          :disabled="rows.length >= MAX_RULES"
          @click="addRule"
        >
          Regel toevoegen
        </UiButton>
      </div>

      <h3 class="subtitle">
        Eigen levertijd
      </h3>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Levertijd vanaf (dagen)"
          hint="Telt voor als het artikel niet op voorraad is, vóór de levertijd van de leverancier."
          :error="saving.fieldError('lead_days_min')"
        >
          <UiInput
            :id="id"
            v-model="leadMin"
            inputmode="numeric"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Levertijd tot (dagen)"
          :error="saving.fieldError('lead_days_max')"
        >
          <UiInput
            :id="id"
            v-model="leadMax"
            inputmode="numeric"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>

      <div class="actions">
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
        >
          Levermethode opslaan
        </UiButton>
      </div>
    </UiCard>
  </form>
</template>

<style scoped>
.rule {
  display: grid;
  gap: 8px;
  justify-items: start;
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--color-border);
}

.rule :deep(.ui-form-grid) {
  width: 100%;
}

.subtitle {
  margin: 16px 0 8px;
  font-size: 1rem;
}

.muted {
  margin: 0 0 8px;
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 12px;
}
</style>
