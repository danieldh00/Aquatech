<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import {
  downloadOrderExcel,
  downloadOrderPdf,
  fetchOrderMail,
  sendOrder,
  updateOrderDelivery,
} from '@/api/customerOrders'
import { fetchDeliveryChoices, type DeliveryLocation } from '@/api/deliveryLocations'
import { DELIVERY_LABELS, formatDate, type Order } from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { saveFile } from '@/utils/save-file'
import { can } from '@/session'

import SupplierParcels from './SupplierParcels.vue'

/**
 * The supplier side of a purchase order (Melding: TAK-0022): the PDF, mailing it to the supplier, where the supplier
 * delivers (TAK-0651) and its parcels (TAK-0649, TAK-0659). A concept for a customer order is
 * ordered and mailed in one step ("Goedkeuren en versturen"); nothing goes to the supplier without this click.
 */

const props = defineProps<{
  order: Order
  /** Saves what is still typed on the order itself; false when that did not work. */
  beforeMail?: () => Promise<boolean>
}>()
const emit = defineEmits<{ changed: [order: Order] }>()

const notice = ref<string | null>(null)
const acting = useSubmit()
const loadingMail = useSubmit()

const customerOrder = computed(() => props.order.web_order_id != null)
const approve = computed(() => customerOrder.value && props.order.status === 'concept')
const sendable = computed(() => approve.value || props.order.status === 'besteld' || props.order.status === 'deels_ontvangen')

/** Our own locations; an id is the choice for one of them, 'magazijn' when there are none (the company address). */
const locations = ref<DeliveryLocation[]>([])
onMounted(async () => {
  if (can('inkoop.bewerken')) locations.value = await fetchDeliveryChoices().catch(() => [])
})
const own = computed(() => props.order.delivery?.kind === 'magazijn')
/** A concept goes anywhere; what is ordered and comes to us can still go to another location of ours. */
const deliveryEditable = computed(() => can('inkoop.bewerken') && (props.order.status === 'concept' || (own.value && props.order.status === 'besteld' && locations.value.length > 1)))

const choiceOf = (order: Order): string => (order.delivery?.kind === 'magazijn' ? (order.delivery.location_id ?? 'magazijn') : (order.delivery?.kind ?? ''))
const ADDRESS_FIELDS = ['name', 'street', 'postcode', 'city', 'country'] as const
const ADDRESS_LABELS: Record<string, string> = { name: 'naam', street: 'straat en huisnummer', postcode: 'postcode', city: 'plaats', country: 'land' }
const delivery = ref({ choice: '', name: '', street: '', postcode: '', city: '', country: 'NL' })
const deliveryBlock = useDirtyBlock('Afleveradres', () => delivery.value)
const toOwn = computed(() => delivery.value.choice !== 'klant' && delivery.value.choice !== 'anders')

const choices = computed(() => {
  const list = locations.value.map((location) => ({ value: location.id, label: `${location.name} (${location.street}, ${location.city})` }))
  const current = choiceOf(props.order)
  if (current === '') list.unshift({ value: '', label: 'Kies het afleveradres' })
  else if (own.value && !list.some((option) => option.value === current)) list.unshift({ value: current, label: 'Eigen locatie' })
  else if (list.length === 0) list.push({ value: 'magazijn', label: 'Eigen adres (bedrijfsprofiel)' })
  if (props.order.status === 'concept') {
    if (customerOrder.value) list.push({ value: 'klant', label: 'Adres van de klant' })
    list.push({ value: 'anders', label: 'Ander adres' })
  }
  return list
})
const chosenLocation = computed(() => locations.value.find((location) => location.id === delivery.value.choice))

/**
 * Fills the delivery fields from the order. Another card on the page can send a new order while something is typed here,
 * so they are only filled again when the saved address changed.
 */
function fill(order: Order, previous?: Order): void {
  if (previous?.id !== order.id || JSON.stringify(previous.delivery) !== JSON.stringify(order.delivery)) fillDelivery(order)
}

function fillDelivery(order: Order): void {
  const address = order.delivery?.address
  delivery.value = {
    choice: choiceOf(order),
    name: address?.name ?? '',
    street: address?.street ?? '',
    postcode: address?.postcode ?? '',
    city: address?.city ?? '',
    country: address?.country ?? 'NL',
  }
  deliveryBlock.markClean()
}
watch(() => props.order, fill, { immediate: true })

/** The address on the customer order of a concept (Melding: TAK-0661). */
const customer = computed(() => props.order.customer_delivery ?? null)
const differs = computed(() => customer.value !== null && ADDRESS_FIELDS.some((field) => delivery.value[field].trim() !== customer.value?.address[field]))

