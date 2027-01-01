<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchPaymentOptions, savePaymentOptions, type PaymentOptions } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/**
 * Beheer > Koppelingen > Betalen (Mollie), tab Betalen: how customers may pay. Online payment can be switched off (it still needs the Mollie key
 * and web address of the tab Mollie), and an unpaid online order holds its stock for a number of hours. On
 * account is a choice per customer on the customer card (ADR 0173). Everyone may pay up front by bank transfer (Melding:
 * TAK-0660), as long as the bank details are filled in. Ordering without an
 * account is a module (Beheer > Modules).
 */

const online = ref(true)
const holdHours = ref('24')
const accountDays = ref('14')
const paymentReminder = ref(true)
const loading = ref(true)
const loadError = ref<string | null>(null)
const formError = ref<string | null>(null)
const notice = ref<string | null>(null)
/** False while the IBAN or the company name is missing: then the shop does not offer a bank transfer. */
const transferReady = ref(true)
const saving = useSubmit()
const { markClean } = useDirtyBlock('Betalen', () => [online.value, holdHours.value, accountDays.value, paymentReminder.value])

function fill(options: PaymentOptions): void {
  online.value = options.online
  holdHours.value = String(options.hold_hours)
  paymentReminder.value = options.payment_reminder
  accountDays.value = String(options.account_hold_days)
  markClean()
}

onMounted(async () => {
  try {
    const found = await fetchPaymentOptions()
    fill(found.payment)
    transferReady.value = found.transfer_ready ?? true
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
    fill(await savePaymentOptions({ online: online.value, hold_hours: hours, payment_reminder: paymentReminder.value, account_hold_days: days }))
  })
  if (ok) notice.value = 'De betaalinstellingen zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="Betalen"
    subtitle="Hoe klanten in de webshop mogen betalen. Een onbetaalde online bestelling houdt de voorraad vast en kan pas verzonden worden als hij betaald is."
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

    <UiAlert
      v-if="!transferReady"
      tone="warning"
    >
      Klanten kunnen nu niet kiezen voor vooraf overmaken per bank: het IBAN of de bedrijfsnaam ontbreekt. Vul ze in bij
      <RouterLink :to="{ name: 'document-layout' }">
        Beheer &gt; Documentopmaak
      </RouterLink>.
    </UiAlert>

    <form
      v-if="!loading && !loadError"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Betalen">
        <UiHelp
          v-slot="{ describedBy }"
          text="Op rekening zet een beheerder per klant aan op de klantkaart, bij Op rekening. Alle andere klanten, ook zonder account, betalen vooraf: online of per bank. Staat online betalen uit, dan kunnen zij alleen nog per bank overmaken."
        >
          <label class="toggle">
            <input
              type="checkbox"
              :aria-describedby="describedBy"
              name="online"
              :checked="online"
              @change="setOnline"
            >
            <span class="toggle-label">Online betalen aanbieden bij het afrekenen</span>
          </label>
        </UiHelp>
        <div class="grid">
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
            label="Voorraad vast zonder betaling (dagen)"
            hint="Voor bestellingen op rekening en vooraf per bank. Daarna komt de voorraad vrij; de bestelling blijft staan. 0 = tot verzenden of annuleren (0 tot 90); een webshopklant die per bank betaalt, krijgt dan 14 dagen. Een onbetaalde online bestelling houdt de voorraad 30 minuten vast, tot de klant naar de betaalpagina gaat."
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
        <UiHelp
          v-slot="{ describedBy }"
          class="reminder"
          text="Een uur na het plaatsen krijgt de klant één mail met een link naar de bestelling, zolang de voorraad nog vastgehouden wordt. Een bestelling die vooraf per bank wordt betaald krijgt na een week één herinnering met de bankgegevens."
        >
          <label class="toggle">
            <input
              type="checkbox"
              :aria-describedby="describedBy"
              name="payment_reminder"
              :checked="paymentReminder"
              @change="setReminder"
            >
            <span class="toggle-label">Eén herinnering sturen bij een niet afgeronde betaling</span>
          </label>
        </UiHelp>
        <div class="actions">
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value"
          >
            Opslaan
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
