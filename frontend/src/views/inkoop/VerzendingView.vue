<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { momentDate } from '@/api/invoices'
import { fetchOrder, formatDate } from '@/api/purchasing'
import {
  createShipment,
  deleteShipment,
  fetchShipment,
  pickupWarning,
  SHIPMENT_STATUS_LABELS,
  SHIPMENT_STATUSES,
  shipmentTone,
  TRANSPORT_TYPE_LABELS,
  TRANSPORT_TYPES,
  updateShipment,
  type ShipmentDetail,
  type ShipmentInput,
  type ShipmentOrder,
  type ShipmentStatus,
  type TransportType,
} from '@/api/shipments'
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

import ShipmentExtrasCard from './ShipmentExtrasCard.vue'
import TransportOrdersCard from './TransportOrdersCard.vue'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { inputToInt } from '@/utils/number-input'

/**
 * Inkoop > Zendingen > one shipment (Melding: TAK-0033). The planner types the lead times and any date that must
 * win; the server calculates the expected arrival, delivery at the warehouse and the last pick-up day (free time).
 * `/zendingen/nieuw?order=<id>` starts a shipment for one purchase order.
 */

const route = useRoute()
const router = useRouter()
const submit = useSubmit()

const isNew = computed(() => route.params.id === 'nieuw')
const shipmentId = computed(() => String(route.params.id))

