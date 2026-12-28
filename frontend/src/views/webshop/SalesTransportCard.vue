<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, reactive, ref } from 'vue'

import {
  convertSalesTransportOrder,
  createSalesTransportOrder,
  deleteSalesTransportOrder,
  fetchSalesShipment,
  SALES_TRANSPORT_STATUS_LABELS,
  salesTransportPdfUrl,
  sendSalesTransportOrder,
  updateSalesTransportOrder,
  type SalesShipmentDetail,
  type SalesTransportOrder,
  type SalesTransportStatus,
} from '@/api/sales-shipments'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'

import { useSupplierOptions } from '../inkoop/supplier-options'
import { can } from '@/session'
import { askConfirm } from '@/components/ui/ask-confirm'

/**
 * Transport orders and price requests of one sales shipment (Melding: TAK-0034). A price request ("Prijsaanvraag,
 * geen opdracht") goes to one or more carriers; the price they answer is typed in here and one button turns the chosen
 * request into the real order (the other requests close as not chosen). Every server answer is the whole shipment.
 */
const props = defineProps<{ shipment: SalesShipmentDetail }>()
const emit = defineEmits<{ changed: [shipment: SalesShipmentDetail] }>()

const TransportUnitsPanel = defineAsyncComponent(() => import('@/components/shipping/TransportUnitsPanel.vue'))
const unitsOpen = reactive<Record<string, boolean>>({})
const submit = useSubmit()
const suppliers = useSupplierOptions()
const notice = ref<string | null>(null)
const problem = ref<string | null>(null)
const priceInputs = reactive<Record<string, string>>({})
const form = reactive({ supplierId: '', service: '', amount: '' })

const TONES: Record<SalesTransportStatus, 'neutral' | 'info' | 'success' | 'danger' | 'warning'> = {
  concept: 'neutral',
  verstuurd: 'info',
  gefactureerd: 'success',
  geannuleerd: 'danger',
  prijsaanvraag: 'warning',
  offerte_ontvangen: 'info',
  niet_gekozen: 'neutral',
}

/** Own transport needs no carrier: no order and no price request. */
const available = computed(() => props.shipment.transport_mode === 'transporteur' && props.shipment.status !== 'afgeleverd' && props.shipment.status !== 'geannuleerd')

onMounted(async () => {
  if (!can('inkoop.inzien')) return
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
    emit('changed', await fetchSalesShipment(props.shipment.id))
  })
}

/** Runs a call that answers with the whole shipment and hands that on. */
async function run(call: () => Promise<SalesShipmentDetail>, message: string): Promise<boolean> {
  notice.value = null
  const result: { shipment: SalesShipmentDetail | null } = { shipment: null }
  const ok = await submit.run(async () => {
    result.shipment = await call()
  })
  if (!ok || result.shipment === null) return false
  emit('changed', result.shipment)
  notice.value = message
  return true
}

/** The typed amount in cents; `undefined` when it is not a valid amount. */
function amountOf(text: string): number | null | undefined {
  return inputToCents(text)
}

async function add(kind: 'opdracht' | 'prijsaanvraag'): Promise<void> {
  problem.value = null
  const cents = amountOf(form.amount)
  if (cents === undefined) {
    problem.value = 'Vul bij de prijs een bedrag in, bijvoorbeeld 185,00.'
    return
  }
  if (form.supplierId === '') {
    problem.value = 'Kies een transporteur.'
    return
  }
  const ok = await run(
    () => createSalesTransportOrder(props.shipment.id, { supplier_id: form.supplierId, kind, service: form.service, amount_cents: cents ?? 0 }),
    kind === 'prijsaanvraag' ? 'De prijsaanvraag is klaargezet; verstuur hem naar de transporteur.' : 'De transportopdracht is gemaakt.',
  )
  if (ok) Object.assign(form, { supplierId: '', service: '', amount: '' })
}

function send(order: SalesTransportOrder): Promise<boolean> {
  return run(() => sendSalesTransportOrder(order.id, order.mail_sent_at !== null), order.kind === 'prijsaanvraag' ? 'De prijsaanvraag is verstuurd.' : 'De transportopdracht is verstuurd.')
}

/** Saves the price the carrier answered; a price request then counts as received. */
async function savePrice(order: SalesTransportOrder): Promise<void> {
  problem.value = null
  const cents = amountOf(priceInputs[order.id] ?? centsToInput(order.amount_cents))
  if (cents === undefined || cents === null) {
    problem.value = 'Vul een bedrag in, bijvoorbeeld 185,00.'
    return
  }
  await run(() => updateSalesTransportOrder(order.id, { amount_cents: cents }), 'De prijs is opgeslagen.')
}

/** Orders at the price in the field: a typed price that is not saved yet is saved first. */
async function convert(order: SalesTransportOrder): Promise<void> {
  problem.value = null
  const cents = amountOf(priceValue(order))
  if (cents === undefined || cents === null || cents === 0) {
    problem.value = 'Vul een bedrag in, bijvoorbeeld 185,00.'
    return
  }
  await run(async () => {
    if (cents !== order.amount_cents) await updateSalesTransportOrder(order.id, { amount_cents: cents })
    return convertSalesTransportOrder(order.id, true)
  }, 'De prijsaanvraag is omgezet in een opdracht en verstuurd.')
}

