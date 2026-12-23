<script setup lang="ts">
import { computed, ref } from 'vue'

import { bookMovement, MOVEMENT_KINDS, type ManualKind, type StockArticle } from '@/api/stock'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { formatCents, inputToCents } from '@/utils/money'
import { formatQuantity, inputToQuantity } from '@/utils/quantity'

/**
 * Top of the article screen, as in the old app: the five figure cards (in stock, reserved, available, location, value
 * at purchase price) and the card "Mutatie boeken" (receipt, count or correction by hand).
 */

const props = defineProps<{ stock: StockArticle }>()
const emit = defineEmits<{ booked: [] }>()

// Without the extra action only a receipt (TAK-0350).
const kindOptions = MOVEMENT_KINDS.filter((kind) => (can('voorraad.correctie') ? ['ontvangst', 'correctie', 'telling'] : ['ontvangst']).includes(kind.value)).map((kind) => ({ value: kind.value, label: kind.label }))
const kind = ref<ManualKind>('ontvangst')
const quantity = ref('')
const cost = ref('')
const note = ref('')
const localErrors = ref<Record<string, string>>({})
const notice = ref<string | null>(null)
const saving = useSubmit()

const stats = computed(() => [
  { value: `${formatQuantity(props.stock.on_hand)} ${props.stock.unit}`, label: 'op voorraad' },
  { value: formatQuantity(props.stock.reserved), label: `gereserveerd (${String(props.stock.reservations.length)} ${props.stock.reservations.length === 1 ? 'werkorder' : 'werkorders'})` },
  { value: formatQuantity(props.stock.available), label: 'beschikbaar' },
  { value: props.stock.location === '' ? '–' : props.stock.location, label: 'locatie' },
  ...(can('gegevens.inkoopprijzen') ? [{ value: props.stock.value_cents === 0 && !props.stock.value_complete ? '–' : `${formatCents(props.stock.value_cents)}${props.stock.value_complete ? '' : ' *'}`, label: 'waarde (inkoop)' }] : []),
])

const quantityLabel = computed(() => (kind.value === 'telling' ? 'Geteld aantal' : kind.value === 'correctie' ? 'Aantal (+ of −)' : 'Aantal'))

function errorOf(field: string): string | undefined {
  return localErrors.value[field] ?? saving.fieldError(field)
}

async function book(): Promise<void> {
  notice.value = null
  localErrors.value = {}
  const amount = inputToQuantity(quantity.value, kind.value === 'correctie')
  const unitCost = kind.value === 'ontvangst' ? inputToCents(cost.value) : null
  if (amount === null || amount === undefined) localErrors.value.quantity = 'Geef een geldig aantal.'
  if (unitCost === undefined) localErrors.value.unit_cost_cents = 'Geen geldig bedrag.'
  if (amount === null || amount === undefined || unitCost === undefined) return
  const reason = note.value.trim()
  const ok = await saving.run(async () => {
    await bookMovement(props.stock.article_id, { kind: kind.value, quantity: amount, note: reason === '' ? null : reason, unit_cost_cents: unitCost })
  })
  if (!ok) return
  notice.value = 'De mutatie is geboekt.'
  quantity.value = ''
  cost.value = ''
  note.value = ''
  emit('booked')
}

/** Message for a failed save that has no field of its own. */
const failure = computed(() => saving.error.value)
</script>

<template>
  <UiStats
    :items="stats"
    label="Voorraad van dit artikel"
  />
  <UiCard title="Mutatie boeken">
    <form
      novalidate
      @submit.prevent="book"
    >
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="failure"
        tone="error"
      >
        {{ failure }}
      </UiAlert>
      <UiFormGrid :columns="4">
        <UiField
          v-slot="{ id, describedBy }"
          label="Soort"
        >
          <UiSelect
            :id="id"
            :model-value="kind"
            :described-by="describedBy"
            :options="kindOptions"
            @update:model-value="kind = $event as ManualKind"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          :label="quantityLabel"
          :error="errorOf('quantity')"
        >
          <UiInput
            :id="id"
            v-model="quantity"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-if="kind === 'ontvangst' && can('gegevens.inkoopprijzen')"
          v-slot="{ id, describedBy, invalid }"
          label="Inkoopprijs per eenheid (€)"
          hint="Leeg = huidige inkoopprijs."
          :error="errorOf('unit_cost_cents')"
        >
          <UiInput
            :id="id"
            v-model="cost"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          :label="kind === 'correctie' ? 'Reden' : 'Opmerking'"
          :required="kind === 'correctie'"
          :error="errorOf('note')"
        >
          <UiInput
            :id="id"
            v-model="note"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
            placeholder="Bijv. pakbon, leverancier of reden"
          />
        </UiField>
        <div class="full">
          <UiButton
            variant="primary"
            type="submit"
            :busy="saving.busy.value"
          >
            Boeken
          </UiButton>
        </div>
      </UiFormGrid>
    </form>
  </UiCard>
</template>
