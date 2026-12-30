<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { lookupAddress, lookupVat } from '@/api/klanten'
import { QUOTE_KIND_LABELS, QUOTE_KINDS } from '@/api/quote-installation'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'

import type { CustomerForm } from './customer-form'

/**
 * The fields of a customer, shared by the new-customer dialog and the customer card. The form is a plain text model:
 * the parent turns it into API input with `toCustomerInput`. Group is only editable for an administrator.
 */

const props = defineProps<{
  /** Field errors from a 422 answer, by API field name. */
  fieldError: (field: string) => string | undefined
  /** May choose the group (right `beheer`). */
  mayManage: boolean
  /** Prefix for ids, so two forms on one page never share one. */
  idPrefix: string
}>()

const form = defineModel<CustomerForm>({ required: true })

const groupOptions = [
  { value: 'particulier', label: 'Particulier' },
  { value: 'zakelijk', label: 'Zakelijk' },
]
const languageOptions = [
  { value: 'nl', label: 'Nederlands' },
  { value: 'en', label: 'Engels' },
]
const quoteKindOptions = QUOTE_KINDS.map((kind) => ({ value: kind, label: QUOTE_KIND_LABELS[kind] }))

const business = computed(() => form.value.customer_group === 'zakelijk')

// VIES lookup for the form: fills an empty company name with what VIES knows.
const vatNote = ref<string | null>(null)
const vatBusy = ref(false)

async function lookup(): Promise<void> {
  vatBusy.value = true
  vatNote.value = null
  try {
    const result = await lookupVat(form.value.vat_number)
    if (result.status === 'geldig') {
      if (form.value.company_name.trim() === '' && result.name !== null) form.value.company_name = result.name
      vatNote.value = result.name === null ? 'VIES: geldig btw-nummer.' : `VIES: geldig, op naam van ${result.name}.`
    } else if (result.status === 'ongeldig') {
      vatNote.value = 'VIES: dit btw-nummer bestaat niet.'
    } else {
      vatNote.value = 'VIES is nu niet bereikbaar. Het nummer wordt bij opslaan opnieuw gecontroleerd.'
    }
  } catch (error) {
    vatNote.value = error instanceof ApiError ? error.userMessage : 'Opzoeken mislukt.'
  } finally {
    vatBusy.value = false
  }
}

// BAG lookup: postcode + house number fill the address as the BAG writes it (the server only accepts that text).
const postcode = ref('')
const houseNumber = ref('')
const suffix = ref('')
const addressNote = ref<string | null>(null)
const addressBusy = ref(false)

async function findAddress(): Promise<void> {
  addressBusy.value = true
  addressNote.value = null
  try {
    const result = await lookupAddress(postcode.value, houseNumber.value, suffix.value)
    if (result.found && result.text !== undefined) {
      form.value.address = result.text
      addressNote.value = 'Adres ingevuld uit het BAG.'
    } else {
      addressNote.value = result.message ?? 'Dit adres staat niet in het BAG.'
    }
  } catch (error) {
    addressNote.value = error instanceof ApiError ? error.userMessage : 'Opzoeken mislukt.'
  } finally {
    addressBusy.value = false
  }
}

const addressNoteId = computed(() => `${props.idPrefix}-address-note`)
const vatId = computed(() => `${props.idPrefix}-vat-note`)
</script>

