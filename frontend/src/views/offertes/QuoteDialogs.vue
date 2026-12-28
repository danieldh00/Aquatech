<script setup lang="ts">
import AddressLookupFields from '@/components/AddressLookupFields.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { TEMPLATE_NAME_MAX } from '@/api/quotes'
import { formatCents } from '@/utils/money'
import QuoteTermsWarning from './QuoteTermsWarning.vue'
import { useQuoteEditorContext } from './useQuoteEditor'

/** The dialogs of the quote screen: status, new customer, template, delete and mail. */
const { STATUS_ACTIONS, acting, confirmStatus, creatingCustomer, deleteConfirm, deleteOpen, installation, mail, mailOpen, newCustomer, newCustomerOpen, quote, remove, saveAsTemplate, saveNewCustomer, send, statusOpen, statusReason, statusTarget, templateName, templateSaveOpen, templating } = useQuoteEditorContext()
const { isInstallation, result: installationResult } = installation
</script>

<template>
  <UiDialog
    v-model:open="statusOpen"
    :title="statusTarget ? (STATUS_ACTIONS[statusTarget].label) : 'Status'"
  >
    <p v-if="statusTarget === 'akkoord'">
      Je legt een akkoord vast namens de klant. De offerte ligt daarna vast.
    </p>
    <p v-else>
      De status van de offerte wijzigt.
    </p>
    <UiField
      v-if="statusTarget === 'afgewezen' || statusTarget === 'akkoord'"
      v-slot="{ id, describedBy }"
      label="Reden of toelichting (niet verplicht)"
    >
      <UiTextarea
        :id="id"
        v-model="statusReason"
        :described-by="describedBy"
        :rows="3"
      />
    </UiField>
    <template #actions>
      <UiButton @click="statusOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="acting.busy.value"
        @click="confirmStatus"
      >
        Bevestigen
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="newCustomerOpen"
    title="Nieuwe klant"
  >
    <UiAlert
      v-if="creatingCustomer.error.value"
      tone="error"
    >
      {{ creatingCustomer.error.value }}
    </UiAlert>
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Naam"
        required
        :error="creatingCustomer.fieldError('name')"
      >
        <UiInput
          :id="id"
          v-model="newCustomer.name"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="E-mail"
        :error="creatingCustomer.fieldError('email')"
      >
        <UiInput
          :id="id"
          v-model="newCustomer.email"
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
          v-model="newCustomer.phone"
          :described-by="describedBy"
        />
      </UiField>
    </UiFormGrid>
    <AddressLookupFields
      v-model="newCustomer.address"
      label="Adres"
      :error="creatingCustomer.fieldError('address')"
    />
    <template #actions>
      <UiButton @click="newCustomerOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="creatingCustomer.busy.value"
        @click="saveNewCustomer"
      >
        Klant maken
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="templateSaveOpen"
    title="Bewaren als sjabloon"
  >
    <p class="qt-sub">
      De teksten en de ingevulde regels van deze offerte worden een sjabloon. Een sjabloon met dezelfde naam wordt vervangen.
    </p>
    <UiField
      v-slot="{ id, describedBy, invalid }"
      label="Naam van het sjabloon"
      :error="templating.fieldError('template.name')"
    >
      <UiInput
        :id="id"
        v-model="templateName"
        :described-by="describedBy"
        :invalid="invalid"
        :maxlength="TEMPLATE_NAME_MAX"
      />
    </UiField>
    <UiAlert
      v-if="templating.error.value"
      tone="error"
    >
      {{ templating.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="templateSaveOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="templating.busy.value"
        :disabled="templateName.trim() === ''"
        @click="saveAsTemplate"
      >
        Bewaren
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="deleteOpen"
    title="Offerte verwijderen?"
  >
    <p>De offerte verdwijnt uit de lijst en de link van de klant werkt niet meer. Terughalen kan via het filter "Verwijderd" in de lijst.</p>
    <UiField
      v-if="quote?.status === 'akkoord'"
      v-slot="{ id, describedBy }"
      :label="`Typ het offertenummer (${quote.number}) om te bevestigen`"
    >
      <UiInput
        :id="id"
        v-model="deleteConfirm"
        :described-by="describedBy"
      />
    </UiField>
    <template #actions>
      <UiButton @click="deleteOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="remove"
      >
        Verwijderen
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="mailOpen"
    title="Offerte versturen"
  >
    <QuoteTermsWarning />
    <UiAlert
      v-if="installationResult && isInstallation && installationResult.unplaced.count > 0"
      tone="warning"
    >
      Let op: {{ installationResult.unplaced.count }} {{ installationResult.unplaced.count === 1 ? 'regel' : 'regels' }} ter waarde van {{ formatCents(installationResult.unplaced.amount_cents) }} in "Nog in te delen" {{ installationResult.unplaced.count === 1 ? 'staat' : 'staan' }} niet op deze offerte.
    </UiAlert>
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Aan"
        :error="acting.fieldError('to')"
      >
        <UiInput
          :id="id"
          v-model="mail.to"
          type="email"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Onderwerp"
        :error="acting.fieldError('subject')"
      >
        <UiInput
          :id="id"
          v-model="mail.subject"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Tekst"
        class="full"
      >
        <UiTextarea
          :id="id"
          v-model="mail.text"
          :described-by="describedBy"
          :rows="8"
        />
      </UiField>
    </UiFormGrid>
    <template #actions>
      <UiButton @click="mailOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="acting.busy.value"
        @click="send"
      >
        Versturen
      </UiButton>
    </template>
  </UiDialog>
</template>
