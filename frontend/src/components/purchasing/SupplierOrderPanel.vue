<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import {
  downloadOrderExcel,
  downloadOrderPdf,
  fetchOrderMail,
  sendOrder,
  updateOrderDelivery,
  updateOrderTracking,
} from '@/api/customerOrders'
import { DELIVERY_KINDS, DELIVERY_LABELS, formatDate, type Order } from '@/api/purchasing'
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

/**
 * The supplier side of a purchase order (Melding: TAK-0022): the PDF, mailing it to the supplier and, for an order
 * that came from a customer order, where the supplier delivers and its tracking code. A concept for a customer order is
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
const deliveryEditable = computed(() => approve.value)

const kindOptions = DELIVERY_KINDS.map((kind) => ({ value: kind, label: DELIVERY_LABELS[kind] }))
const delivery = ref({ kind: 'klant', name: '', street: '', postcode: '', city: '', country: 'NL' })
const tracking = ref('')
const deliveryBlock = useDirtyBlock('Afleveradres', () => delivery.value)
const trackingBlock = useDirtyBlock('Volgcode', () => tracking.value.trim())

/**
 * Fills the delivery and tracking fields from the order. Another card on the page can send a new order while something
 * is typed here, so a field is only filled again when its saved value changed.
 */
function fill(order: Order, previous?: Order): void {
  if (previous?.id !== order.id || JSON.stringify(previous.delivery) !== JSON.stringify(order.delivery)) fillDelivery(order)
  if (previous?.id !== order.id || previous.tracking_code !== order.tracking_code) {
    tracking.value = order.tracking_code ?? ''
    trackingBlock.markClean()
  }
}

function fillDelivery(order: Order): void {
  const address = order.delivery?.address
  delivery.value = {
    kind: order.delivery?.kind ?? 'klant',
    name: address?.name ?? '',
    street: address?.street ?? '',
    postcode: address?.postcode ?? '',
    city: address?.city ?? '',
    country: address?.country ?? 'NL',
  }
  deliveryBlock.markClean()
}
watch(() => props.order, fill, { immediate: true })

/** Saves the delivery address of a concept. */
async function saveDelivery(): Promise<boolean> {
  notice.value = null
  const { kind: chosen, ...address } = delivery.value
  const kind = DELIVERY_KINDS.find((item) => item === chosen) ?? 'klant'
  const result: { order: Order | null } = { order: null }
  const ok = await acting.run(async () => {
    result.order = await updateOrderDelivery(props.order.id, kind, kind === 'magazijn' ? null : address)
  })
  if (!ok || result.order === null) return false
  fillDelivery(result.order)
  notice.value = 'Het afleveradres is opgeslagen.'
  emit('changed', result.order)
  return true
}

/** Saves the tracking code; the customer gets it by mail once when the supplier delivers there. */
async function saveTracking(): Promise<void> {
  notice.value = null
  const result: { order: (Order & { tracking_mailed: boolean }) | null } = { order: null }
  const ok = await acting.run(async () => {
    result.order = await updateOrderTracking(props.order.id, tracking.value.trim())
  })
  if (ok && result.order) {
    trackingBlock.markClean()
    notice.value = result.order.tracking_mailed ? 'De volgcode is opgeslagen en naar de klant gemaild.' : 'De volgcode is opgeslagen.'
    emit('changed', result.order)
  }
}

/** Downloads the PDF as the supplier gets it. */
async function onPdf(): Promise<void> {
  await acting.run(async () => {
    const file = await downloadOrderPdf(props.order.id)
    saveFile(file.blob, file.filename)
  })
}

/** Downloads the lines as an Excel sheet to send to the supplier. */
async function onExcel(): Promise<void> {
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
  if (deliveryEditable.value && deliveryBlock.dirty.value && !(await saveDelivery())) return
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

      <template v-if="customerOrder">
        <template v-if="deliveryEditable">
          <UiFormGrid>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Afleveradres"
              :error="acting.fieldError('delivery.kind')"
            >
              <UiSelect
                :id="id"
                v-model="delivery.kind"
                :described-by="describedBy"
                :invalid="invalid"
                :options="kindOptions"
              />
            </UiField>
          </UiFormGrid>
          <UiFormGrid
            v-if="delivery.kind !== 'magazijn'"
            :columns="2"
          >
            <UiField
              v-slot="{ id, describedBy }"
              label="Naam"
            >
              <UiInput
                :id="id"
                v-model="delivery.name"
                :described-by="describedBy"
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
              v-slot="{ id, describedBy }"
              label="Postcode"
            >
              <UiInput
                :id="id"
                v-model="delivery.postcode"
                :described-by="describedBy"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Plaats"
            >
              <UiInput
                :id="id"
                v-model="delivery.city"
                :described-by="describedBy"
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
            v-else
            class="muted"
          >
            Het adres van het magazijn komt uit het bedrijfsprofiel.
          </p>
          <div class="buttons">
            <UiButton
              v-if="can('inkoop.bewerken')"
              :busy="acting.busy.value"
              @click="saveDelivery"
            >
              Afleveradres opslaan
            </UiButton>
          </div>
        </template>
        <div
          v-else
          class="delivery"
        >
          <span class="label">Afleveradres ({{ DELIVERY_LABELS[order.delivery?.kind ?? 'klant'] }})</span>
          <span
            v-for="line in order.delivery?.lines ?? []"
            :key="line"
          >{{ line }}</span>
        </div>

        <UiFormGrid v-if="order.status !== 'concept'">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Volgcode van de leverancier"
            :status="order.delivery?.kind === 'klant' ? 'De klant krijgt een nieuwe volgcode één keer per mail.' : 'De klant krijgt geen mail: de leverancier levert niet bij de klant.'"
            :error="acting.fieldError('code')"
          >
            <UiInput
              :id="id"
              v-model="tracking"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
        </UiFormGrid>
        <div
          v-if="order.status !== 'concept'"
          class="buttons"
        >
          <UiButton
            v-if="can('inkoop.bewerken')"
            :busy="acting.busy.value"
            @click="saveTracking"
          >
            Volgcode opslaan
          </UiButton>
          <span
            v-if="order.tracking_mailed_at"
            class="muted"
          >Klant gemaild op {{ formatDate(order.tracking_mailed_at) }}</span>
        </div>
      </template>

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
