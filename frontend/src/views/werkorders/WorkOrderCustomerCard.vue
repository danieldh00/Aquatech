<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { RouterLink } from 'vue-router'
import { can } from '@/session'
import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Block Klant en adres of the work order: customer, work address and contact. To read, with the form after Bewerken; a new work order starts with the form. */
const { addressNote, cancelEdit, customerHits, customerId, customerSearch, editing, findAddress, form, houseNumber, isNew, pickCustomer, postcode, routeUrl, save, saving, suffix } = useWorkOrderEditorContext()
</script>

<template>
  <UiCard
    id="klant"
    title="Klant en adres"
  >
    <template v-if="!isNew && !editing.klant">
      <div class="wo-read">
        <p>
          <strong>{{ form.customerName || 'Nog geen klant' }}</strong>
        </p>
        <p v-if="form.customerContact">
          {{ form.customerContact }}
        </p>
        <p
          v-if="form.customerAddress"
          class="wo-read__lines"
        >
          {{ form.customerAddress }}
        </p>
        <p v-if="form.customerPhone">
          <a
            class="tap-link"
            :href="`tel:${form.customerPhone.replace(/[^+\d]/g, '')}`"
          >{{ form.customerPhone }}</a>
        </p>
        <p v-if="form.customerEmail">
          <a
            class="tap-link"
            :href="`mailto:${form.customerEmail}`"
          >{{ form.customerEmail }}</a>
        </p>
      </div>
      <div class="wo-actions">
        <a
          v-if="routeUrl"
          class="wo-link-button"
          :href="routeUrl"
          target="_blank"
          rel="noopener noreferrer"
        >Route</a>
        <RouterLink
          v-if="customerId"
          class="wo-link-button"
          :to="{ name: 'customer', params: { id: customerId } }"
        >
          Klantkaart
        </RouterLink>
        <UiButton
          v-if="can('werkorders.bewerken')"
          aria-label="Klant en adres bewerken"
          @click="editing.klant = true"
        >
          Bewerken
        </UiButton>
      </div>
    </template>
    <div
      v-else
      class="wo-fields"
    >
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
        label="Werkadres"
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
      <div
        v-if="!isNew"
        class="wo-actions"
      >
        <UiButton
          variant="primary"
          :busy="saving.busy.value"
          @click="save"
        >
          Opslaan
        </UiButton>
        <UiButton
          :disabled="saving.busy.value"
          @click="cancelEdit('klant')"
        >
          Annuleren
        </UiButton>
      </div>
    </div>
  </UiCard>
</template>
