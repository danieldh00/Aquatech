<script setup lang="ts">
import { computed } from 'vue'

import AddressLookupFields from '@/components/AddressLookupFields.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useQuoteEditorContext } from './useQuoteEditor'

/** Block Klant of the quote: search, pick or make a customer, address and VAT. */
const { canCreateCustomer, clearCustomer, customerResults, customerSearch, form, openNewCustomer, pickCustomer, reverseChargeAllowed, saving } = useQuoteEditorContext()
/** Installatie works at the address, Handel delivers to it (Melding: TAK-0398). */
const addressLabel = computed(() => form.kind === 'installatie' ? 'Werkadres' : 'Afleveradres')
</script>

<template>
  <UiCard title="Klant">
    <div class="qt-stack">
      <UiField
        v-slot="{ id, describedBy }"
        label="Klant zoeken"
        hint="Kies een klant om naam, adres, betaaltermijn en taal over te nemen."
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
        class="qt-results"
      >
        <li
          v-for="hit in customerResults"
          :key="hit.id"
        >
          <UiButton
            variant="ghost"
            @click="pickCustomer(hit)"
          >
            {{ hit.company_name ?? hit.name }}{{ hit.email ? ` · ${hit.email}` : '' }}
          </UiButton>
        </li>
      </ul>
      <div v-if="canCreateCustomer && !form.customer_id">
        <UiButton
          variant="ghost"
          @click="openNewCustomer"
        >
          + Nieuwe klant
        </UiButton>
      </div>
      <p
        v-if="form.customer_id"
        class="qt-sub"
      >
        Gekoppeld aan een klant.
        <UiButton
          variant="ghost"
          @click="clearCustomer"
        >
          Ontkoppelen
        </UiButton>
      </p>
    </div>
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Naam op de offerte"
        required
        :error="saving.fieldError('customer.name')"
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
      <AddressLookupFields
        v-model="form.address"
        label="Adres"
        :allow-manual="reverseChargeAllowed"
      />
      <div class="qt-stack">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="E-mail"
          :error="saving.fieldError('customer.email')"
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
          label="Telefoon"
        >
          <UiInput
            :id="id"
            v-model="form.phone"
            type="tel"
            :described-by="describedBy"
          />
        </UiField>
      </div>
    </UiFormGrid>
    <label class="qt-check">
      <input
        v-model="form.delivery_same"
        type="checkbox"
      >
      {{ addressLabel }} is gelijk aan het adres van de klant
    </label>
    <AddressLookupFields
      v-if="!form.delivery_same"
      v-model="form.delivery_address"
      :label="addressLabel"
      :allow-manual="reverseChargeAllowed"
      :error="saving.fieldError('delivery_address')"
    />
  </UiCard>
</template>
