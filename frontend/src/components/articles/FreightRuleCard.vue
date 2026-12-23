<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { describeRule, fetchFreightRule, updateFreightRule, type FreightRule, type FreightRuleInput, type FreightSubject } from '@/api/freight'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'
import { inputToQuantity, quantityToInput } from '@/utils/quantity'

/**
 * Card "Vracht": the own freight rule of an article, article group or category (ADR 0120) and the rule that applies now.
 * Without an own rule the level above decides (artikelgroep, categorie, hoofdcategorie, standaardpercentage).
 */

const props = defineProps<{ subject: FreightSubject; subjectId: string }>()

const MODES = [
  { value: '', label: 'Geen eigen regel' },
  { value: 'percentage', label: 'Percentage van de inkoopwaarde' },
  { value: 'per_eenheid', label: 'Aantal per vrachteenheid' },
]

const loaded = ref<FreightRule | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const mode = ref<FreightRuleInput['mode']>('')
const pct = ref('')
const perQuantity = ref('')
const unit = ref('')
const saving = useSubmit()
const block = useDirtyBlock('Vracht in de kostprijs', () => [mode.value, pct.value, perQuantity.value, unit.value])

/** Fills the form from what the server sent. */
function fill(rule: FreightRule): void {
  loaded.value = rule
  mode.value = rule.rule.mode === 'percentage' || rule.rule.mode === 'per_eenheid' ? rule.rule.mode : ''
  pct.value = quantityToInput(rule.rule.pct)
  perQuantity.value = quantityToInput(rule.rule.per_quantity)
  unit.value = rule.rule.unit
  block.markClean()
}

watch(
  () => props.subjectId,
  async (id) => {
    loadError.value = null
    notice.value = null
    try {
      fill(await fetchFreightRule(props.subject, id))
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

const unitOptions = computed(() => [
  { value: '', label: 'Kies een eenheid' },
  ...(loaded.value?.settings.units ?? []).map((entry) => ({ value: entry.key, label: entry.label })),
])
const applies = computed(() => (loaded.value === null ? '' : describeRule(loaded.value.resolved, loaded.value.settings.units)))

async function save(): Promise<void> {
  notice.value = null
  const percentage = mode.value === 'percentage' ? readNumber(pct.value) : null
  const quantity = mode.value === 'per_eenheid' ? inputToQuantity(perQuantity.value) : null
  if (saving.refuse({ pct: percentage === undefined && UNREADABLE_NUMBER, per_quantity: quantity === undefined && UNREADABLE_NUMBER })) return
  const input: FreightRuleInput = {
    mode: mode.value,
    pct: percentage ?? null,
    per_quantity: quantity ?? null,
    unit: mode.value === 'per_eenheid' ? unit.value : '',
  }
  const result: { saved: FreightRule | null } = { saved: null }
  const ok = await saving.run(async () => {
    result.saved = await updateFreightRule(props.subject, props.subjectId, input)
  })
  if (!ok || result.saved === null) return
  fill(result.saved)
  notice.value = 'De vrachtregel is opgeslagen.'
}
</script>

<template>
  <UiCard title="Vracht">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De vrachtregel kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <form
      v-else-if="loaded"
      novalidate
      @submit.prevent="save"
    >
      <p class="muted">
        Nu geldt: {{ applies }}
      </p>
      <UiAlert
        v-if="loaded.resolved.warning"
        tone="warning"
      >
        {{ loaded.resolved.warning }}
      </UiAlert>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Eigen regel"
          :error="saving.fieldError('mode')"
        >
          <UiSelect
            :id="id"
            v-model="mode"
            :options="MODES"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-if="mode === 'percentage'"
          v-slot="{ id, describedBy, invalid }"
          label="Percentage"
          hint="Leeg: het standaardpercentage."
          :error="saving.fieldError('pct')"
        >
          <UiInput
            :id="id"
            v-model="pct"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <template v-if="mode === 'per_eenheid'">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Aantal per eenheid"
            hint="Bijv. 120 stuks per europallet."
            :error="saving.fieldError('per_quantity')"
          >
            <UiInput
              :id="id"
              v-model="perQuantity"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Vrachteenheid"
            :error="saving.fieldError('unit')"
          >
            <UiSelect
              :id="id"
              v-model="unit"
              :options="unitOptions"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </template>
      </UiFormGrid>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="saving.error.value && Object.keys(saving.fieldErrors.value).length === 0"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
        >
          Vrachtregel opslaan
        </UiButton>
      </div>
    </form>
  </UiCard>
</template>

<style scoped>
.muted {
  margin: 0 0 12px;
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-end;
  margin-top: 12px;
}
</style>
