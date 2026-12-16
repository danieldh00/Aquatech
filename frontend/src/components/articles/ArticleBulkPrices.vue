<script setup lang="ts">
import { computed, ref } from 'vue'

import { applyBulkPrices, previewBulkPrices, type BulkPriceChanges, type BulkPriceMode, type BulkPricePreview, type BulkPriceSpec, type BulkPriceUnit } from '@/api/articleBulkPrices'
import { ApiError, ApiValidationError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents, formatFactor, inputToCents } from '@/utils/money'

/**
 * Dialog "Prijzen wijzigen" for the chosen articles: per field (inkoopprijs, verkoopprijs, factor) a choice of "Geen
 * verandering", "Wijzig naar", "Verhoog met" or "Verlaag met" (€ or %). Two steps: first a check with old and new per
 * article and a warning for deviating factors, then the change. Sale price and factor cannot be changed together.
 */
const props = defineProps<{ ids: readonly string[] }>()
const emit = defineEmits<{ done: [message: string] }>()

const open = defineModel<boolean>('open', { default: false })

interface FieldState {
  mode: '' | BulkPriceMode
  unit: BulkPriceUnit
  value: string
}

const MODES = [
  { value: '', label: 'Geen verandering' },
  { value: 'set', label: 'Wijzig naar' },
  { value: 'raise', label: 'Verhoog met' },
  { value: 'lower', label: 'Verlaag met' },
]
const UNITS = [
  { value: 'pct', label: '%' },
  { value: 'amount', label: '€' },
]

const fields = ref<Record<'cost' | 'sale' | 'factor', FieldState>>({
  cost: { mode: '', unit: 'pct', value: '' },
  sale: { mode: '', unit: 'pct', value: '' },
  factor: { mode: '', unit: 'pct', value: '' },
})
/** Y-m-d the new purchase price takes effect on; empty = at once. */
const costDate = ref('')
const preview = ref<BulkPricePreview | null>(null)
const busy = ref(false)
const error = ref<string | null>(null)

const LABELS = { cost: 'Inkoopprijs', sale: 'Verkoopprijs', factor: 'Factor' } as const

/** The changes as the server wants them, or an error text for an invalid value. */
function build(): { changes: BulkPriceChanges; problem: string | null } {
  const changes: BulkPriceChanges = {}
  for (const key of ['cost', 'sale', 'factor'] as const) {
    const state = fields.value[key]
    if (state.mode === '') continue
    const unit = state.mode === 'set' ? 'amount' : state.unit
    const text = state.value.trim()
    let value: string
    if (key !== 'factor' && unit === 'amount') {
      const cents = inputToCents(text)
      if (cents === undefined || cents === null || cents <= 0) return { changes, problem: `${LABELS[key]}: vul een bedrag groter dan 0 in.` }
      value = String(cents)
    } else {
      const number = Number(text.replace(',', '.'))
      if (text === '' || !Number.isFinite(number) || number <= 0) return { changes, problem: `${LABELS[key]}: vul een getal groter dan 0 in.` }
      value = String(number)
    }
    const spec: BulkPriceSpec = { mode: state.mode, unit, value }
    changes[key] = spec
  }
  if (changes.sale && changes.factor) return { changes, problem: 'Kies óf een verkoopprijs óf een factor: de verkoopprijs wordt dan uit de factor berekend.' }
  if (!changes.cost && !changes.sale && !changes.factor) return { changes, problem: 'Kies minstens één wijziging.' }
  return { changes, problem: null }
}

const nothingChosen = computed(() => Object.values(fields.value).every((state) => state.mode === ''))

function failure(caught: unknown): string {
  if (caught instanceof ApiValidationError) return Object.values(caught.fieldErrors).flat().join(' ')
  return caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
}

async function check(): Promise<void> {
  const { changes, problem } = build()
  error.value = problem
  if (problem !== null) return
  busy.value = true
  try {
    preview.value = await previewBulkPrices(props.ids, changes, costDate.value)
  } catch (caught) {
    error.value = failure(caught)
  } finally {
    busy.value = false
  }
}

async function commit(): Promise<void> {
  const { changes } = build()
  busy.value = true
  error.value = null
  try {
    const applied = await applyBulkPrices(props.ids, changes, costDate.value)
    open.value = false
    emit('done', `${String(applied.done)} ${applied.done === 1 ? 'artikel' : 'artikelen'} ${applied.scheduled ? `ingepland op ${costDate.value}` : 'aangepast'}${applied.skipped > 0 ? `, ${String(applied.skipped)} overgeslagen` : ''}.`)
  } catch (caught) {
    error.value = failure(caught)
  } finally {
    busy.value = false
  }
}

/** Starts again from step one with empty fields. */
function reset(): void {
  fields.value = { cost: { mode: '', unit: 'pct', value: '' }, sale: { mode: '', unit: 'pct', value: '' }, factor: { mode: '', unit: 'pct', value: '' } }
  costDate.value = ''
  preview.value = null
  error.value = null
}

defineExpose({ reset })

function money(cents: number | null): string {
  return cents === null ? '–' : formatCents(cents)
}