/** Another choice. The address of the customer is filled in and saved at once; what was saved for that choice comes back. */
async function choose(choice: string): Promise<void> {
  delivery.value.choice = choice
  if (choice !== 'klant') return
  const saved = props.order.delivery
  Object.assign(delivery.value, (saved?.kind === 'klant' ? saved.address : null) ?? customer.value?.address)
  if (saved?.kind !== 'klant' && customer.value?.missing.length === 0) await saveDelivery()
}

/** What is typed is saved first: the PDF, the Excel sheet and the mail hold it. */
async function savedDelivery(): Promise<boolean> {
  return !deliveryEditable.value || !deliveryBlock.dirty.value || await saveDelivery()
}

/** For the button "Bestellen" of the page. */
defineExpose({ savedDelivery })

/** Saves where the supplier delivers. */
async function saveDelivery(): Promise<boolean> {
  notice.value = null
  const { choice, ...address } = delivery.value
  if (acting.refuse({ 'delivery.kind': choice === '' && 'Kies het afleveradres.' })) return false
  const kind = choice === 'klant' || choice === 'anders' ? choice : 'magazijn'
  const result: { order: Order | null } = { order: null }
  const ok = await acting.run(async () => {
    result.order = await updateOrderDelivery(props.order.id, kind, chosenLocation.value?.id ?? null, kind === 'magazijn' ? null : address)
  })
  if (!ok || result.order === null) return false
  fillDelivery(result.order)
  notice.value = props.order.status === 'concept' ? 'Het afleveradres is opgeslagen.' : 'Het afleveradres is opgeslagen. De leverancier weet dit nog niet: mail de order opnieuw.'
  emit('changed', result.order)
  return true
}

/** Downloads the PDF as the supplier gets it. */
async function onPdf(): Promise<void> {
  if (!(await savedDelivery())) return
  await acting.run(async () => {
    const file = await downloadOrderPdf(props.order.id)
    saveFile(file.blob, file.filename)
  })
}

/** Downloads the lines as an Excel sheet to send to the supplier. */
async function onExcel(): Promise<void> {
  if (!(await savedDelivery())) return
  await acting.run(async () => {
    const file = await downloadOrderExcel(props.order.id)
    saveFile(file.blob, file.filename)
  })
}

const mailOpen = ref(false)
const mail = ref({ to: '', subject: '', text: '', resend: false, sentBefore: false })

/** Opens the mail as it will go out, to check and adjust it. What is typed on the page is saved first: the mail holds it. */
async function openMail(): Promise<void> {
  notice.value = null
  acting.error.value = null
  if (!(await savedDelivery())) return
  if (props.beforeMail !== undefined && !(await props.beforeMail())) {
    acting.error.value = 'De wijzigingen in de inkooporder konden niet worden opgeslagen. Kijk bij Regels wat er mis is.'
    return
  }
  const ok = await loadingMail.run(async () => {
    const draft = await fetchOrderMail(props.order.id)
    mail.value = { to: draft.to, subject: draft.subject, text: draft.text, resend: false, sentBefore: draft.sent_at !== null }
  })
  if (ok) mailOpen.value = true
}

/** Sends the mail (a concept for a customer order is ordered in the same step). */
async function send(): Promise<void> {
  const result: { order: Order | null } = { order: null }
  const ok = await acting.run(async () => {
    result.order = await sendOrder(props.order.id, { to: mail.value.to, subject: mail.value.subject, text: mail.value.text, resend: mail.value.resend })
  })
  if (ok && result.order) {
    mailOpen.value = false
    notice.value = approve.value ? 'De order is besteld en naar de leverancier gemaild.' : 'De order is naar de leverancier gemaild.'
    emit('changed', result.order)
  }
}
</script>

