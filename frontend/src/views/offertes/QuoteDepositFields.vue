<script setup lang="ts">
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiSelect from '@/components/ui/UiSelect.vue'

import { useQuoteEditorContext } from './useQuoteEditor'

/** The one deposit of a quote from before the payment moments; the customer sees it on the quote. */
const { amountError, depositOptions, form, saving } = useQuoteEditorContext()
</script>

<template>
  <UiFormGrid :columns="2">
    <UiField
      v-slot="{ id, describedBy }"
      label="Soort"
    >
      <UiSelect
        :id="id"
        v-model="form.deposit_type"
        :described-by="describedBy"
        :options="depositOptions"
      />
    </UiField>
    <UiField
      v-slot="{ id, describedBy, invalid }"
      :label="form.deposit_type === 'amount' ? 'Bedrag incl. btw' : 'Percentage'"
      :error="amountError(form.deposit_value, form.deposit_type) ?? saving.fieldError(`deposit.${form.deposit_type === 'amount' ? 'cents' : 'bp'}`)"
    >
      <UiInput
        :id="id"
        v-model="form.deposit_value"
        inputmode="decimal"
        :described-by="describedBy"
        :invalid="invalid"
      />
    </UiField>
  </UiFormGrid>
</template>
