<script setup lang="ts">
import { defineAsyncComponent, onMounted, reactive, ref } from 'vue'

import {
  applyShipmentFreight,
  createTransportOrder,
  deleteTransportOrder,
  fetchShipment,
  fetchTransportMailDraft,
  sendTransportOrder,
  TRANSPORT_ORDER_STATUS_LABELS,
  transportOrderPdfUrl,
  updateTransportOrder,
  type ShipmentDetail,
  type TransportOrder,
  type TransportMail,
  type TransportOrderInput,
} from '@/api/shipments'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'

import { useSupplierOptions } from './supplier-options'
import { askConfirm } from '@/components/ui/ask-confirm'

/**
 * Transport orders of one shipment (Melding: TAK-0088): an order to a carrier per leg, mailed as PDF (and sent again
 * after a changed ETA), the carrier's invoice amount, and the button that puts the total freight on the received
 * goods (cost price, TAK-0018). Every server answer is the whole shipment, handed to the parent through `changed`.
 */
const props = defineProps<{ shipment: ShipmentDetail }>()
const emit = defineEmits<{ changed: [shipment: ShipmentDetail] }>()

const TransportUnitsPanel = defineAsyncComponent(() => import('@/components/shipping/TransportUnitsPanel.vue'))
const unitsOpen = reactive<Record<string, boolean>>({})
const submit = useSubmit()
const suppliers = useSupplierOptions()
const notice = ref<string | null>(null)
const problem = ref<string | null>(null)
const invoiceInputs = reactive<Record<string, string>>({})

const form = reactive({ supplierId: '', service: '', amount: '', pickupLocation: '', deliveryTimes: '' })

const TONES = { concept: 'neutral', verstuurd: 'info', gefactureerd: 'success', geannuleerd: 'danger' } as const

onMounted(async () => {
  try {
    await suppliers.load()
  } catch {
    problem.value = 'De transporteurs konden niet worden geladen.'
  }
})

/** Reads the shipment again after GO! changed the status of a transport order (Melding: TAK-0438). */
async function reload(): Promise<void> {
  notice.value = null
  await submit.run(async () => {
    emit('changed', await fetchShipment(props.shipment.id))
  })
}

/** Runs a call that answers with the whole shipment and hands that on. */
async function run(call: () => Promise<ShipmentDetail>, message: string): Promise<boolean> {
  notice.value = null
  const result: { shipment: ShipmentDetail | null } = { shipment: null }
  const ok = await submit.run(async () => {
    result.shipment = await call()
  })
  if (!ok || result.shipment === null) return false
  emit('changed', result.shipment)
  notice.value = message
  return true
}

async function add(): Promise<void> {
  problem.value = null
  const cents = inputToCents(form.amount)
  if (cents === undefined) {
    problem.value = 'Vul bij de prijs een bedrag in, bijvoorbeeld 450,00.'
    return
  }
  const body: TransportOrderInput = {
    supplier_id: form.supplierId,
    service: form.service,
    amount_cents: cents ?? 0,
    pickup_location: form.pickupLocation,
    delivery_times: form.deliveryTimes,
  }
  const ok = await run(() => createTransportOrder(props.shipment.id, body), 'De transportopdracht is gemaakt.')
  if (ok) Object.assign(form, { supplierId: '', service: '', amount: '', pickupLocation: '', deliveryTimes: '' })
}

/** Mail texts the user opened for editing, by transport order id; an order without an entry goes out with the standard text. */
const mails = reactive<Record<string, TransportMail>>({})

async function editMail(order: TransportOrder): Promise<void> {
  problem.value = null
  const draft: { value: TransportMail | null } = { value: null }
  const ok = await submit.run(async () => {
    const loaded = await fetchTransportMailDraft(order.id)
    draft.value = { to: loaded.to, subject: loaded.subject, text: loaded.text }
  })
  if (ok && draft.value !== null) mails[order.id] = draft.value
}

function cancelMail(order: TransportOrder): void {
  // eslint-disable-next-line @typescript-eslint/no-dynamic-delete
  delete mails[order.id]
}

async function send(order: TransportOrder): Promise<boolean> {
  const sent = await run(() => sendTransportOrder(order.id, order.mail_sent_at !== null, mails[order.id]), order.mail_sent_at !== null ? 'De bijgewerkte opdracht is opnieuw verstuurd.' : 'De transportopdracht is verstuurd.')
  if (sent) cancelMail(order)
  return sent
}

