<script setup lang="ts">
import { computed } from 'vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents, numberToInput } from '@/utils/money'
import { blankPost, numberError, type RowForm } from './installation-form'
import { useCombinations } from './useCombinations'
import { useQuoteEditorContext, type LineForm } from './useQuoteEditor'

/** The combinations of a post from a template with choice fields (Melding: TAK-0367): number, articles, minutes and material. */
const props = defineProps<{ line: LineForm }>()

const { form, installation, locked } = useQuoteEditorContext()
const { articleFields, calcOf, lacksTime } = installation

const empty = blankPost('materiaal_werk')
const post = computed(() => props.line.post ?? empty)
const calc = computed(() => calcOf(props.line))
const { addRow, choose, failed, fields, optionsFor, partOf, removeRow, setQuantity } = useCombinations(() => post.value, { customerId: () => form.customer_id, locked, articleFields })

function withoutTime(row: RowForm): boolean {
  const main = partOf(row, post.value.time_choice)
  return main !== undefined && lacksTime(main)
}
</script>

<template>
  <UiAlert
    v-if="failed"
    tone="error"
  >
    De artikelen om uit te kiezen konden niet worden geladen. Herlaad de pagina.
  </UiAlert>
  <div
    v-for="(row, index) in post.rows"
    :key="row.key"
    class="qt-combination"
    role="group"
    :aria-label="`Combinatie ${String(index + 1)}`"
  >
    <UiField
      v-slot="{ id, invalid }"
      class="qt-combination__number"
      :label="`Aantal${post.unit ? ` (${post.unit})` : ''}`"
      :error="numberError(row.quantity)"
    >
      <UiInput
        :id="id"
        :model-value="row.quantity"
        :invalid="invalid"
        inputmode="decimal"
        :disabled="locked"
        @update:model-value="setQuantity(row, $event)"
      />
    </UiField>
    <div class="qt-combination__fields">
      <UiField
        v-for="choice in fields"
        :key="choice.key"
        v-slot="{ id, describedBy }"
        :label="choice.name"
        :status="partOf(row, choice.key) === undefined ? 'Nog kiezen' : optionsFor(row, choice).unlinked ? 'Niet gekoppeld aan deze keuze: alles staat in de lijst' : undefined"
      >
        <UiSelect
          :id="id"
          :model-value="partOf(row, choice.key)?.article_id ?? ''"
          :options="optionsFor(row, choice).list"
          :described-by="describedBy"
          :disabled="locked"
          @update:model-value="choose(row, choice, $event)"
        />
      </UiField>
    </div>
    <UiField
      v-slot="{ id }"
      class="qt-combination__number"
      label="Minuten"
    >
      <output
        :id="id"
        class="qt-line-total"
      >{{ calc?.rows[row.key] ? numberToInput(calc.rows[row.key]?.minutes_hundredths) : '–' }}</output>
    </UiField>
    <UiField
      v-slot="{ id }"
      class="qt-combination__number"
      label="Materiaal"
    >
      <output
        :id="id"
        class="qt-line-total"
      >{{ calc?.rows[row.key] ? formatCents(calc.rows[row.key]?.amount_cents) : '–' }}</output>
    </UiField>
    <UiButton
      v-if="!locked && post.rows.length > 1"
      class="qt-line-remove"
      variant="ghost"
      :aria-label="`Combinatie ${String(index + 1)} verwijderen`"
      @click="removeRow(row)"
    >
      ×
    </UiButton>
    <UiPill
      v-if="withoutTime(row)"
      class="qt-combination__note"
      tone="warning"
    >
      geen tijd
    </UiPill>
  </div>
  <div
    v-if="!locked"
    class="qt-actions"
  >
    <UiButton @click="addRow">
      + Andere combinatie
    </UiButton>
  </div>
</template>
