<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { RouterLink } from 'vue-router'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Klant en adres of the work order: customer, work address and contact. */
const { addressNote, customerHits, customerId, customerSearch, findAddress, form, houseNumber, pickCustomer, postcode, routeUrl, suffix } = useWorkOrderEditorContext()
</script>

<template>
  <UiCard title="Klant en adres">
    <div class="wo-fields">
      <div class="wo-pick">
        <label for="wo-cust-search">Klant uit de klantenlijst</label>
        <UiInput
          id="wo-cust-search"
          v-model="customerSearch"
          type="search"
          autocomplete="off"
          placeholder="Zoek op naam, bedrijf, e-mail, telefoon of adres"
        />
        <ul
          v-if="customerHits.length > 0"
          class="wo-pick__list"
        >
          <li
            v-for="hit in customerHits"
            :key="hit.id"
          >
            <button
              type="button"
              @click="pickCustomer(hit)"
            >
              <b>{{ hit.name }}</b>
              <span class="wo-sub">{{ [hit.company_name, hit.address].filter(Boolean).join(' · ') }}</span>
            </button>
          </li>
        </ul>
      </div>
      <div
        v-if="customerId"
        class="wo-chosen"
      >
        <span>{{ form.customerName }} · <RouterLink :to="{ name: 'customer', params: { id: customerId } }">Klantkaart</RouterLink></span>
        <UiButton @click="customerId = null">
          Ontkoppelen
        </UiButton>
      </div>
      <p
        v-else
        class="wo-sub"
      >
        Niet gekoppeld aan een klantrecord: de naam hieronder is alleen tekst. Kies een klant om hem te koppelen; adres, e-mail en telefoon worden dan ingevuld.
      </p>
      <UiField
        v-slot="{ id: fieldId, describedBy }"
        label="Naam / bedrijf"
      >
        <UiInput
          :id="fieldId"
          v-model="form.customerName"
          :described-by="describedBy"
          autocomplete="off"
        />
      </UiField>
      <UiField
        v-slot="{ id: fieldId, describedBy }"
        label="Contactpersoon"
      >
        <UiInput
          :id="fieldId"
          v-model="form.customerContact"
          :described-by="describedBy"
          autocomplete="off"
        />
      </UiField>
      <div class="wo-row3">
        <UiField
          v-slot="{ id: fieldId }"
          label="Postcode"
        >
          <UiInput
            :id="fieldId"
            v-model="postcode"
            autocomplete="off"
            placeholder="1234 AB"
            @blur="findAddress"
          />
        </UiField>
        <UiField
          v-slot="{ id: fieldId }"
          label="Huisnr."
        >
          <UiInput
            :id="fieldId"
            v-model="houseNumber"
            autocomplete="off"
            placeholder="12"
            @blur="findAddress"
          />
        </UiField>
        <UiField
          v-slot="{ id: fieldId }"
          label="Toev."
        >
          <UiInput
            :id="fieldId"
            v-model="suffix"
            autocomplete="off"
            placeholder="A"
            @blur="findAddress"
          />
        </UiField>
      </div>
      <p class="wo-sub">
        {{ addressNote }}
      </p>
      <UiField
        v-slot="{ id: fieldId, describedBy }"
        label="Adres van de klus"
      >
        <UiTextarea
          :id="fieldId"
          v-model="form.customerAddress"
          :described-by="describedBy"
          :rows="3"
          :maxlength="400"
        />
      </UiField>
      <div class="wo-row2">
        <UiField
          v-slot="{ id: fieldId, describedBy }"
          label="Telefoon"
        >
          <UiInput
            :id="fieldId"
            v-model="form.customerPhone"
            type="tel"
            :described-by="describedBy"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id: fieldId, describedBy }"
          label="E-mail"
        >
          <UiInput
            :id="fieldId"
            v-model="form.customerEmail"
            type="email"
            :described-by="describedBy"
            autocomplete="off"
          />
        </UiField>
      </div>
      <a
        v-if="routeUrl"
        :href="routeUrl"
        target="_blank"
        rel="noopener noreferrer"
      >Route naar dit adres</a>
    </div>
  </UiCard>

</template>