async function saveInvoice(order: TransportOrder): Promise<void> {
  problem.value = null
  const cents = inputToCents(invoiceValue(order))
  if (cents === undefined) {
    problem.value = 'Vul bij de factuur een bedrag in, bijvoorbeeld 2.600,00.'
    return
  }
  const ok = await run(() => updateTransportOrder(order.id, { invoiced_cents: cents }), 'Het factuurbedrag is opgeslagen.')
  // eslint-disable-next-line @typescript-eslint/no-dynamic-delete
  if (ok) delete invoiceInputs[order.id]
}

/** An order booked at GO! only gets here when GO! takes no cancellation any more: the button then says that GO! was called. */
async function cancel(order: TransportOrder): Promise<boolean> {
  if (order.carrier_booked && !await askConfirm({ title: 'Transportopdracht annuleren', text: 'Heb je GO! gebeld en is deze opdracht daar geannuleerd? De vracht telt dan niet meer mee. Dit kan niet terug.', confirm: 'Ja, geannuleerd', danger: true })) return false
  return run(() => updateTransportOrder(order.id, { status: 'geannuleerd', ...(order.carrier_booked ? { carrier_called: true } : {}) }), 'De transportopdracht is geannuleerd.')
}

function remove(order: TransportOrder): Promise<boolean> {
  return run(() => deleteTransportOrder(order.id), 'De transportopdracht is verwijderd.')
}

async function applyFreight(): Promise<void> {
  notice.value = null
  const result: { saved: Awaited<ReturnType<typeof applyShipmentFreight>> | null } = { saved: null }
  const ok = await submit.run(async () => {
    result.saved = await applyShipmentFreight(props.shipment.id)
  })
  if (!ok || result.saved === null) return
  emit('changed', result.saved)
  notice.value = `${formatCents(result.saved.applied.amount_cents)} vracht is verdeeld over ${String(result.saved.applied.layers)} ontvangen regel(s).`
  const others = result.saved.applied.with_shipments
  if (others.length > 0) notice.value += ` Dat is samen met de vracht van ${others.join(', ')}: die zending hoort bij dezelfde inkooporder.`
}

/** The invoice field of an order shows the amount that was typed before, or the saved one. */
function invoiceValue(order: TransportOrder): string {
  return invoiceInputs[order.id] ?? centsToInput(order.invoiced_cents)
}
</script>

