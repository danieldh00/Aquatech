<script setup lang="ts">
import { computed, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { lookupVat } from '@/api/klanten'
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
    :hint="mayManage ? 'Zakelijk geeft zakelijke prijzen (excl. btw).' : 'Alleen een beheerder wijzigt de klantgroep.'"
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
  <UiField
    v-slot="{ id, describedBy, invalid }"
    class="full"
    label="Adres"
    hint="Straat en huisnummer, postcode en plaats op aparte regels."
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

.vat-note {
  margin: 4px 0 0;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}
</style>
