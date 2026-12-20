<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'

import { fetchCustomers, type Customer } from '@/api/klanten'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'

import type { InvoiceForm } from './invoice-form'

/** Customer fields of a draft invoice, with a search that hands the picked customer to the parent. */
defineProps<{ canSearch: boolean; fieldError: (field: string) => string | undefined }>()
const emit = defineEmits<{ pick: [customer: Customer]; clear: [] }>()
const form = defineModel<InvoiceForm>('form', { required: true })

const customerSearch = ref('')
const customerResults = ref<Customer[]>([])
let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(customerSearch, (text) => {
  clearTimeout(searchTimer)
  if (text.trim().length < 2) {
    customerResults.value = []
    return
  }
  searchTimer = setTimeout(() => {
    fetchCustomers({ search: text, perPage: 8 })
      .then((page) => {
        customerResults.value = page.data
      })
      .catch(() => {
        customerResults.value = []
      })
  }, 300)
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})

function pick(customer: Customer): void {
  customerSearch.value = ''
  customerResults.value = []
  emit('pick', customer)
}
</script>

<template>
  <UiCard title="Klant">
    <div
      v-if="canSearch"
      class="iv-stack"
    >
      <UiField
        v-slot="{ id, describedBy }"
        label="Klant zoeken"
        hint="Kies een klant om naam, adres, betaaltermijn en btw-nummer over te nemen."
      >
        <UiInput
          :id="id"
          v-model="customerSearch"
          type="search"
          :described-by="describedBy"
          placeholder="Naam, e-mail of plaats"
          autocomplete="off"
        />
      </UiField>
      <ul
        v-if="customerResults.length > 0"
        class="iv-results"
      >
        <li
          v-for="customer in customerResults"
          :key="customer.id"
        >
          <UiButton
            variant="ghost"
            @click="pick(customer)"
          >
            {{ customer.company_name ?? customer.name }}{{ customer.email ? ` · ${customer.email}` : '' }}
          </UiButton>
        </li>
      </ul>
      <p
        v-if="form.customer_id"
        class="iv-sub"
      >
        Gekoppeld aan een klant.
        <UiButton
          variant="ghost"
          @click="emit('clear')"
        >
          Ontkoppelen
        </UiButton>
      </p>
    </div>
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Naam op de factuur"
        required
        :error="fieldError('customer.name')"
      >
        <UiInput
          :id="id"
          v-model="form.name"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Ter attentie van"
      >
        <UiInput
          :id="id"
          v-model="form.contact"
          :described-by="describedBy"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Adres"
      >
        <UiTextarea
          :id="id"
          v-model="form.address"
          :described-by="describedBy"
          :rows="3"
        />
      </UiField>
      <div class="iv-stack">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="E-mail"
          :error="fieldError('customer.email')"
        >
          <UiInput
            :id="id"
            v-model="form.email"
            type="email"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Btw-nummer klant"
        >
          <UiInput
            :id="id"
            v-model="form.vat_number"
            :described-by="describedBy"
            :disabled="form.customer_id !== null"
          />
        </UiField>
      </div>
    </UiFormGrid>
  </UiCard>
</template>