/** An order booked at GO! only gets here when GO! takes no cancellation any more: the button then says that GO! was called. */
async function cancel(order: SalesTransportOrder): Promise<boolean> {
  if (order.carrier_booked && !await askConfirm({ title: 'Transportopdracht annuleren', text: 'Heb je GO! gebeld en is deze opdracht daar geannuleerd? De vracht telt dan niet meer mee. Dit kan niet terug.', confirm: 'Ja, geannuleerd', danger: true })) return false
  return run(() => updateSalesTransportOrder(order.id, { status: 'geannuleerd', ...(order.carrier_booked ? { carrier_called: true } : {}) }), 'Geannuleerd.')
}

function remove(order: SalesTransportOrder): Promise<boolean> {
  return run(() => deleteSalesTransportOrder(order.id), 'Verwijderd.')
}

/** The price field shows what was typed before, or the saved price. */
function priceValue(order: SalesTransportOrder): string {
  return priceInputs[order.id] ?? centsToInput(order.amount_cents)
}

const closed = (order: SalesTransportOrder): boolean => order.status === 'geannuleerd' || order.status === 'niet_gekozen'
const deletable = (order: SalesTransportOrder): boolean => (order.status === 'concept' || order.status === 'prijsaanvraag') && order.mail_sent_at === null
</script>

<template>
  <UiCard title="Transportopdrachten en prijsaanvragen">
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
      <p v-if="shipment.transport_mode === 'eigen'">
        Eigen transport: geen transportopdracht nodig. Zet de status zelf.
      </p>
      <p v-else-if="shipment.transport_orders.length === 0">
        Nog geen transportopdracht of prijsaanvraag.
      </p>
      <ul class="transport-list">
        <li
          v-for="order in shipment.transport_orders"
          :key="order.id"
        >
          <div class="facts">
            <strong>{{ order.number }}</strong>
            <UiPill :tone="TONES[order.status]">
              {{ SALES_TRANSPORT_STATUS_LABELS[order.status] }}
            </UiPill>
            <span>{{ order.supplier_name }}</span>
            <span v-if="order.service">{{ order.service }}</span>
            <span>{{ order.amount_cents === 0 ? 'Nog geen prijs' : formatCents(order.amount_cents) }}</span>
            <span v-if="order.mail_sent_at">Verstuurd naar {{ order.mail_sent_to }}</span>
          </div>
          <UiAlert
            v-if="order.mail_error"
            tone="error"
          >
            {{ order.mail_error }}
          </UiAlert>
          <div
            v-if="can('inkoop.inzien')"
            class="units-toggle"
          >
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
            v-if="!closed(order)"
            class="form-actions"
          >
            <UiButton
              v-if="can('inkoop.versturen')"
              variant="primary"
              :busy="submit.busy.value"
              @click="send(order)"
            >
              {{ order.mail_sent_at ? 'Opnieuw versturen' : 'Versturen' }}
            </UiButton>
            <a
              v-if="can('inkoop.inzien')"
              :href="salesTransportPdfUrl(order.id)"
              target="_blank"
              rel="noopener"
            >PDF bekijken</a>
            <template v-if="order.kind === 'prijsaanvraag' && can('inkoop.bewerken')">
              <UiField
                v-slot="{ id, describedBy }"
                label="Prijs van de transporteur"
              >
                <UiInput
                  :id="id"
                  :model-value="priceValue(order)"
                  inputmode="decimal"
                  :described-by="describedBy"
                  @update:model-value="priceInputs[order.id] = $event"
                />
              </UiField>
              <UiButton
                :busy="submit.busy.value"
                @click="savePrice(order)"
              >
                Prijs opslaan
              </UiButton>
              <UiButton
                v-if="order.status === 'offerte_ontvangen' && can('inkoop.versturen')"
                variant="primary"
                :busy="submit.busy.value"
                @click="convert(order)"
              >
                Omzetten naar opdracht
              </UiButton>
            </template>
            <span v-if="order.carrier_cancellable">Aangemeld bij GO!: annuleren kan onder Zendingseenheden.</span>
            <UiButton
              v-else-if="can('inkoop.bewerken')"
              variant="ghost"
              :busy="submit.busy.value"
              @click="cancel(order)"
            >
              {{ order.carrier_booked ? 'GO! gebeld, geannuleerd' : 'Annuleren' }}
            </UiButton>
            <UiButton
              v-if="deletable(order) && can('inkoop.volledig')"
              variant="danger"
              :busy="submit.busy.value"
              @click="remove(order)"
            >
              Verwijderen
            </UiButton>
          </div>
        </li>
      </ul>

      <template v-if="available && can('inkoop.inzien')">
        <UiFormGrid :columns="3">
          <UiField
            v-slot="{ id, describedBy }"
            label="Transporteur"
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
            label="Prijs (leeg bij een prijsaanvraag)"
          >
            <UiInput
              :id="id"
              v-model="form.amount"
              inputmode="decimal"
              :described-by="describedBy"
            />
          </UiField>
        </UiFormGrid>
        <div class="form-actions">
          <UiButton
            :busy="submit.busy.value"
            @click="add('prijsaanvraag')"
          >
            Prijs aanvragen
          </UiButton>
          <UiButton
            variant="primary"
            :busy="submit.busy.value"
            @click="add('opdracht')"
          >
            Transportopdracht maken
          </UiButton>
        </div>
      </template>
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
