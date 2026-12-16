<script setup lang="ts">
import { ref } from 'vue'

import { createSupplier, type Supplier } from '@/api/suppliers'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Dialog "Nieuwe leverancier" op het artikelscherm (Melding: TAK-0077): naam, land, valuta en bestel-e-mail, de
 * verplichte velden van het leveranciersscherm. De code komt automatisch van de server. Het dialoog staat boven het artikel,
 * dus niets op het artikelscherm gaat verloren. Een bestaande naam wordt gemeld, met de keuze die leverancier te nemen.
 */
const props = defineProps<{ existing: readonly { id: string; name: string }[] }>()
const emit = defineEmits<{ created: [supplier: Supplier]; pick: [supplierId: string] }>()

const open = defineModel<boolean>('open', { default: false })
const name = ref('')
const country = ref('Nederland')
const currency = ref('EUR')
const orderEmail = ref('')
const duplicate = ref<{ id: string; name: string } | null>(null)
const saved = ref<Supplier | null>(null)
const save = useSubmit()

/** Clears the form for the next time the dialog opens. */
function reset(): void {
  name.value = ''
  country.value = 'Nederland'
  currency.value = 'EUR'
  orderEmail.value = ''
  duplicate.value = null
  saved.value = null
  save.error.value = null
  save.fieldErrors.value = {}
}

/** Closes the dialog and forgets what was typed. */
function close(): void {
  open.value = false
  reset()
}

/** Takes the existing supplier with the same name instead of creating a second one. */
function useExisting(): void {
  if (duplicate.value === null) return
  emit('pick', duplicate.value.id)
  close()
}

/** Creates the supplier like the supplier screen does and hands it to the article. */
async function submit(): Promise<void> {
  duplicate.value = null
  const wanted = name.value.trim().toLowerCase()
  const same = props.existing.find((supplier) => supplier.name.trim().toLowerCase() === wanted)
  if (wanted !== '' && same !== undefined) {
    duplicate.value = same
    return
  }
  const result: { supplier: Supplier | null } = { supplier: null }
  const ok = await save.run(async () => {
    result.supplier = await createSupplier({
      name: name.value.trim(),
      code: null,
      contact_name: null,
      email: null,
      order_email: orderEmail.value.trim(),
      phone: null,
      website: null,
      address: null,
      postal_code: null,
      city: null,
      country: country.value.trim(),
      customer_no: null,
      vat_no: null,
      chamber_no: null,
      iban: null,
      pickup_address: null,
      bank: null,
      bic: null,
      creditor_no: null,
      currency: currency.value.trim().toUpperCase(),
      prepayment: false,
      deposit_pct: null,
      production_days: null,
      transport_days: null,
      incoterm: null,
      discount_note: null,
      payment_days: null,
      min_order_amount_cents: null,
      franco_amount_cents: null,
      default_discount_pct: null,
      notes: null,
      contacts: [],
    })
  })
  if (!ok || result.supplier === null) return
  saved.value = result.supplier
  emit('created', result.supplier)
}

/** Opens the full supplier screen in a new tab, so the article form is kept; follows the app's base path. */
const suppliersHref = `${import.meta.env.BASE_URL}leveranciers`
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Nieuwe leverancier"
  >
    <template v-if="saved">
      <UiAlert tone="success">
        {{ saved.name }} is toegevoegd{{ saved.code ? ` (code ${saved.code})` : '' }} en staat nu bij dit artikel. Vul hieronder het artikelnummer en de inkoopprijs in.
      </UiAlert>
      <p>
        <a
          :href="suppliersHref"
          target="_blank"
          rel="noopener"
        >Volledige leverancierskaart openen</a>
      </p>
    </template>
    <form
      v-else
      novalidate
      @submit.prevent="submit"
    >
      <UiAlert
        v-if="save.error.value && Object.keys(save.fieldErrors.value).length === 0"
        tone="error"
      >
        {{ save.error.value }}
      </UiAlert>
      <UiAlert
        v-if="duplicate"
        tone="warning"
      >
        Er bestaat al een leverancier met de naam {{ duplicate.name }}.
        <UiButton
          type="button"
          @click="useExisting"
        >
          Die leverancier kiezen
        </UiButton>
      </UiAlert>
      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Naam"
          :error="save.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="name"
            maxlength="120"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="E-mailadres bestellingen"
          :error="save.fieldError('order_email')"
        >
          <UiInput
            :id="id"
            v-model="orderEmail"
            type="email"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Land"
          :error="save.fieldError('country')"
        >
          <UiInput
            :id="id"
            v-model="country"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Valuta"
          :error="save.fieldError('currency')"
        >
          <UiInput
            :id="id"
            v-model="currency"
            maxlength="3"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <div class="quick__actions">
        <UiButton
          type="button"
          @click="close"
        >
          Annuleren
        </UiButton>
        <UiButton
          type="submit"
          variant="primary"
          :busy="save.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>
    <template
      v-if="saved"
      #actions
    >
      <UiButton
        variant="primary"
        @click="close"
      >
        Sluiten
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
.quick__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 16px;
}
</style>