<template>
  <UiCard title="Transportopdrachten">
    <div class="stack">
      <UiAlert
        v-if="problem || submit.error.value"
        tone="error"
      >
        {{ problem ?? submit.error.value }}
      </UiAlert>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>

      <p v-if="shipment.transport_orders.length === 0">
        Nog geen transportopdrachten.
      </p>
      <ul class="transport-list">
        <li
          v-for="order in shipment.transport_orders"
          :key="order.id"
        >
          <div class="facts">
            <strong>{{ order.number }}</strong>
            <UiPill :tone="TONES[order.status]">
              {{ TRANSPORT_ORDER_STATUS_LABELS[order.status] }}
            </UiPill>
            <span>{{ order.supplier_name }}</span>
            <span v-if="order.service">{{ order.service }}</span>
            <span>{{ order.invoiced_cents === null ? `${formatCents(order.amount_cents)} (verwacht)` : formatCents(order.invoiced_cents) }}</span>
            <span v-if="order.mail_sent_at">Verstuurd naar {{ order.mail_sent_to }}</span>
          </div>
          <UiAlert
            v-if="order.mail_error"
            tone="error"
          >
            {{ order.mail_error }}
          </UiAlert>
          <div class="units-toggle">
            <UiButton
              variant="ghost"
              :aria-expanded="unitsOpen[order.id] === true"
              @click="unitsOpen[order.id] = !unitsOpen[order.id]"
            >
              {{ unitsOpen[order.id] ? 'Zendingseenheden verbergen' : 'Zendingseenheden' }}
            </UiButton>
          </div>
          <TransportUnitsPanel
            v-if="unitsOpen[order.id]"
            :transport-order-id="order.id"
            @changed="reload"
          />
          <div
            v-if="mails[order.id]"
            class="mail-edit"
          >
            <UiField
              v-slot="{ id, describedBy }"
              label="Aan"
            >
              <UiInput
                :id="id"
                v-model="mails[order.id]!.to"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Onderwerp"
            >
              <UiInput
                :id="id"
                v-model="mails[order.id]!.subject"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Tekst"
            >
              <UiTextarea
                :id="id"
                v-model="mails[order.id]!.text"
                :described-by="describedBy"
                :rows="8"
              />
            </UiField>
            <UiButton
              variant="ghost"
              @click="cancelMail(order)"
            >
              Standaardtekst gebruiken
            </UiButton>
          </div>
          <div
            v-if="order.status !== 'geannuleerd'"
            class="form-actions"
          >
            <UiButton
              variant="primary"
              :busy="submit.busy.value"
              @click="send(order)"
            >
              {{ order.mail_sent_at ? 'Opnieuw versturen' : 'Versturen' }}
            </UiButton>
            <UiButton
              v-if="!mails[order.id]"
              variant="ghost"
              :busy="submit.busy.value"
              @click="editMail(order)"
            >
              Mailtekst aanpassen
            </UiButton>
            <a
              :href="transportOrderPdfUrl(order.id)"
              target="_blank"
              rel="noopener"
            >PDF bekijken</a>
            <UiField
              v-slot="{ id, describedBy }"
              label="Factuurbedrag transporteur"
            >
              <UiInput
                :id="id"
                :model-value="invoiceValue(order)"
                inputmode="decimal"
                :described-by="describedBy"
                @update:model-value="invoiceInputs[order.id] = $event"
              />
            </UiField>
            <UiButton
              :busy="submit.busy.value"
              @click="saveInvoice(order)"
            >
              Factuurbedrag opslaan
            </UiButton>
            <span v-if="order.carrier_cancellable">Aangemeld bij GO!: annuleren kan onder Zendingseenheden.</span>
            <UiButton
              v-else
              variant="ghost"
              :busy="submit.busy.value"
              @click="cancel(order)"
            >
              {{ order.carrier_booked ? 'GO! gebeld, geannuleerd' : 'Annuleren' }}
            </UiButton>
            <UiButton
              v-if="order.status === 'concept' && !order.mail_sent_at"
              variant="danger"
              :busy="submit.busy.value"
              @click="remove(order)"
            >
              Verwijderen
            </UiButton>
          </div>
        </li>
      </ul>

      <div class="facts">
        <strong>Totaal vracht: {{ formatCents(shipment.freight.total_cents) }}</strong>
        <span v-if="shipment.freight.expected_cents > 0">waarvan nog verwacht (geen factuur): {{ formatCents(shipment.freight.expected_cents) }}</span>
        <span>Op ontvangen goederen: {{ formatCents(shipment.freight.booked_cents) }} ({{ shipment.freight.received_layers }} regel(s))</span>
      </div>
      <div class="form-actions">
        <UiButton
          :busy="submit.busy.value"
          :disabled="shipment.freight.total_cents <= 0 || shipment.freight.received_layers === 0"
          @click="applyFreight"
        >
          Vracht verdelen over ontvangen goederen
        </UiButton>
      </div>

      <h3>Transportopdracht maken</h3>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Transporteur"
          :error="submit.fieldError('supplier_id')"
        >
          <UiSelect
            :id="id"
            v-model="form.supplierId"
            :described-by="describedBy"
            :options="[{ value: '', label: 'Kies een transporteur' }, ...suppliers.options.value]"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Dienst"
        >
          <UiInput
            :id="id"
            v-model="form.service"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Prijs excl. btw (€)"
          :error="submit.fieldError('amount_cents')"
        >
          <UiInput
            :id="id"
            v-model="form.amount"
            inputmode="decimal"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Ophaallocatie"
        >
          <UiInput
            :id="id"
            v-model="form.pickupLocation"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Aflevertijden"
        >
          <UiInput
            :id="id"
            v-model="form.deliveryTimes"
            :described-by="describedBy"
          />
        </UiField>
      </UiFormGrid>
      <div class="form-actions">
        <UiButton
          variant="primary"
          :busy="submit.busy.value"
          :disabled="form.supplierId === ''"
          @click="add"
        >
          Transportopdracht maken
        </UiButton>
      </div>
    </div>
  </UiCard>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.facts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}

.form-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 8px;
}

.mail-edit {
  display: grid;
  gap: 8px;
  justify-items: start;
}

.mail-edit > * {
  width: 100%;
}

.transport-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 12px;
}

.transport-list > li {
  border: 1px solid var(--color-line, #d6dde6);
  border-radius: 6px;
  padding: 10px 12px;
  display: grid;
  gap: 8px;
}

.units-toggle {
  margin-top: 4px;
}
</style>