<template>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="Naam"
    required
    :error="fieldError('name')"
  >
    <UiInput
      :id="id"
      v-model="form.name"
      :described-by="describedBy"
      :invalid="invalid"
      autocomplete="off"
    />
  </UiField>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="Klantgroep"
    hint="Zakelijk geeft zakelijke prijzen (excl. btw)."
    :status="mayManage ? undefined : 'Alleen een beheerder wijzigt de klantgroep.'"
    :error="fieldError('customer_group')"
  >
    <UiSelect
      :id="id"
      :model-value="form.customer_group"
      :described-by="describedBy"
      :invalid="invalid"
      :disabled="!mayManage"
      :options="groupOptions"
      @update:model-value="form.customer_group = $event === 'zakelijk' ? 'zakelijk' : 'particulier'"
    />
  </UiField>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="E-mailadres"
    :error="fieldError('email')"
  >
    <UiInput
      :id="id"
      v-model="form.email"
      type="email"
      :described-by="describedBy"
      :invalid="invalid"
      autocomplete="off"
    />
  </UiField>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="Telefoon"
    :error="fieldError('phone')"
  >
    <UiInput
      :id="id"
      v-model="form.phone"
      type="tel"
      inputmode="tel"
      :described-by="describedBy"
      :invalid="invalid"
      autocomplete="off"
    />
  </UiField>
  <div class="full address-row">
    <UiField
      v-slot="{ id, describedBy }"
      label="Postcode"
    >
      <UiInput
        :id="id"
        v-model="postcode"
        :described-by="describedBy"
        autocomplete="off"
        placeholder="8071 AB"
      />
    </UiField>
    <UiField
      v-slot="{ id, describedBy }"
      label="Huisnummer"
    >
      <UiInput
        :id="id"
        v-model="houseNumber"
        inputmode="numeric"
        :described-by="describedBy"
        autocomplete="off"
      />
    </UiField>
    <UiField
      v-slot="{ id, describedBy }"
      label="Toevoeging"
    >
      <UiInput
        :id="id"
        v-model="suffix"
        :described-by="describedBy"
        autocomplete="off"
      />
    </UiField>
    <UiButton
      :busy="addressBusy"
      :disabled="postcode.trim() === '' || houseNumber.trim() === ''"
      :aria-describedby="addressNoteId"
      @click="findAddress"
    >
      Adres zoeken
    </UiButton>
  </div>
  <p
    :id="addressNoteId"
    class="full address-note"
    role="status"
  >
    {{ addressNote ?? '' }}
  </p>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    class="full"
    label="Adres"
    hint="Wordt gecontroleerd bij het BAG en zo bewaard als het BAG het schrijft. Alleen een zakelijke klant met een geldig buitenlands btw-nummer mag een buitenlands adres typen."

    :error="fieldError('address')"
  >
    <UiTextarea
      :id="id"
      v-model="form.address"
      :rows="3"
      :maxlength="400"
      :described-by="describedBy"
      :invalid="invalid"
    />
  </UiField>
  <UiField
    v-if="business"
    v-slot="{ id, describedBy, invalid }"
    label="Bedrijfsnaam"
    required
    :error="fieldError('company_name')"
  >
    <UiInput
      :id="id"
      v-model="form.company_name"
      :described-by="describedBy"
      :invalid="invalid"
      autocomplete="off"
    />
  </UiField>
  <UiField
    v-if="business"
    v-slot="{ id, describedBy, invalid }"
    label="KvK-nummer"
    hint="8 cijfers, mag leeg blijven."
    :error="fieldError('kvk_number')"
  >
    <UiInput
      :id="id"
      v-model="form.kvk_number"
      inputmode="numeric"
      :described-by="describedBy"
      :invalid="invalid"
      autocomplete="off"
    />
  </UiField>
  <UiField
    v-if="business"
    v-slot="{ id, describedBy, invalid }"
    class="full"
    label="Btw-nummer"
    hint="Bijvoorbeeld NL123456789B01. Wordt bij opslaan bij VIES gecontroleerd."
    :error="fieldError('vat_number')"
  >
    <div class="vat-row">
      <UiInput
        :id="id"
        v-model="form.vat_number"
        :described-by="vatNote ? `${describedBy ?? ''} ${vatId}`.trim() : describedBy"
        :invalid="invalid"
        autocomplete="off"
      />
      <UiButton
        :busy="vatBusy"
        :disabled="form.vat_number.trim() === ''"
        @click="lookup"
      >
        Opzoeken bij VIES
      </UiButton>
    </div>
    <p
      v-if="vatNote"
      :id="vatId"
      class="vat-note"
      role="status"
    >
      {{ vatNote }}
    </p>
  </UiField>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="Betaaltermijn (dagen)"
    hint="Leeg = de standaardtermijn van de facturen."
    :error="fieldError('payment_days')"
  >
    <UiInput
      :id="id"
      v-model="form.payment_days"
      inputmode="numeric"
      :described-by="describedBy"
      :invalid="invalid"
      autocomplete="off"
    />
  </UiField>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="Documenttaal"
    hint="Taal van offertes en facturen."
    :error="fieldError('document_language')"
  >
    <UiSelect
      :id="id"
      :model-value="form.document_language"
      :described-by="describedBy"
      :invalid="invalid"
      :options="languageOptions"
      @update:model-value="form.document_language = $event === 'en' ? 'en' : 'nl'"
    />
  </UiField>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    label="Standaard soort offerte"
    hint="Waarmee een nieuwe offerte begint. Een aanvraag uit de webshop is altijd Handel."
    :error="fieldError('quote_kind')"
  >
    <UiSelect
      :id="id"
      :model-value="form.quote_kind"
      :described-by="describedBy"
      :invalid="invalid"
      :options="quoteKindOptions"
      @update:model-value="form.quote_kind = $event === 'installatie' ? 'installatie' : 'handel'"
    />
  </UiField>
</template>

<style scoped>
.vat-row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.vat-row > :first-child {
  flex: 1 1 200px;
}

.address-row {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr)) auto;
  gap: 8px;
  align-items: end;
}

.address-note {
  margin: 0;
  min-height: 1.25rem;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

@media (max-width: 600px) {
  .address-row {
    grid-template-columns: 1fr 1fr;
  }
}

.vat-note {
  margin: 4px 0 0;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}
</style>
