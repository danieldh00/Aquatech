<script setup lang="ts">
import { reactive, ref } from 'vue'

import { updateOrderDetails, type Order, type StaleAddress } from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * "Gegevens wijzigen" (Melding: TAK-0544): the delivery address, e-mail address and phone number of an order that is not shipped
 * yet. The customer card stays as it is. Afterwards the page says what still carries the old address.
 */
const props = defineProps<{ order: Order }>()
const emit = defineEmits<{ changed: [warnings: string[]] }>()

const open = ref(false)
const saving = useSubmit()
const form = reactive({ name: '', company: '', street: '', house_number: '', postcode: '', city: '', country: 'NL', email: '', phone: '' })

const FIELDS = [
  { key: 'name', label: 'Naam', required: true, type: 'text' },
  { key: 'company', label: 'Bedrijf', required: false, type: 'text' },
  { key: 'street', label: 'Straat', required: true, type: 'text' },
  { key: 'house_number', label: 'Huisnummer', required: true, type: 'text' },
  { key: 'postcode', label: 'Postcode', required: true, type: 'text' },
  { key: 'city', label: 'Plaats', required: true, type: 'text' },
  { key: 'country', label: 'Land (2 letters)', required: true, type: 'text' },
  { key: 'email', label: 'E-mailadres', required: false, type: 'email' },
  { key: 'phone', label: 'Telefoon', required: false, type: 'tel' },
] as const

function start(): void {
  const { address } = props.order
  Object.assign(form, { ...address, company: address.company ?? '', email: props.order.email, phone: props.order.phone ?? '' })
  saving.error.value = null
  open.value = true
}

/** What staff still have to do themselves with the new address. */
function warningsOf(stale: StaleAddress): string[] {
  const warnings = stale.labels.map((number) => `Zending ${String(number)} heeft al een verzendlabel met het oude adres. Het label verandert niet mee: geef het nieuwe adres door aan de vervoerder.`)
  if (stale.slip) warnings.push('De pakbon is al geprint met het oude adres. Print hem opnieuw.')
  for (const number of stale.shipments) warnings.push(`Verkoopzending ${number} staat al gepland. Controleer het afleveradres bij de vervoerder.`)
  for (const number of stale.purchase_orders) warnings.push(`Inkooporder ${number} wordt rechtstreeks bij de klant geleverd. Geef het nieuwe adres door aan de leverancier.`)
  return warnings
}

async function save(): Promise<void> {
  const done: { stale: StaleAddress | null } = { stale: null }
  const ok = await saving.run(async () => {
    const { email, phone, ...address } = form
    done.stale = await updateOrderDetails(props.order.id, { address: { ...address, company: address.company.trim() === '' ? null : address.company }, email, phone })
  })
  if (!ok || done.stale === null) return
  open.value = false
  emit('changed', warningsOf(done.stale))
}
</script>

<template>
  <div>
    <UiButton @click="start">
      Gegevens wijzigen
    </UiButton>
    <UiDialog
      v-model:open="open"
      title="Gegevens wijzigen"
    >
      <p>
        Alleen deze bestelling verandert, de klantkaart niet.
        <template v-if="order.billing_address === null">
          Het factuuradres is gelijk aan het afleveradres en verandert mee.
        </template>
      </p>
      <form
        :id="`order-details-${order.id}`"
        novalidate
        @submit.prevent="save"
      >
        <UiFormGrid :columns="2">
          <UiField
            v-for="field in FIELDS"
            :key="field.key"
            v-slot="{ id, describedBy, invalid }"
            :label="field.label"
            :required="field.required"
          >
            <UiInput
              :id="id"
              v-model="form[field.key]"
              :type="field.type"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
        </UiFormGrid>
      </form>
      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <template #actions>
        <UiButton @click="open = false">
          Niet wijzigen
        </UiButton>
        <UiButton
          variant="primary"
          type="submit"
          :form="`order-details-${order.id}`"
          :busy="saving.busy.value"
        >
          Gegevens opslaan
        </UiButton>
      </template>
    </UiDialog>
  </div>
</template>
