<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchPaymentOptions, savePaymentOptions, type PaymentOptions } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Webshop > Betalen: how customers may pay. Online payment can be switched off (it still needs the Mollie key
 * and web address under Koppelingen > Mollie), on account is for everybody, business customers only or nobody, and an
 * unpaid online order holds its stock for a number of hours. A guest always pays online; ordering without an account is a
 * module (Beheer > Modules).
 */

const online = ref(true)
const onAccount = ref<PaymentOptions['on_account']>('iedereen')
const holdHours = ref('24')
const accountDays = ref('14')
const paymentReminder = ref(true)
const loading = ref(true)
const loadError = ref<string | null>(null)
const formError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

const onAccountOptions = [
  { value: 'iedereen', label: 'Voor iedereen (naast online betalen)' },
  { value: 'zakelijk', label: 'Alleen voor zakelijke klanten' },
  { value: 'nooit', label: 'Nooit (alleen online betalen)' },
]

function fill(options: PaymentOptions): void {
  online.value = options.online
  onAccount.value = options.on_account
  holdHours.value = String(options.hold_hours)
  paymentReminder.value = options.payment_reminder
  accountDays.value = String(options.account_hold_days)
}

onMounted(async () => {
  try {
    fill(await fetchPaymentOptions())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

function setOnline(event: Event): void {
  online.value = (event.target as HTMLInputElement).checked
}

function setReminder(event: Event): void {
  paymentReminder.value = (event.target as HTMLInputElement).checked
}

function setOnAccount(value: string): void {
  if (value === 'iedereen' || value === 'zakelijk' || value === 'nooit') onAccount.value = value
}

async function submit(): Promise<void> {
  notice.value = null
  formError.value = null
  const hours = Number(holdHours.value)
  if (!Number.isInteger(hours) || hours < 1 || hours > 168) {
    formError.value = 'Vasthouden is een heel aantal uren van 1 tot 168.'
    return
  }
  const days = Number(accountDays.value)
  if (!Number.isInteger(days) || days < 0 || days > 90) {
    formError.value = 'Reserveren op rekening is een heel aantal dagen van 0 tot 90.'
    return
  }
  const ok = await saving.run(async () => {
    fill(await savePaymentOptions({ online: online.value, on_account: onAccount.value, hold_hours: hours, payment_reminder: paymentReminder.value, account_hold_days: days }))
  })
  if (ok) notice.value = 'De betaalinstellingen zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="Betalen"
    subtitle="Klanten betalen online via Mollie (iDEAL, kaart en wat je in je Mollie-account aanzet), of op rekening. Een onbetaalde online bestelling houdt de voorraad vast en kan pas verzonden worden als hij betaald is. De Mollie-sleutel en het webadres van de webshop staan bij Koppelingen > Mollie."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De instellingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loading">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="formError ?? saving.error.value"
      tone="error"
    >
      {{ formError ?? saving.error.value }}
    </UiAlert>

    <form
      v-if="!loading && !loadError"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Betalen">
        <label class="toggle">
          <input
            type="checkbox"
            name="online"
            :checked="online"
            @change="setOnline"
          >
          <span class="toggle-label">Online betalen aanbieden bij het afrekenen</span>
        </label>
        <div class="grid">
          <UiField
            v-slot="{ id, describedBy }"
            label="Bestellen op rekening"
            hint="Staat online betalen uit, dan kan iedereen op rekening bestellen. Een gast betaalt altijd online."
          >
            <UiSelect
              :id="id"
              :model-value="onAccount"
              :described-by="describedBy"
              :options="onAccountOptions"
              @update:model-value="setOnAccount"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Onbetaalde bestelling vasthouden (uren)"
            hint="Na deze tijd vervalt een onbetaalde online bestelling en komt de voorraad vrij (1 tot 168)."
          >
            <UiInput
              :id="id"
              v-model="holdHours"
              :described-by="describedBy"
              inputmode="numeric"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Voorraad reserveren bij bestelling op rekening (dagen)"
            hint="Daarna komt de voorraad vrij; de bestelling blijft staan. 0 = tot verzenden of annuleren (0 tot 90). Een onbetaalde online bestelling houdt de voorraad 30 minuten vast, tot de klant naar de betaalpagina gaat."
          >
            <UiInput
              :id="id"
              v-model="accountDays"
              :described-by="describedBy"
              inputmode="numeric"
              autocomplete="off"
              name="account_hold_days"
            />
          </UiField>
        </div>
        <label class="toggle reminder">
          <input
            type="checkbox"
            name="payment_reminder"
            :checked="paymentReminder"
            @change="setReminder"
          >
          <span class="toggle-label">Eén herinnering sturen bij een niet afgeronde betaling</span>
        </label>
        <p class="hint">
          Een uur na het plaatsen krijgt de klant één mail met een link naar de bestelling, zolang de voorraad nog vastgehouden wordt.
        </p>
        <div class="actions">
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value"
          >
            Betalen opslaan
          </UiButton>
        </div>
      </UiCard>
    </form>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 16px;
  margin-top: 14px;
}

.actions {
  display: flex;
  margin-top: 14px;
}

.reminder {
  margin-top: 14px;
}

.hint {
  margin: 4px 0 0 34px;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.toggle input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.toggle-label {
  font-weight: 500;
}
</style>