<template>
  <UiCard :title="customerOrder ? 'Leveranciersbestelling bij klantorder' : 'Leverancier'">
    <div class="panel">
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="acting.error.value || loadingMail.error.value"
        tone="error"
      >
        {{ acting.error.value ?? loadingMail.error.value }}
      </UiAlert>

      <UiAlert
        v-if="order.mail_error"
        tone="error"
      >
        {{ order.mail_error }}
      </UiAlert>
      <p class="status">
        <template v-if="order.mail_sent_at">
          Gemaild op {{ formatDate(order.mail_sent_at) }} naar {{ order.mail_sent_to }}.
        </template>
        <template v-else>
          Nog niet naar de leverancier gemaild.
        </template>
      </p>

      <template v-if="deliveryEditable">
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Afleveradres"
            :error="acting.fieldError('delivery.kind') ?? acting.fieldError('location_id')"
          >
            <UiSelect
              :id="id"
              :model-value="delivery.choice"
              :described-by="describedBy"
              :invalid="invalid"
              :options="choices"
              @update:model-value="choose"
            />
          </UiField>
        </UiFormGrid>
        <template v-if="delivery.choice === 'klant' && customer !== null">
          <UiAlert
            v-if="customer.missing.length > 0"
            tone="warning"
          >
            Op klantorder {{ customer.number }} is dit niet ingevuld: {{ customer.missing.map((field) => ADDRESS_LABELS[field] ?? field).join(', ') }}. Vul het hier aan, of <RouterLink :to="{ name: 'order', params: { id: order.web_order_id } }">
              pas het adres aan op de klantorder
            </RouterLink>.
          </UiAlert>
          <div
            v-else-if="differs"
            class="buttons"
          >
            <span class="muted">Dit adres wijkt af van klantorder {{ customer.number }}.</span>
            <UiButton @click="Object.assign(delivery, customer.address)">
              Adres uit de klantorder overnemen
            </UiButton>
          </div>
        </template>
        <UiFormGrid
          v-if="!toOwn"
          :columns="2"
        >
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Naam"
            :error="acting.fieldError('delivery.name')"
          >
            <UiInput
              :id="id"
              v-model="delivery.name"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Straat en huisnummer"
            :error="acting.fieldError('delivery.street')"
          >
            <UiInput
              :id="id"
              v-model="delivery.street"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Postcode"
            :error="acting.fieldError('delivery.postcode')"
          >
            <UiInput
              :id="id"
              v-model="delivery.postcode"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Plaats"
            :error="acting.fieldError('delivery.city')"
          >
            <UiInput
              :id="id"
              v-model="delivery.city"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Land"
            hint="Twee letters, bijvoorbeeld NL of DE."
            :error="acting.fieldError('delivery.country')"
          >
            <UiInput
              :id="id"
              v-model="delivery.country"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
        </UiFormGrid>
        <p
          v-else-if="chosenLocation && chosenLocation.extra_work_days > 0"
          class="muted"
        >
          De klant krijgt zijn bestelling {{ chosenLocation.extra_work_days }} {{ chosenLocation.extra_work_days === 1 ? 'werkdag' : 'werkdagen' }} na aankomst op deze locatie.
        </p>
        <div class="buttons">
          <UiButton
            :busy="acting.busy.value"
            @click="saveDelivery"
          >
            Afleveradres opslaan
          </UiButton>
        </div>
      </template>
      <div
        v-else-if="order.delivery"
        class="delivery"
      >
        <span class="label">Afleveradres ({{ DELIVERY_LABELS[order.delivery.kind] }})</span>
        <span
          v-for="line in order.delivery.lines"
          :key="line"
        >{{ line }}</span>
      </div>

      <SupplierParcels
        v-if="order.status !== 'concept'"
        :order="order"
        @changed="emit('changed', $event)"
      />

      <div class="buttons">
        <UiButton
          v-if="sendable && can('inkoop.versturen')"
          variant="primary"
          :busy="loadingMail.busy.value"
          @click="openMail"
        >
          {{ approve ? 'Goedkeuren en versturen' : 'Mailen naar leverancier' }}
        </UiButton>
        <UiButton
          v-if="can('gegevens.inkoopprijzen')"
          :busy="acting.busy.value"
          @click="onPdf"
        >
          PDF downloaden
        </UiButton>
        <UiButton
          v-if="can('gegevens.inkoopprijzen')"
          :busy="acting.busy.value"
          @click="onExcel"
        >
          Excel voor de leverancier
        </UiButton>
      </div>
    </div>
  </UiCard>

  <UiDialog
    v-model:open="mailOpen"
    :title="approve ? 'Goedkeuren en versturen' : 'Inkooporder mailen'"
  >
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Aan"
        hint="Hoogstens drie adressen, gescheiden door een komma."
        :error="acting.fieldError('to')"
      >
        <UiInput
          :id="id"
          v-model="mail.to"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Onderwerp"
        :error="acting.fieldError('subject')"
      >
        <UiInput
          :id="id"
          v-model="mail.subject"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Tekst"
        class="full"
      >
        <UiTextarea
          :id="id"
          v-model="mail.text"
          :described-by="describedBy"
          :rows="10"
        />
      </UiField>
      <div
        v-if="mail.sentBefore"
        class="full checkbox"
      >
        <label>
          <input
            v-model="mail.resend"
            type="checkbox"
          >
          Deze order is al verstuurd: opnieuw versturen
        </label>
      </div>
    </UiFormGrid>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="mailOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="acting.busy.value"
        :disabled="mail.sentBefore && !mail.resend"
        @click="send"
      >
        {{ approve ? 'Bestellen en versturen' : 'Versturen' }}
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.panel {
  display: grid;
  gap: 12px;
}

.status,
.muted {
  margin: 0;
  color: var(--color-text-muted);
}

.delivery {
  display: grid;
  gap: 2px;
}

.delivery .label {
  font-size: 0.85rem;
  color: var(--color-text-muted);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}

.checkbox label {
  display: flex;
  gap: 8px;
  align-items: center;
}
</style>
