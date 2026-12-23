<script setup lang="ts">
import { reactive, ref, watch } from 'vue'

import { formatDate } from '@/api/purchasing'
import {
  deleteShipmentDocument,
  saveShipmentLegs,
  setDocumentWithTransportOrder,
  shipmentDocumentUrl,
  updateShipment,
  uploadShipmentDocument,
  type ShipmentDetail,
  type ShipmentDocument,
  type ShipmentLeg,
} from '@/api/shipments'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { rowKey } from '@/utils/row-key'

/**
 * Documents, legs and planned-versus-actual of one shipment (Melding: TAK-0088): PDFs kept with the shipment (choose
 * which go with the transport order mail), one vessel per leg, and how far the real arrival lies from the plan, with the
 * average of earlier shipments on the same route. Every server answer is the whole shipment, handed on through `changed`.
 */
const props = defineProps<{ shipment: ShipmentDetail }>()
const emit = defineEmits<{ changed: [shipment: ShipmentDetail]; transitDays: [days: number] }>()

const submit = useSubmit()
const notice = ref<string | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const legs = reactive<ShipmentLeg[]>([])
const legsBlock = useDirtyBlock('Etappes', () => legs)

/** Shows the saved legs. */
function fillLegs(saved: ShipmentLeg[]): void {
  legs.splice(0, legs.length, ...saved.map((leg) => ({ ...leg })))
  legsBlock.markClean()
}

// Every answer is the whole shipment, so another action (a document, saving the shipment) keeps the legs being typed.
watch(
  () => props.shipment.legs,
  (saved) => {
    if (!legsBlock.dirty.value) fillLegs(saved ?? [])
  },
  { immediate: true },
)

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

async function upload(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  await run(() => uploadShipmentDocument(props.shipment.id, file), 'Het document is bewaard.')
  input.value = ''
}

/** Saves the choice; when the server refuses, the checkbox goes back to what is saved. */
async function choose(document: ShipmentDocument, box: HTMLInputElement): Promise<void> {
  const checked = box.checked
  const ok = await run(() => setDocumentWithTransportOrder(document.id, checked), checked ? 'Het document gaat mee met de transportopdracht.' : 'Het document gaat niet meer mee.')
  if (!ok) box.checked = document.with_transport_order
}

function remove(document: ShipmentDocument): Promise<boolean> {
  return run(() => deleteShipmentDocument(document.id), 'Het document is verwijderd.')
}

function addLeg(): void {
  legs.push({ load_port: '', discharge_port: '', vessel: '', vessel_imo: '', departure_on: null, arrival_on: null, ais_eta_at: null, ais_destination: '', ais_seen_at: null })
}

function removeLeg(index: number): void {
  legs.splice(index, 1)
}

function saveLegs(): Promise<boolean> {
  const body = legs.map((leg) => ({ ...leg, departure_on: leg.departure_on || null, arrival_on: leg.arrival_on || null }))
  return run(async () => {
    const saved = await saveShipmentLegs(props.shipment.id, body)
    fillLegs(saved.legs ?? [])
    return saved
  }, 'De etappes zijn opgeslagen.')
}

/** Takes the average transit time of the route as the transit time of this shipment. */
async function adoptAverage(days: number): Promise<void> {
  const ok = await run(() => updateShipment(props.shipment.id, { transit_days: days }), 'De gemiddelde transittijd is overgenomen.')
  if (ok) emit('transitDays', days)
}