const shipment = ref<ShipmentDetail | null>(null)
const linkedOrders = ref<ShipmentOrder[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const numberProblem = ref<string | null>(null)

interface FormState {
  status: ShipmentStatus
  transportType: TransportType
  containerNumber: string
  billOfLading: string
  shippingLine: string
  vessel: string
  vesselImo: string
  loadPort: string
  dischargePort: string
  trackingUrl: string
  productType: string
  weightKg: string
  productionStart: string
  productionDays: string
  ready: string
  departure: string
  transitDays: string
  eta: string
  arrival: string
  handlingDays: string
  freeTimeDays: string
  notes: string
}

const form: FormState = reactive({
  status: 'gepland',
  transportType: 'container_40ft',
  containerNumber: '',
  billOfLading: '',
  shippingLine: '',
  vessel: '',
  vesselImo: '',
  loadPort: '',
  dischargePort: '',
  trackingUrl: '',
  productType: '',
  weightKg: '',
  productionStart: '',
  productionDays: '',
  ready: '',
  departure: '',
  transitDays: '',
  eta: '',
  arrival: '',
  handlingDays: '0',
  freeTimeDays: '',
  notes: '',
})

const guard = provideUnsavedGuard()
const block = useDirtyBlock('Zending', () => [form, linkedOrders.value.map((order) => order.id)])

const statusOptions = SHIPMENT_STATUSES.map((value) => ({ value, label: SHIPMENT_STATUS_LABELS[value] }))
const typeOptions = TRANSPORT_TYPES.map((value) => ({ value, label: TRANSPORT_TYPE_LABELS[value] }))

const schedule = computed(() => shipment.value?.schedule ?? null)
/** The arrival comes from the ship's AIS signal: no actual arrival and no date typed by hand. */
const aisEtaShown = computed(() => shipment.value !== null && shipment.value.arrival_on_actual === null && shipment.value.eta_on_manual === null && shipment.value.ais_eta_on !== null)
const warning = computed(() => (schedule.value === null ? '' : pickupWarning(schedule.value)))
const title = computed(() => (isNew.value ? 'Nieuwe zending' : `Zending ${shipment.value?.number ?? ''}`.trim()))

/** Fills the form from a loaded shipment; manual dates show what was typed, never the calculated value. */
function fill(loaded: ShipmentDetail): void {
  shipment.value = loaded
  linkedOrders.value = loaded.orders
  Object.assign(form, {
    status: loaded.status,
    transportType: loaded.transport_type,
    containerNumber: loaded.container_number,
    billOfLading: loaded.bill_of_lading,
    shippingLine: loaded.shipping_line,
    vessel: loaded.vessel,
    vesselImo: loaded.vessel_imo,
    loadPort: loaded.load_port,
    dischargePort: loaded.discharge_port,
    trackingUrl: loaded.tracking_url,
    productType: loaded.product_type,
    weightKg: loaded.expected_weight_kg === null ? '' : String(loaded.expected_weight_kg),
    productionStart: loaded.production_start_on ?? '',
    productionDays: loaded.production_days === null ? '' : String(loaded.production_days),
    ready: loaded.ready_on_manual ?? '',
    departure: loaded.departure_on_manual ?? '',
    transitDays: loaded.transit_days === null ? '' : String(loaded.transit_days),
    eta: loaded.eta_on_manual ?? '',
    arrival: loaded.arrival_on_actual ?? '',
    handlingDays: String(loaded.handling_days),
    freeTimeDays: loaded.free_time_days === null ? '' : String(loaded.free_time_days),
    notes: loaded.notes,
  })
  block.markClean()
}

/** The average transit time was saved as the transit time of this shipment: the form follows, the rest that is typed stays. */
function onTransitDays(days: number): void {
  const wasClean = !block.dirty.value
  form.transitDays = String(days)
  if (wasClean) block.markClean()
}

function dateOrNull(text: string): string | null {
  return text === '' ? null : text
}

/** The request body; an empty date or number clears the field on the server. */
function input(): ShipmentInput {
  return {
    status: form.status,
    transport_type: form.transportType,
    container_number: form.containerNumber,
    bill_of_lading: form.billOfLading,
    shipping_line: form.shippingLine,
    vessel: form.vessel,
    vessel_imo: form.vesselImo,
    load_port: form.loadPort,
    discharge_port: form.dischargePort,
    tracking_url: form.trackingUrl,
    product_type: form.productType,
    expected_weight_kg: inputToInt(form.weightKg) ?? null,
    production_start_on: dateOrNull(form.productionStart),
    production_days: inputToInt(form.productionDays) ?? null,
    ready_on: dateOrNull(form.ready),
    departure_on: dateOrNull(form.departure),
    transit_days: inputToInt(form.transitDays) ?? null,
    eta_on: dateOrNull(form.eta),
    arrival_on: dateOrNull(form.arrival),
    handling_days: inputToInt(form.handlingDays) ?? 0,
    free_time_days: inputToInt(form.freeTimeDays) ?? null,
    notes: form.notes,
    order_ids: linkedOrders.value.map((order) => order.id),
  }
}

const NUMBER_FIELDS = ['weightKg', 'productionDays', 'transitDays', 'handlingDays', 'freeTimeDays'] as const

async function save(): Promise<void> {
  notice.value = null
  numberProblem.value = NUMBER_FIELDS.some((field) => inputToInt(form[field]) === undefined)
    ? 'Vul bij gewicht en dagen alleen hele getallen in.'
    : null
  if (numberProblem.value !== null) return
  const result: { saved: ShipmentDetail | null } = { saved: null }
  const ok = await submit.run(async () => {
    result.saved = isNew.value ? await createShipment(input()) : await updateShipment(shipmentId.value, input())
  })
  if (!ok || result.saved === null) return
  const saved = result.saved
  if (isNew.value) {
    block.markClean()
    await router.replace({ name: 'shipment', params: { id: saved.id } })
  }
  fill(saved)
  notice.value = 'De zending is opgeslagen.'
}

/** Takes an order off this shipment; it counts after saving. */
function unlink(orderId: string): void {
  linkedOrders.value = linkedOrders.value.filter((order) => order.id !== orderId)
}

async function remove(): Promise<void> {
  const ok = await submit.run(() => deleteShipment(shipmentId.value))
  if (!ok) return
  block.markClean()
  await router.push(backToList('shipments'))
}

onMounted(async () => {
  try {
    if (isNew.value) {
      const orderId = route.query.order
      if (typeof orderId === 'string' && orderId !== '') {
        const order = await fetchOrder(orderId)
        linkedOrders.value = [{
          id: order.id,
          number: order.number,
          status: order.status,
          supplier_id: order.supplier.id,
          supplier_name: order.supplier.name,
          expected_on: order.expected_on,
        }]
      }
      block.markClean()
    } else {
      fill(await fetchShipment(shipmentId.value))
    }
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <UiPageHeader :title="title" />

  <div
    class="stack"
    :aria-busy="loading ? 'true' : 'false'"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De zending kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="submit.error.value"
      tone="error"
    >
      {{ submit.error.value }}
    </UiAlert>
    <UiAlert
      v-if="numberProblem"
      tone="error"
    >
      {{ numberProblem }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="warning && shipment && shipment.status !== 'ontvangen' && shipment.status !== 'geannuleerd'"
      tone="warning"
    >
      {{ warning }}
    </UiAlert>

    <template v-if="!loadError && !loading">
      <UiCard
        v-if="schedule"
        title="Verwachte data"
      >
        <div class="facts">
          <UiPill :tone="shipmentTone(form.status)">
            {{ SHIPMENT_STATUS_LABELS[form.status] }}
          </UiPill>
          <span>Klaar: {{ formatDate(schedule.ready_on) }}</span>
          <span>Vertrek: {{ formatDate(schedule.departure_on) }}</span>
          <span>Aankomst: {{ formatDate(schedule.arrival_on) }}{{ schedule.arrival_actual ? ' (aangekomen)' : '' }}<template v-if="aisEtaShown"> (volgens scheepssignaal, gezien {{ momentDate(shipment?.ais_seen_at ?? null) }})</template></span>
          <span>Levering magazijn: {{ formatDate(schedule.delivery_on) }}</span>
          <span>Uiterste ophaaldatum: {{ formatDate(schedule.pickup_deadline_on) }}</span>
        </div>
      </UiCard>

      <UiEditArea right="inkoop.bewerken" note>
        <UiCard title="Levertijdplanning">
          <UiFormGrid :columns="3">
            <UiField
              v-slot="{ id, describedBy }"
              label="Status"
            >
              <UiSelect
                :id="id"
                v-model="form.status"
                :described-by="describedBy"
                :options="statusOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Start productie"
            >
              <UiInput
                :id="id"
                v-model="form.productionStart"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Productietijd (dagen)"
              :error="submit.fieldError('production_days')"
            >
              <UiInput
                :id="id"
                v-model="form.productionDays"
                inputmode="numeric"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Klaar op"
              hint="Leeg laten = start productie plus productietijd."
            >
              <UiInput
                :id="id"
                v-model="form.ready"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Vertrek op"
              hint="Leeg laten = klaar op."
            >
              <UiInput
                :id="id"
                v-model="form.departure"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Transporttijd (dagen)"
              :error="submit.fieldError('transit_days')"
            >
              <UiInput
                :id="id"
                v-model="form.transitDays"
                inputmode="numeric"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Verwachte aankomst (ETA)"
              hint="Leeg laten = vertrek plus transporttijd. Een ingevulde datum wint altijd."
            >
              <UiInput
                :id="id"
                v-model="form.eta"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Werkelijk aangekomen op"
            >
              <UiInput
                :id="id"
                v-model="form.arrival"
                type="date"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Afhandelmarge (dagen)"
              hint="Dagen tussen aankomst en levering op ons magazijn."
              :error="submit.fieldError('handling_days')"
            >
              <UiInput
                :id="id"
                v-model="form.handlingDays"
                inputmode="numeric"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Free time (dagen)"
              hint="Dagen na aankomst waarbinnen de container opgehaald moet zijn."
              :error="submit.fieldError('free_time_days')"
            >
              <UiInput
                :id="id"
                v-model="form.freeTimeDays"
                inputmode="numeric"
                :described-by="describedBy"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <UiCard title="Vervoer">
          <UiFormGrid :columns="3">
            <UiField
              v-slot="{ id, describedBy }"
              label="Soort vervoer"
            >
              <UiSelect
                :id="id"
                v-model="form.transportType"
                :described-by="describedBy"
                :options="typeOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Containernummer"
            >
              <UiInput
                :id="id"
                v-model="form.containerNumber"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="BL / waybill"
            >
              <UiInput
                :id="id"
                v-model="form.billOfLading"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Rederij"
            >
              <UiInput
                :id="id"
                v-model="form.shippingLine"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Schip"
            >
              <UiInput
                :id="id"
                v-model="form.vessel"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="IMO-nummer schip"
            >
              <UiInput
                :id="id"
                v-model="form.vesselImo"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Laadhaven"
            >
              <UiInput
                :id="id"
                v-model="form.loadPort"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Loshaven"
            >
              <UiInput
                :id="id"
                v-model="form.dischargePort"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Verwacht gewicht (kg)"
              :error="submit.fieldError('expected_weight_kg')"
            >
              <UiInput
                :id="id"
                v-model="form.weightKg"
                inputmode="numeric"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Type producten"
              class="full"
            >
              <UiInput
                :id="id"
                v-model="form.productType"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Trackinglink"
              hint="Een https-adres, bijvoorbeeld van de rederij."
              class="full"
              :error="submit.fieldError('tracking_url')"
            >
              <UiInput
                :id="id"
                v-model="form.trackingUrl"
                type="url"
                :described-by="describedBy"
              />
            </UiField>
          </UiFormGrid>
          <p
            v-if="form.trackingUrl"
            class="hint"
          >
            <a
              :href="form.trackingUrl"
              target="_blank"
              rel="noopener noreferrer"
            >Zending volgen</a>
          </p>
        </UiCard>

        <UiCard title="Inkooporders">
          <p
            v-if="linkedOrders.length === 0"
            class="hint"
          >
            Nog geen inkooporders aan deze zending gekoppeld. Maak de zending vanuit een inkooporder met de knop "Zending maken".
          </p>
          <ul
            v-else
            class="orders"
          >
            <li
              v-for="order in linkedOrders"
              :key="order.id"
            >
              <RouterLink :to="{ name: 'purchase-order', params: { id: order.id } }">
                {{ order.number }}
              </RouterLink>
              <span>{{ order.supplier_name }}</span>
              <UiButton
                variant="ghost"
                :aria-label="`Inkooporder ${order.number} loskoppelen`"
                @click="unlink(order.id)"
              >
                Loskoppelen
              </UiButton>
            </li>
          </ul>
        </UiCard>
      </UiEditArea>

      <ShipmentExtrasCard
        v-if="shipment && !isNew"
        :shipment="shipment"
        @changed="shipment = $event"
        @transit-days="onTransitDays"
      />

      <UiEditArea v-if="shipment && !isNew" right="inkoop.bewerken">
        <TransportOrdersCard
          :shipment="shipment"
          @changed="shipment = $event"
        />
      </UiEditArea>

      <UiEditArea right="inkoop.bewerken">
        <UiCard title="Notities">
          <UiField
            v-slot="{ id, describedBy }"
            label="Notities"
            :error="submit.fieldError('notes')"
          >
            <UiTextarea
              :id="id"
              v-model="form.notes"
              :described-by="describedBy"
              :rows="4"
            />
          </UiField>
        </UiCard>
      </UiEditArea>

      <div class="form-actions">
        <UiButton
          v-if="can('inkoop.bewerken')"
          variant="primary"
          :busy="submit.busy.value"
          @click="save"
        >
          Opslaan
        </UiButton>
        <UiButton
          v-if="(!isNew && (form.status === 'gepland' || form.status === 'geannuleerd')) && can('inkoop.volledig')"
          variant="danger"
          :busy="submit.busy.value"
          @click="remove"
        >
          Verwijderen
        </UiButton>
      </div>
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

.stack > * {
  min-width: 0;
}

.facts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 20px;
  align-items: center;
}

.hint {
  margin: 8px 0 0;
  color: var(--color-text-muted);
}

.orders {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.orders li {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
}

.form-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.orders a {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
}
</style>