function step(row: { before: number | string | null; after: number | string | null }): string {
  return row.before === row.after ? 'gelijk' : 'wijzigt'
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Prijzen wijzigen"
  >
    <template v-if="preview === null">
      <p class="hint">
        {{ ids.length }} {{ ids.length === 1 ? 'artikel' : 'artikelen' }} gekozen. Alleen wat je kiest verandert; je ziet eerst een controle.
      </p>
      <form
        id="article-bulk-prices-form"
        novalidate
        @submit.prevent="check"
      >
        <div
          v-for="key in (['cost', 'sale', 'factor'] as const)"
          :key="key"
          class="line"
        >
          <UiField
            v-slot="{ id, describedBy }"
            :label="LABELS[key]"
          >
            <UiSelect
              :id="id"
              v-model="fields[key].mode"
              :described-by="describedBy"
              :options="MODES"
            />
          </UiField>
          <template v-if="fields[key].mode !== ''">
            <UiField
              v-slot="{ id, describedBy }"
              label="Waarde"
            >
              <UiInput
                :id="id"
                v-model="fields[key].value"
                inputmode="decimal"
                autocomplete="off"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-if="fields[key].mode !== 'set' && key !== 'factor'"
              v-slot="{ id, describedBy }"
              label="In"
            >
              <UiSelect
                :id="id"
                v-model="fields[key].unit"
                :described-by="describedBy"
                :options="UNITS"
              />
            </UiField>
          </template>
        </div>
        <UiField
          v-if="fields.cost.mode !== ''"
          v-slot="{ id, describedBy }"
          label="Inkoopprijs gaat in op"
          hint="Leeg = direct. Een latere datum plant de nieuwe inkoopprijs in; de verkoopprijs op factor volgt dan."
        >
          <UiInput
            :id="id"
            v-model="costDate"
            type="date"
            :described-by="describedBy"
          />
        </UiField>
        <UiAlert
          v-if="error"
          tone="error"
        >
          {{ error }}
        </UiAlert>
      </form>
    </template>
    <template v-else>
      <UiAlert tone="info">
        {{ preview.changing }} {{ preview.changing === 1 ? 'artikel verandert' : 'artikelen veranderen' }}<template v-if="preview.skipped > 0">, {{ preview.skipped }} blijven staan</template>.
        <template v-if="preview.scheduled && preview.cost_effective_on"> De nieuwe inkoopprijs gaat in op {{ preview.cost_effective_on }}; "Inkoop straks" en de verkoopprijs op factor gelden vanaf dan.</template>
      </UiAlert>
      <UiAlert
        v-if="preview.deviating.items.length > 0"
        tone="warning"
      >
        {{ preview.deviating.items.length }} {{ preview.deviating.items.length === 1 ? 'artikel heeft' : 'artikelen hebben' }} een andere factor dan de rest ({{ formatFactor(preview.deviating.common) }}):
        {{ preview.deviating.items.slice(0, 5).map((item) => `${item.code} (${formatFactor(item.factor)})`).join(', ') }}<template v-if="preview.deviating.items.length > 5"> en meer</template>.
      </UiAlert>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <div class="table-scroll">
        <table class="grid">
          <thead>
            <tr>
              <th>Artikel</th>
              <th>Inkoop nu</th>
              <th>Inkoop straks</th>
              <th>Verkoop nu</th>
              <th>Verkoop straks</th>
              <th>Factor</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in preview.rows"
              :key="row.id"
            >
              <td>{{ row.code }} {{ row.name }}<br><span
                v-if="row.skip"
                class="skip"
              >{{ row.skip }}</span></td>
              <td>{{ money(row.before.cost) }}</td>
              <td :class="step({ before: row.before.cost, after: row.after.cost })">
                {{ money(row.after.cost) }}
              </td>
              <td>{{ money(row.before.sale) }}</td>
              <td :class="step({ before: row.before.sale, after: row.after.sale })">
                {{ money(row.after.sale) }}
              </td>
              <td>{{ row.before.factor === null ? '–' : formatFactor(row.before.factor) }}<template v-if="row.after.factor !== row.before.factor"> → {{ row.after.factor === null ? '–' : formatFactor(row.after.factor) }}</template></td>
            </tr>
          </tbody>
        </table>
      </div>
      <p
        v-if="preview.changing + preview.skipped > preview.rows.length"
        class="hint"
      >
        De eerste {{ preview.rows.length }} regels worden getoond; de aantallen gelden voor alle artikelen.
      </p>
    </template>
    <template #actions>
      <UiButton @click="open = false">
        Annuleren
      </UiButton>
      <UiButton
        v-if="preview !== null"
        @click="preview = null"
      >
        Terug
      </UiButton>
      <UiButton
        v-if="preview === null"
        type="submit"
        form="article-bulk-prices-form"
        variant="primary"
        :busy="busy"
        :disabled="nothingChosen"
      >
        Controleren
      </UiButton>
      <UiButton
        v-else
        variant="primary"
        :busy="busy"
        :disabled="preview.changing === 0"
        @click="commit"
      >
        Doorvoeren
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.hint {
  color: var(--color-text-muted);
}

.line {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: flex-end;
  margin-bottom: 12px;
}

.table-scroll {
  overflow-x: auto;
}

.wijzigt {
  font-weight: 600;
}

.skip {
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
