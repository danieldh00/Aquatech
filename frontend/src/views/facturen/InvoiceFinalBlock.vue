<script setup lang="ts">
import { ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { invoiceDate, momentDate, statusTone, type Invoice } from '@/api/invoices'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'
import { formatCents } from '@/utils/money'

/** The read-only body of a final invoice: status, customer, payment and lines. */
const props = defineProps<{ invoice: Invoice; busy?: boolean }>()
const emit = defineEmits<{ followUp: [changes: { handed_over?: boolean; no_reminder_until?: string | null }] }>()
const paidDate = defineModel<string>('paidDate', { required: true })

/** The date is saved with its own button: a half-typed date must not start or end a pause. */
const pausedUntil = ref('')
watch(() => props.invoice.no_reminder_until, (day) => {
  pausedUntil.value = day ?? ''
}, { immediate: true })

const lineColumns = [
  { key: 'code', label: 'Code' },
  { key: 'description', label: 'Omschrijving' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'unit', label: 'Eenh.' },
  { key: 'price', label: 'Prijs excl.', align: 'right' as const },
  { key: 'vat', label: 'Btw', align: 'right' as const },
  { key: 'group', label: 'Omzetgroep' },
  { key: 'amount', label: 'Totaal', sortKey: 'amount_cents', align: 'right' as const },
]
</script>

<template>
  <div class="iv-meta">
    <UiPill :tone="statusTone(invoice)">
      {{ invoice.overdue ? 'Te laat' : invoice.status_label }}
    </UiPill>
    <p class="iv-sub">
    Datum {{ invoiceDate(invoice.invoice_date) }} · vervalt {{ invoiceDate(invoice.due_date) }}<template v-if="invoice.sent_to"> · verstuurd naar {{ invoice.sent_to }}</template><template v-if="invoice.credit_of_number"> · creditering van {{ invoice.credit_of_number }}</template>
  </p>
  </div>
  <p
    v-for="creditNote in invoice.credits"
    :key="creditNote.id"
    class="iv-sub"
  >
    <RouterLink :to="{ name: 'invoice', params: { id: creditNote.id } }">
      Creditfactuur {{ creditNote.number ?? '(concept)' }}
    </RouterLink>
  </p>
  <div class="iv-cards">
    <UiCard title="Klant">
      <p class="iv-strong">
        {{ invoice.customer_name }}
      </p>
      <p class="iv-pre">
        {{ invoice.customer.address }}
      </p>
      <p class="iv-sub">
        {{ invoice.customer.email }}
      </p>
    </UiCard>
    <UiCard
      v-if="invoice.kind === 'factuur'"
      title="Betaling"
    >
      <template v-if="invoice.status === 'definitief'">
        <p class="iv-sub">
          Openstaand, vervalt {{ invoiceDate(invoice.due_date) }}.
        </p>
        <UiField
          v-slot="{ id, describedBy }"
          label="Betaald op"
          hint="Datum die de knop Betaald bovenaan vastlegt."
        >
          <UiInput
            :id="id"
            v-model="paidDate"
            type="date"
            :described-by="describedBy"
          />
        </UiField>
        <template v-if="can('facturen.bewerken')">
          <label class="iv-check">
            <input
              type="checkbox"
              name="handed_over"
              :checked="invoice.handed_over_at !== null"
              :disabled="busy"
              @change="emit('followUp', { handed_over: ($event.target as HTMLInputElement).checked })"
            >
            Op papier aan de klant gegeven
          </label>
          <UiField
            v-slot="{ id, describedBy }"
            label="Geen herinnering tot"
            hint="Afspraak met de klant? Tot deze datum gaat er geen herinnering uit. Leeg = gewoon herinneren."
          >
            <div class="iv-actions">
              <UiInput
                :id="id"
                v-model="pausedUntil"
                class="auto"
                type="date"
                :described-by="describedBy"
              />
              <UiButton
                :busy="busy"
                :disabled="pausedUntil === (invoice.no_reminder_until ?? '')"
                @click="emit('followUp', { no_reminder_until: pausedUntil === '' ? null : pausedUntil })"
              >
                Vastleggen
              </UiButton>
            </div>
          </UiField>
        </template>
        <p
          v-if="invoice.sent_at === null && invoice.handed_over_at === null"
          class="iv-sub"
        >
          Nog niet verstuurd: de klant krijgt geen herinneringen.
        </p>
      </template>
      <template v-else>
        <p class="iv-sub">
          Betaald{{ invoice.paid_via && invoice.paid_via !== 'handmatig' ? ` (${invoice.paid_via})` : '' }}.
        </p>
      </template>
      <p
        v-for="payment in invoice.online_payments ?? []"
        :key="payment.id"
        class="iv-sub"
      >
        Online betaling {{ formatCents(payment.amount_cents) }}: {{ payment.status }}{{ payment.method ? ` (${payment.method})` : '' }},
        {{ momentDate(payment.paid_at ?? payment.created_at) }}
      </p>
      <template v-if="(invoice.reminders ?? []).length > 0">
        <p class="iv-sub">
          Herinneringen:
        </p>
        <p
          v-for="reminder in invoice.reminders ?? []"
          :key="reminder.step_key"
          class="iv-sub"
        >
          {{ reminder.title }} {{ reminder.status }} op {{ momentDate(reminder.sent_at) }}{{ reminder.sent_to ? ` aan ${reminder.sent_to}` : '' }}{{ reminder.reason ? `: ${reminder.reason}` : '' }}
        </p>
      </template>
    </UiCard>
  </div>

  <UiCard title="Regels">
    <UiTable
      :columns="lineColumns"
      :rows="invoice.lines"
      :row-key="(line) => line.id"
      caption="Factuurregels"
      empty="Geen regels."
    >
      <template #cell-code="{ row }">
        <span class="iv-sub">{{ row.code ?? '' }}</span>
      </template>
      <template #cell-description="{ row }">
        <span class="iv-name">{{ row.description }}</span>
      </template>
      <template #cell-quantity="{ row }">
        {{ row.quantity.replace('.', ',') }}
      </template>
      <template #cell-unit="{ row }">
        {{ row.unit ?? '' }}
      </template>
      <template #cell-group="{ row }">
        {{ row.revenue_group_label }}
      </template>
      <template #cell-price="{ row }">
        {{ formatCents(row.unit_price_cents) }}
      </template>
      <template #cell-vat="{ row }">
        {{ row.vat_rate }}%
      </template>
      <template #cell-amount="{ row }">
        {{ formatCents(row.amount_cents) }}
      </template>
    </UiTable>
  </UiCard>
</template>
