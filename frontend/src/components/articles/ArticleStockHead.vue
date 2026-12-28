<script setup lang="ts">
import { computed, ref } from 'vue'

import { bookAssembly, bookMovement, MOVEMENT_KINDS, type AssemblyAction, type ManualKind, type StockArticle } from '@/api/stock'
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
import { createAttempt } from '@/utils/attempt'
import { formatCents, inputToCents } from '@/utils/money'
import { formatQuantity, inputToQuantity } from '@/utils/quantity'

/**
 * Top of the article screen, as in the old app: the five figure cards (in stock, reserved, available, location, value
 * at purchase price) and the card "Mutatie boeken" (receipt, count or correction by hand). A composed product also shows
 * how many pieces can still be made, and can be assembled or taken apart (Melding: TAK-0373).
 */

const props = defineProps<{ stock: StockArticle }>()
const emit = defineEmits<{ booked: [] }>()

// Without the extra action only a receipt (TAK-0350).
const movementOptions = MOVEMENT_KINDS.filter((kind) => (can('voorraad.correctie') ? ['ontvangst', 'correctie', 'telling'] : ['ontvangst']).includes(kind.value)).map((kind) => ({ value: kind.value, label: kind.label }))
const composed = computed(() => (props.stock.assembly ?? null) !== null)
const kindOptions = computed(() => [
  ...(composed.value ? [{ value: 'samenstellen', label: 'Samenstellen uit onderdelen' }, { value: 'uit_elkaar', label: 'Uit elkaar halen' }] : []),
  ...movementOptions,
])
const kind = ref<ManualKind | AssemblyAction>(composed.value ? 'samenstellen' : 'ontvangst')
const quantity = ref('')
const cost = ref('')
const note = ref('')
const localErrors = ref<Record<string, string>>({})
const notice = ref<string | null>(null)
const saving = useSubmit()
const attempt = createAttempt()

const stats = computed(() => [
  { value: `${formatQuantity(props.stock.on_hand)} ${props.stock.unit}`, label: 'op voorraad' },
  { value: formatQuantity(props.stock.reserved), label: `gereserveerd (${String(props.stock.reservations.length)} ${props.stock.reservations.length === 1 ? 'werkorder' : 'werkorders'})` },
  { value: formatQuantity(props.stock.available), label: 'beschikbaar' },
  { value: props.stock.location === '' ? '–' : props.stock.location, label: 'locatie' },
  ...(can('gegevens.inkoopprijzen') ? [{ value: props.stock.value_cents === 0 && !props.stock.value_complete ? '–' : `${formatCents(props.stock.value_cents)}${props.stock.value_complete ? '' : ' *'}`, label: 'waarde (inkoop)' }] : []),
  ...(props.stock.assembly ? [
    { value: String(props.stock.assembly.makeable), label: props.stock.assembly.limited_by === null ? 'nog te maken' : `nog te maken (eerst op: ${props.stock.assembly.limited_by})` },
    { value: String(props.stock.assembly.total), label: 'totaal leverbaar' },
  ] : []),
])

/** What a count must not leave out: goods of a job are added by the app, goods of an order explain why there is less. */
const offShelf = (type: 'job' | 'order'): string => (props.stock.off_shelf ?? []).filter((goods) => goods.type === type)
  .map((goods) => `${formatQuantity(goods.quantity)} bij ${type === 'job' ? 'werkorder' : 'bestelling'} ${goods.number}`).join(', ')
const countNotes = computed(() => {
  if (kind.value !== 'telling') return []
  const jobs = offShelf('job')
  const orders = offShelf('order')
  return [
    'Tel alleen wat er ligt; de telling geldt op het moment van boeken.',
    ...(jobs === '' ? [] : [`Uit het schap maar nog niet afgeboekt: ${jobs}. De app telt dit erbij.`]),
    ...(orders === '' ? [] : [`Wordt nu gepickt: hoogstens ${orders}. Kom je tekort, dan telt de app dat mee.`]),
  ]
})

const quantityLabel = computed(() => (kind.value === 'telling' ? 'Geteld aantal' : kind.value === 'correctie' ? 'Aantal (+ of −)' : 'Aantal'))

function errorOf(field: string): string | undefined {
  return localErrors.value[field] ?? saving.fieldError(field)
}

async function book(): Promise<void> {
  notice.value = null
  localErrors.value = {}
  if (kind.value === 'samenstellen' || kind.value === 'uit_elkaar') {
    await assemble(kind.value)
    return
  }
  const movement = kind.value
  const amount = inputToQuantity(quantity.value, kind.value === 'correctie')
  const unitCost = kind.value === 'ontvangst' ? inputToCents(cost.value) : null
  if (amount === null || amount === undefined) localErrors.value.quantity = 'Geef een geldig aantal.'
  if (unitCost === undefined) localErrors.value.unit_cost_cents = 'Geen geldig bedrag.'
  if (amount === null || amount === undefined || unitCost === undefined) return
  const reason = note.value.trim()
  const input = { kind: movement, quantity: amount, note: reason === '' ? null : reason, unit_cost_cents: unitCost }
  const key = attempt.keyFor(input)
  const ok = await saving.run(async () => {
    await bookMovement(props.stock.article_id, { ...input, client_id: key })
  })
  if (ok) booked('De mutatie is geboekt.')
}

/** Assembles whole pieces from the parts, or takes them apart: the parts move with it. */
async function assemble(action: AssemblyAction): Promise<void> {
  const pieces = quantity.value.trim()
  if (!/^[1-9]\d{0,5}$/.test(pieces)) {
    localErrors.value.quantity = 'Geef een heel aantal van 1 of meer.'
    return
  }
  const reason = note.value.trim()
  const input = { action, quantity: Number(pieces), note: reason === '' ? null : reason }
  const key = attempt.keyFor(input)
  const ok = await saving.run(async () => {
    await bookAssembly(props.stock.article_id, { ...input, client_id: key })
  })
  if (ok) booked(action === 'samenstellen' ? 'Samengesteld: de onderdelen zijn afgeboekt.' : 'Uit elkaar gehaald: de onderdelen liggen weer op voorraad.')
}

function booked(message: string): void {
  attempt.done()
  notice.value = message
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
      <UiAlert
        v-if="countNotes.length > 0"
        tone="info"
      >
        <p
          v-for="text in countNotes"
          :key="text"
          class="stock-note"
        >
          {{ text }}
        </p>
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
            @update:model-value="kind = $event as ManualKind | AssemblyAction"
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

<style scoped>
.stock-note {
  margin: 0;
}

.stock-note + .stock-note {
  margin-top: 8px;
}
</style>
