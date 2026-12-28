<script setup lang="ts">
import { defineAsyncComponent, computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { momentDate } from '@/api/invoices'
import { formatDate } from '@/api/purchasing'
import {
  CUSTOMER_MAIL_LABELS,
  createSalesShipment,
  deleteSalesShipment,
  fetchSalesShipment,
  fetchSalesShipmentDefaults,
  SALES_SHIPMENT_STATUS_LABELS,
  salesShipmentTone,
  TRANSPORT_MODE_LABELS,
  TRANSPORT_MODES,
  updateSalesShipment,
  type SalesShipmentDetail,
  type SalesShipmentInput,
  type SalesShipmentStatus,
  type TransportMode,
} from '@/api/sales-shipments'
/** The document chain loads on its own, so its chunk stays out of the main bundle's preload map. */
const DocumentChain = defineAsyncComponent(() => import('@/components/sales/DocumentChain.vue'))
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { backToList } from '@/composables/listReturn'
import { useSubmit } from '@/composables/useSubmit'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { formatCents } from '@/utils/money'

import SalesTransportCard from './SalesTransportCard.vue'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'

/**
 * Verkoop > Bestellingen > order > Zending (Melding: TAK-0034). A sales order that does not go by courier: an external
 * carrier or own transport, the delivery details, the status the customer is mailed about, and (staff only) the freight
 * and what is left of the revenue. `/zendingen/nieuw?soort=verkoop&order=<id>` (or `&quote=<id>` for a potential order) starts one.
 */

const route = useRoute()
const router = useRouter()
const submit = useSubmit()

const isNew = computed(() => route.params.id === 'nieuw')
const shipmentId = computed(() => String(route.params.id))
const shipment = ref<SalesShipmentDetail | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

/** Default transport mode, typed as the full union so the form can switch. */
function defaultMode(): TransportMode {
  return TRANSPORT_MODES[0]
}

const form = reactive({
  transportMode: defaultMode(),
  pickupAddress: '',
  deliveryAddress: '',
  contactName: '',
  contactPhone: '',
  deliveryTimes: '',
  tailLift: false,
  crane: false,
  forklift: false,
  sizeWeight: '',
  plannedOn: '',
  windowFrom: '',
  windowTo: '',
  trackingUrl: '',
  mailPlanned: true,
  mailUnderway: true,
  mailRescheduled: true,
  mailDelivered: true,
  notes: '',
})

const guard = provideUnsavedGuard()
const typed = useDirtyBlock('Zending', () => form)

/** Which form field switches the customer mail of a moment on or off. */
const MAIL_KEYS = { ingepland: 'mailPlanned', onderweg: 'mailUnderway', datum_gewijzigd: 'mailRescheduled', afgeleverd: 'mailDelivered' } as const

const modeOptions = TRANSPORT_MODES.map((value) => ({ value, label: TRANSPORT_MODE_LABELS[value] }))
const title = computed(() => (isNew.value ? 'Nieuwe zending' : `Zending ${shipment.value?.number ?? ''}`.trim()))
const final = computed(() => shipment.value?.status === 'afgeleverd' || shipment.value?.status === 'geannuleerd')
const own = computed(() => form.transportMode === 'eigen')
const nextStatus = computed<SalesShipmentStatus | null>(() => (shipment.value?.status === 'ingepland' ? 'onderweg' : shipment.value?.status === 'onderweg' ? 'afgeleverd' : null))

/** Fills the form from a loaded shipment. */
function fill(loaded: SalesShipmentDetail): void {
  shipment.value = loaded
  Object.assign(form, {
    transportMode: loaded.transport_mode,
    pickupAddress: loaded.pickup_address,
    deliveryAddress: loaded.delivery_address,
    contactName: loaded.contact_name,
    contactPhone: loaded.contact_phone,
    deliveryTimes: loaded.delivery_times,
    tailLift: loaded.unload_tail_lift,
    crane: loaded.unload_crane,
    forklift: loaded.unload_forklift,
    sizeWeight: loaded.size_weight,
    plannedOn: loaded.planned_on ?? '',
    windowFrom: loaded.window_from,
    windowTo: loaded.window_to,
    trackingUrl: loaded.tracking_url,
    mailPlanned: loaded.mail_planned,
    mailUnderway: loaded.mail_underway,
    mailRescheduled: loaded.mail_rescheduled,
    mailDelivered: loaded.mail_delivered,
    notes: loaded.notes,
  })
  typed.markClean()
}

/** What the form sends; empty dates and times become null, own transport never sends a tracking link. */
function input(): SalesShipmentInput {
  return {
    transport_mode: form.transportMode,
    pickup_address: form.pickupAddress,
    delivery_address: form.deliveryAddress,
    contact_name: form.contactName,
    contact_phone: form.contactPhone,
    delivery_times: form.deliveryTimes,
    unload_tail_lift: form.tailLift,
    unload_crane: form.crane,
    unload_forklift: form.forklift,
    size_weight: form.sizeWeight,
    planned_on: form.plannedOn === '' ? null : form.plannedOn,
    window_from: form.windowFrom === '' ? null : form.windowFrom,
    window_to: form.windowTo === '' ? null : form.windowTo,
    tracking_url: own.value || form.trackingUrl === '' ? null : form.trackingUrl,
    mail_planned: form.mailPlanned,
    mail_underway: form.mailUnderway,
    mail_rescheduled: form.mailRescheduled,
    mail_delivered: form.mailDelivered,
    notes: form.notes,
  }
}

/** Saves the form; a new shipment starts from the order or quote in the address. */
async function save(extra: SalesShipmentInput = {}): Promise<void> {
  notice.value = null
  const result: { saved: SalesShipmentDetail | null } = { saved: null }
  const ok = await submit.run(async () => {
    if (isNew.value) {
      const order = route.query.order
      const quote = route.query.quote
      result.saved = await createSalesShipment({
        ...input(),
        ...(typeof order === 'string' && order !== '' ? { web_order_id: order } : {}),
        ...(typeof quote === 'string' && quote !== '' ? { quote_id: quote } : {}),
      })
    } else {
      result.saved = await updateSalesShipment(shipmentId.value, { ...input(), ...extra })
    }
  })
  if (!ok || result.saved === null) return
  typed.markClean()
  if (isNew.value) await router.replace({ name: 'shipment', params: { id: result.saved.id }, query: { soort: 'verkoop' } })
  fill(result.saved)
  notice.value = 'De zending is opgeslagen.'
}

/** Moves the shipment to the next status; the customer gets the mail of that moment. */
function advance(): Promise<void> {
  return nextStatus.value === null ? Promise.resolve() : save({ status: nextStatus.value })
}

async function remove(): Promise<void> {
  const ok = await submit.run(() => deleteSalesShipment(shipmentId.value))
  if (!ok) return
  typed.markClean()
  const orderId = shipment.value?.web_order_id
  await (typeof orderId === 'string' ? router.push({ name: 'order', params: { id: orderId } }) : router.push(backToList('orders')))
}

/** A transport order changed: only what is shown, so typed delivery details that are not saved yet stay. */
function transportChanged(updated: SalesShipmentDetail): void {
  shipment.value = updated
}

/** Puts the addresses and contact of the order in a new form; without an answer the server fills what stays empty. */
async function prefill(orderId: string): Promise<void> {
  const defaults = await fetchSalesShipmentDefaults(orderId).catch(() => null)
  if (defaults === null) return
  Object.assign(form, {
    pickupAddress: defaults.pickup_address,
    deliveryAddress: defaults.delivery_address,
    contactName: defaults.contact_name,
    contactPhone: defaults.contact_phone,
  })
}

onMounted(async () => {
  try {
    if (isNew.value) {
      const hasOwner = typeof route.query.order === 'string' || typeof route.query.quote === 'string'
      if (!hasOwner) loadError.value = 'Maak een zending vanuit een bestelling.'
      if (typeof route.query.order === 'string') await prefill(route.query.order)
    } else {
      fill(await fetchSalesShipment(shipmentId.value))
    }
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
    typed.markClean()
  }
})
</script>

<template>
  <UiPageHeader :title="title" />

  <DocumentChain
    v-if="shipment && !isNew"
    :id="shipment.id"
    kind="shipment"
  />

  <div
    class="stack"
    :aria-busy="loading ? 'true' : 'false'"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="submit.error.value"
      tone="error"
    >
      {{ submit.fieldError('web_order_id') ?? submit.error.value }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>

    <template v-if="!loadError && !loading">
      <UiCard
        v-if="shipment"
        title="Zending"
      >
        <div class="facts">
          <UiPill :tone="salesShipmentTone(shipment.status)">
            {{ SALES_SHIPMENT_STATUS_LABELS[shipment.status] }}
          </UiPill>
          <span v-if="shipment.order_number">
            Order
            <RouterLink
              v-if="shipment.web_order_id"
              :to="{ name: 'order', params: { id: shipment.web_order_id } }"
            >{{ shipment.order_number }}</RouterLink>
          </span>
          <span v-if="shipment.quote_number">Offerte {{ shipment.quote_number }} (mogelijke order)</span>
          <span v-if="shipment.customer_name">Klant {{ shipment.customer_name }}</span>
          <span v-if="shipment.planned_on">Geplande levering {{ formatDate(shipment.planned_on) }}</span>
          <UiButton
            v-if="nextStatus && can('verkooporders.bewerken|inkoop.bewerken')"
            variant="primary"
            :busy="submit.busy.value"
            @click="advance"
          >
            Status: {{ SALES_SHIPMENT_STATUS_LABELS[nextStatus] }}
          </UiButton>
        </div>
      </UiCard>

      <UiEditArea right="verkooporders.bewerken|inkoop.bewerken" note>
        <UiCard title="Vervoer en aflevergegevens">
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id, describedBy }"
              label="Soort vervoer"
            >
              <UiSelect
                :id="id"
                v-model="form.transportMode"
                :described-by="describedBy"
                :options="modeOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Formaat en gewicht"
            >
              <UiInput
                :id="id"
                v-model="form.sizeWeight"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Laadadres"
              :error="submit.fieldError('pickup_address')"
            >
              <UiTextarea
                :id="id"
                v-model="form.pickupAddress"
                :described-by="describedBy"
                :rows="3"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Afleveradres"
              :error="submit.fieldError('delivery_address')"
            >
              <UiTextarea
                :id="id"
                v-model="form.deliveryAddress"
                :described-by="describedBy"
                :rows="3"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Contact ter plaatse"
            >
              <UiInput
                :id="id"
                v-model="form.contactName"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-if="can('gegevens.klantcontact')"
              v-slot="{ id, describedBy }"
              label="Telefoon contact"
            >
              <UiInput
                :id="id"
                v-model="form.contactPhone"
                inputmode="tel"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Aflevertijden en -dagen"
            >
              <UiInput
                :id="id"
                v-model="form.deliveryTimes"
                :described-by="describedBy"
              />
            </UiField>
            <fieldset class="unload">
              <legend>Losmogelijkheid</legend>
              <label><input
                v-model="form.tailLift"
                type="checkbox"
              > Laadklep</label>
              <label><input
                v-model="form.crane"
                type="checkbox"
              > Kraan</label>
              <label><input
                v-model="form.forklift"
                type="checkbox"
              > Heftruck</label>
            </fieldset>
            <UiField
              v-slot="{ id, describedBy }"
              label="Geplande datum"
              :error="submit.fieldError('planned_on')"
            >
              <UiInput
                :id="id"
                v-model="form.plannedOn"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <div class="window">
              <UiField
                v-slot="{ id, describedBy }"
                label="Tijdvak van"
                :error="submit.fieldError('window_from')"
              >
                <UiInput
                  :id="id"
                  v-model="form.windowFrom"
                  type="time"
                  :described-by="describedBy"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy }"
                label="tot"
                :error="submit.fieldError('window_to')"
              >
                <UiInput
                  :id="id"
                  v-model="form.windowTo"
                  type="time"
                  :described-by="describedBy"
                />
              </UiField>
            </div>
            <UiField
              v-if="!own"
              v-slot="{ id, describedBy }"
              label="Trackinglink (optioneel)"
              :error="submit.fieldError('tracking_url')"
            >
              <UiInput
                :id="id"
                v-model="form.trackingUrl"
                inputmode="url"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Interne notitie"
              class="full"
            >
              <UiTextarea
                :id="id"
                v-model="form.notes"
                :described-by="describedBy"
                :rows="3"
              />
            </UiField>
          </UiFormGrid>
          <div class="form-actions">
            <UiButton
              variant="primary"
              :busy="submit.busy.value"
              :disabled="final"
              @click="save()"
            >
              Opslaan
            </UiButton>
            <UiButton
              v-if="shipment && shipment.status === 'ingepland' && !shipment.transport_orders.some((order) => order.kind === 'opdracht' && (order.mail_sent_at !== null || order.status !== 'concept'))"
              variant="ghost"
              :busy="submit.busy.value"
              @click="remove"
            >
              Zending verwijderen
            </UiButton>
          </div>
        </UiCard>
      </UiEditArea>

      <UiCard
        v-if="shipment"
        title="Mails aan de klant"
      >
        <ul class="mails">
          <li
            v-for="mail in shipment.customer_mails"
            :key="mail.moment"
          >
            <label>
              <input
                v-model="form[MAIL_KEYS[mail.moment]]"
                type="checkbox"
              >
              {{ CUSTOMER_MAIL_LABELS[mail.moment] }}
            </label>
            <span>{{ mail.sent_at ? `Verstuurd ${momentDate(mail.sent_at)}` : '–' }}</span>
          </li>
        </ul>
        <p
          v-if="!shipment.web_order_id"
          class="muted"
        >
          Een mogelijke order heeft nog geen klantmails.
        </p>
      </UiCard>

      <UiCard
        v-if="shipment?.internal"
        title="Intern (nooit zichtbaar voor de klant)"
      >
        <div class="facts">
          <span>Vracht deze zending: {{ formatCents(shipment.internal.freight_cents) }}</span>
          <span>Vracht hele order: {{ formatCents(shipment.internal.order_freight_cents) }}</span>
          <span v-if="shipment.internal.revenue_excl_cents !== null">Omzet excl. btw: {{ formatCents(shipment.internal.revenue_excl_cents) }}</span>
          <strong v-if="shipment.internal.after_freight_cents !== null">
            Omzet na vracht: {{ formatCents(shipment.internal.after_freight_cents) }}<template v-if="shipment.internal.after_freight_pct !== null"> ({{ shipment.internal.after_freight_pct.toLocaleString('nl-NL') }}%)</template>
          </strong>
        </div>
      </UiCard>

      <UiEditArea v-if="shipment" right="verkooporders.bewerken|inkoop.bewerken">
        <SalesTransportCard
          :shipment="shipment"
          @changed="transportChanged"
        />
      </UiEditArea>
    </template>
  </div>

  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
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
  gap: 8px;
  margin-top: 16px;
}

.unload {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  border: 0;
  margin: 0;
  padding: 0;
}

.unload legend {
  font-size: 0.875rem;
  margin-bottom: 6px;
}

.window {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.mails {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 8px;
}

.mails > li {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}

.muted {
  color: var(--color-muted, #5b6b7d);
}
</style>
