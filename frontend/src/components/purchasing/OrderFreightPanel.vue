<script setup lang="ts">
import { computed, ref } from 'vue'

import { bookOrderFreightInvoice, FREIGHT_SOURCES } from '@/api/freight'
import type { Order } from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents, inputToCents } from '@/utils/money'

/**
 * Freight in the cost price of a (partly) received order (ADR 0120): what it carries now and a form to book the freight
 * invoice of the carrier. The invoice replaces the amount of the slip or the estimate; several invoices add up.
 */

const props = defineProps<{ order: Order }>()
const emit = defineEmits<{ changed: [order: Order] }>()

const booking = useSubmit()
const notice = ref<string | null>(null)
const form = ref({ amount: '', carrier: '', number: '', date: '' })
const amountProblem = ref<string | null>(null)

const freight = computed(() => props.order.freight ?? null)

/** One line: what the cost price carries now and where it comes from. */
const summary = computed(() => {
  const current = freight.value
  if (current === null) return ''
  const source = current.invoices.length > 0
    ? `vrachtfactuur ${current.invoices.join(', ')}`
    : current.sources.map((key) => FREIGHT_SOURCES[key] ?? key).join(', ') || 'nog geen vracht'
  const declared = current.declared_cents === null ? '' : ` Op de bon stond ${formatCents(current.declared_cents)}${current.note ? `, ${current.note}` : ''}.`
  return `Nu in de kostprijs: ${formatCents(current.amount_cents)} (${source}).${declared} Een vrachtfactuur vervangt dit bedrag; de kostprijs van wat nog op voorraad is volgt meteen.`
})

/** Books the invoice on everything the order received. */
async function book(): Promise<void> {
  notice.value = null
  const cents = inputToCents(form.value.amount)
  amountProblem.value = cents === null || cents === undefined || cents < 1 ? 'Vul het bedrag van de vrachtfactuur in, bijvoorbeeld 45,50.' : null
  if (cents === null || cents === undefined || amountProblem.value !== null) return
  const result: { order: Order | null } = { order: null }
  const ok = await booking.run(async () => {
    result.order = await bookOrderFreightInvoice(props.order.id, {
      amount_cents: cents,
      carrier: form.value.carrier.trim(),
      invoice_number: form.value.number.trim(),
      invoice_date: form.value.date,
      note: '',
    })
  })
  if (ok && result.order) {
    notice.value = 'De vrachtfactuur is geboekt; de kostprijs is bijgewerkt.'
    form.value = { amount: '', carrier: '', number: '', date: '' }
    emit('changed', result.order)
  }
}
</script>

<template>
  <UiCard
    v-if="freight"
    title="Vracht in de kostprijs"
  >
    <div class="panel">
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="booking.error.value"
        tone="error"
      >
        {{ booking.error.value }}
      </UiAlert>
      <p class="summary">
        {{ summary }}
      </p>
      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Vrachtfactuur excl. btw (€)"
          :error="amountProblem ?? booking.fieldError('amount_cents')"
        >
          <UiInput
            :id="id"
            v-model="form.amount"
            inputmode="decimal"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Vervoerder"
          :error="booking.fieldError('carrier')"
        >
          <UiInput
            :id="id"
            v-model="form.carrier"
            maxlength="80"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Factuurnummer"
          :error="booking.fieldError('invoice_number')"
        >
          <UiInput
            :id="id"
            v-model="form.number"
            maxlength="60"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Factuurdatum"
          :error="booking.fieldError('invoice_date')"
        >
          <UiInput
            :id="id"
            v-model="form.date"
            type="date"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <div>
        <UiButton
          :busy="booking.busy.value"
          @click="book"
        >
          Vrachtfactuur boeken
        </UiButton>
      </div>
    </div>
  </UiCard>
</template>

<style scoped>
.panel {
  display: grid;
  gap: 12px;
}

.summary {
  margin: 0;
  color: var(--color-text-muted);
}
</style>