/** A moment from the API as "16 dec 2026, 10:30" in Amsterdam time. */
function formatDateTime(value: string): string {
  return new Date(value).toLocaleString('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })
}

/** "3 dagen te laat", "2 dagen te vroeg" or "op tijd". */
function deviationText(days: number): string {
  if (days === 0) return 'op tijd'
  const count = Math.abs(days)
  return `${String(count)} dag${count === 1 ? '' : 'en'} ${days > 0 ? 'te laat' : 'te vroeg'}`
}

function sizeText(bytes: number): string {
  return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${String(Math.max(1, Math.round(bytes / 1024)))} kB`
}
</script>

<template>
  <UiCard title="Documenten, etappes en afwijking">
    <div class="stack">
      <UiAlert
        v-if="submit.error.value"
        tone="error"
      >
        {{ submit.error.value }}
      </UiAlert>
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>

      <section>
        <h3>Gepland tegen werkelijk</h3>
        <p
          v-if="shipment.deviation_days === null || shipment.deviation_days === undefined"
          class="hint"
        >
          Zodra de aankomstdatum is ingevuld (en vertrekdatum plus transittijd bekend zijn), zie je hier of de zending op tijd was.
        </p>
        <div
          v-else
          class="facts"
        >
          <UiPill :tone="shipment.deviation_flagged ? 'warning' : 'success'">
            Aankomst {{ deviationText(shipment.deviation_days) }}
          </UiPill>
        </div>
        <ul
          v-if="shipment.orders.some((order) => order.deviation_days !== null && order.deviation_days !== undefined)"
          class="plain"
        >
          <li
            v-for="order in shipment.orders.filter((entry) => entry.deviation_days !== null && entry.deviation_days !== undefined)"
            :key="order.id"
          >
            {{ order.number }}: beloofd {{ formatDate(order.expected_on) }}, {{ deviationText(order.deviation_days ?? 0) }}
          </li>
        </ul>
        <div
          v-if="shipment.route_average"
          class="facts"
        >
          <span>
            Eerdere zendingen op deze route ({{ shipment.route_average.count }}): gemiddeld {{ shipment.route_average.average_transit_days }} dagen onderweg<template v-if="shipment.route_average.average_deviation_days !== null">, gemiddelde afwijking {{ shipment.route_average.average_deviation_days }} dagen</template>.
          </span>
          <UiButton
            v-if="shipment.route_average.average_transit_days !== null && shipment.route_average.average_transit_days !== shipment.transit_days"
            :busy="submit.busy.value"
            @click="adoptAverage(shipment.route_average.average_transit_days)"
          >
            Gemiddelde als transittijd overnemen
          </UiButton>
        </div>
      </section>

      <section>
        <h3>Documenten</h3>
        <p
          v-if="(shipment.documents ?? []).length === 0"
          class="hint"
        >
          Nog geen documenten. Bewaar hier bijvoorbeeld de packing list, de BL of de factuur als PDF.
        </p>
        <ul class="plain">
          <li
            v-for="document in shipment.documents ?? []"
            :key="document.id"
            class="facts"
          >
            <a
              :href="shipmentDocumentUrl(document.id)"
              target="_blank"
              rel="noopener"
            >{{ document.name }}</a>
            <span>{{ sizeText(document.size) }}</span>
            <label>
              <input
                type="checkbox"
                :checked="document.with_transport_order"
                :disabled="submit.busy.value"
                @change="choose(document, $event.target as HTMLInputElement)"
              >
              Mee met transportopdracht
            </label>
            <UiButton
              variant="danger"
              :aria-label="`Document ${document.name} verwijderen`"
              :busy="submit.busy.value"
              @click="remove(document)"
            >
              Verwijderen
            </UiButton>
          </li>
        </ul>
        <label class="upload">
          PDF toevoegen
          <input
            ref="fileInput"
            type="file"
            accept="application/pdf"
            @change="upload"
          >
        </label>
      </section>

      <section>
        <h3>Etappes en schepen</h3>
        <p
          v-if="legs.length === 0"
          class="hint"
        >
          Geen etappes. Voeg een etappe toe als de zending met meer dan een schip reist.
        </p>
        <div
          v-for="(leg, index) in legs"
          :key="rowKey(leg)"
          class="leg"
        >
          <UiFormGrid :columns="3">
            <UiField
              v-slot="{ id, describedBy }"
              label="Laadhaven"
            >
              <UiInput
                :id="id"
                v-model="leg.load_port"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Loshaven"
            >
              <UiInput
                :id="id"
                v-model="leg.discharge_port"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Schip"
            >
              <UiInput
                :id="id"
                v-model="leg.vessel"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="IMO-nummer"
            >
              <UiInput
                :id="id"
                v-model="leg.vessel_imo"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Vertrek"
            >
              <UiInput
                :id="id"
                :model-value="leg.departure_on ?? ''"
                type="date"
                :described-by="describedBy"
                @update:model-value="leg.departure_on = $event || null"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Aankomst"
            >
              <UiInput
                :id="id"
                :model-value="leg.arrival_on ?? ''"
                type="date"
                :described-by="describedBy"
                @update:model-value="leg.arrival_on = $event || null"
              />
            </UiField>
          </UiFormGrid>
          <p
            v-if="leg.ais_seen_at"
            class="hint"
          >
            Scheepssignaal (AIS): laatst gezien {{ formatDateTime(leg.ais_seen_at) }}<template v-if="leg.ais_destination">, bestemming {{ leg.ais_destination }}</template><template v-if="leg.ais_eta_at">, verwachte aankomst {{ formatDateTime(leg.ais_eta_at) }}</template>.
          </p>
          <UiButton
            variant="ghost"
            @click="removeLeg(index)"
          >
            Etappe verwijderen
          </UiButton>
        </div>
        <div class="form-actions">
          <UiButton
            :disabled="legs.length >= 6"
            @click="addLeg"
          >
            Etappe toevoegen
          </UiButton>
          <UiButton
            variant="primary"
            :busy="submit.busy.value"
            @click="saveLegs"
          >
            Etappes opslaan
          </UiButton>
        </div>
      </section>
    </div>
  </UiCard>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 20px;
}

h3 {
  margin: 0 0 8px;
}

.facts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}

.plain {
  list-style: none;
  margin: 0 0 8px;
  padding: 0;
  display: grid;
  gap: 6px;
}

.form-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.leg {
  border: 1px solid var(--color-line, #d6dde6);
  border-radius: 6px;
  padding: 10px 12px;
  margin-bottom: 12px;
  display: grid;
  gap: 8px;
  justify-items: start;
}

.upload {
  display: grid;
  gap: 4px;
}
</style>
