<script setup lang="ts">
import { ref } from 'vue'

import { ApiError } from '@/api/errors'
import { anonymizeGuest, downloadGuestPrivacyExport } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'

/**
 * AVG for webshop guests without a customer card (TAK-0334): the orders, deliveries and invoices of one e-mail address
 * as an Excel file, or anonymised for good. Final invoices stay (fiscal retention). Only for administrators.
 */
const open = defineModel<boolean>('open', { required: true })

const email = ref('')
const confirm = ref('')
const password = ref('')
const exportError = ref<string | null>(null)
const exporting = ref(false)
const notice = ref<string | null>(null)
const erasing = useSubmit()

async function exportData(): Promise<void> {
  exporting.value = true
  exportError.value = null
  notice.value = null
  try {
    const file = await downloadGuestPrivacyExport(email.value.trim())
    saveFile(file.blob, file.filename)
  } catch (error) {
    exportError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    exporting.value = false
  }
}

async function erase(): Promise<void> {
  notice.value = null
  const ok = await erasing.run(async () => {
    await anonymizeGuest(email.value.trim(), confirm.value, password.value)
  })
  if (!ok) return
  confirm.value = ''
  password.value = ''
  notice.value = 'De gegevens van deze gast zijn geanonimiseerd. Definitieve facturen blijven bewaard.'
}
</script>

<template>
  <UiDialog
    v-model:open="open"
    title="Gastgegevens (AVG)"
  >
    <form
      id="guest-privacy-form"
      novalidate
      @submit.prevent="erase"
    >
      <p>
        Een gast die zonder klantkaart bestelde of een tekening instuurde, vindt u hier op e-mailadres. Inzage geeft de
        bestellingen, leveringen, tekeningen en facturen als Excel-bestand. Wissen anonimiseert ze; definitieve facturen
        blijven bewaard (bewaarplicht).
      </p>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="E-mailadres van de gast"
        :error="erasing.fieldError('email')"
      >
        <UiInput
          :id="id"
          v-model="email"
          type="email"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="off"
        />
      </UiField>
      <UiAlert
        v-if="exportError"
        tone="error"
      >
        {{ exportError }}
      </UiAlert>
      <UiButton
        :busy="exporting"
        :disabled="email.trim() === ''"
        @click="exportData"
      >
        Gegevens exporteren
      </UiButton>
      <UiAlert tone="warning">
        Wissen kan niet ongedaan worden gemaakt. Typ het e-mailadres opnieuw en geef uw wachtwoord.
      </UiAlert>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Typ het e-mailadres opnieuw"
        :error="erasing.fieldError('confirm')"
      >
        <UiInput
          :id="id"
          v-model="confirm"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="off"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Uw wachtwoord"
        :error="erasing.fieldError('password')"
      >
        <UiInput
          :id="id"
          v-model="password"
          type="password"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="current-password"
        />
      </UiField>
      <UiAlert
        v-if="erasing.error.value && Object.keys(erasing.fieldErrors.value).length === 0"
        tone="error"
      >
        {{ erasing.error.value }}
      </UiAlert>
      <UiAlert
        v-if="notice"
        tone="success"
        data-test="guest-erased"
      >
        {{ notice }}
      </UiAlert>
    </form>
    <template #actions>
      <UiButton @click="open = false">
        Sluiten
      </UiButton>
      <UiButton
        type="submit"
        form="guest-privacy-form"
        variant="danger"
        :busy="erasing.busy.value"
        :disabled="email.trim() === '' || confirm === '' || password === ''"
      >
        Definitief wissen
      </UiButton>
    </template>
  </UiDialog>
</template>
