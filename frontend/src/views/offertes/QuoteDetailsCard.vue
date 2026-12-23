<script setup lang="ts">
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { numberError } from './installation-form'
import { useQuoteEditorContext } from './useQuoteEditor'

/** Block Gegevens of the quote: title, dates, reference, language, layout and delivery. */
const { form, languageOptions, layoutOptions, reverseChargeAllowed, saving } = useQuoteEditorContext()
</script>

<template>
  <UiCard title="Gegevens">
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Titel"
        :error="saving.fieldError('title')"
      >
        <UiInput
          :id="id"
          v-model="form.title"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Datum"
        :error="saving.fieldError('quote_date')"
      >
        <UiInput
          :id="id"
          v-model="form.quote_date"
          type="date"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Geldig tot"
        :error="saving.fieldError('valid_until')"
      >
        <UiInput
          :id="id"
          v-model="form.valid_until"
          type="date"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Referentie"
      >
        <UiInput
          :id="id"
          v-model="form.reference"
          :described-by="describedBy"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Betaaltermijn (dagen)"
        hint="Leeg = standaard"
        :error="numberError(form.payment_days, 'whole') ?? saving.fieldError('payment_days')"
      >
        <UiInput
          :id="id"
          v-model="form.payment_days"
          inputmode="numeric"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Taal"
      >
        <UiSelect
          :id="id"
          v-model="form.language"
          :described-by="describedBy"
          :options="languageOptions"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Opmaak"
      >
        <UiSelect
          :id="id"
          v-model="form.layout"
          :described-by="describedBy"
          :options="layoutOptions"
        />
      </UiField>
    </UiFormGrid>
    <label
      v-if="reverseChargeAllowed"
      class="qt-check"
    >
      <input
        v-model="form.vat_reverse_charge"
        type="checkbox"
      >
      Btw verlegd (klant met goedgekeurd buitenlands btw-nummer)
    </label>
  </UiCard>
</template>
