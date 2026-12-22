<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchOnAccount, saveOnAccount, type OnAccount } from '@/api/on-account'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'

/**
 * Whether this customer may order on account (ADR 0173, Melding: TAK-0371): off until an administrator ticks it, with an
 * optional maximum. The payment term stays the field "Betaaltermijn (dagen)" of the customer data.
 */

const props = defineProps<{ customerId: string; disabled?: boolean }>()

const stored = ref<OnAccount | null>(null)
const allowed = ref(false)
const limit = ref('')
const loadError = ref<string | null>(null)
const limitError = ref<string | null>(null)
const saved = ref(false)
const saving = useSubmit()

function show(next: OnAccount): void {
  stored.value = next
  allowed.value = next.allowed
  limit.value = next.limit_cents === null ? '' : centsToInput(next.limit_cents)
}

onMounted(async () => {
  try {
    show(await fetchOnAccount(props.customerId))
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

async function submit(): Promise<void> {
  saved.value = false
  limitError.value = null
  const cents = limit.value.trim() === '' ? null : inputToCents(limit.value)
  if (cents === undefined) {
    limitError.value = 'Vul een bedrag in, bijvoorbeeld 2500,00, of laat het veld leeg.'
    return
  }
  saved.value = await saving.run(async () => {
    show(await saveOnAccount(props.customerId, { allowed: allowed.value, limit_cents: cents }))
  })
}
</script>

<template>
  <UiCard title="Op rekening">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <form
      v-else-if="stored"
      class="on-account"
      novalidate
      @submit.prevent="submit"
    >
      <label class="on-account-check">
        <input
          v-model="allowed"
          type="checkbox"
          name="on_account_allowed"
          :disabled="disabled"
        >
        <span>Op rekening betalen toestaan</span>
      </label>
      <UiField
        v-if="allowed"
        v-slot="{ id, describedBy, invalid }"
        label="Maximaal openstaand (EUR)"
        hint="Boven dit bedrag of met een verlopen factuur betaalt de klant vooraf. Leeg = geen maximum."
        :error="limitError ?? saving.fieldError('limit_cents')"
      >
        <UiInput
          :id="id"
          v-model="limit"
          :described-by="describedBy"
          :invalid="invalid"
          :disabled="disabled"
          inputmode="decimal"
          autocomplete="off"
        />
      </UiField>
      <p class="on-account-note">
        {{ allowed ? `Nu openstaand: ${formatCents(stored.open_cents)}.` : 'Deze klant betaalt vooraf.' }}
        <strong v-if="stored.overdue">Er is een verlopen factuur.</strong>
      </p>
      <UiAlert
        v-if="saving.error.value"
        tone="error"
      >
        {{ saving.error.value }}
      </UiAlert>
      <UiAlert
        v-else-if="saved"
        tone="success"
      >
        Opgeslagen.
      </UiAlert>
      <div>
        <UiButton
          type="submit"
          :busy="saving.busy.value"
          :disabled="disabled"
        >
          Opslaan
        </UiButton>
      </div>
    </form>
    <p v-else>
      Laden…
    </p>
  </UiCard>
</template>

<style scoped>
.on-account {
  display: grid;
  gap: 12px;
}

.on-account-check {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

.on-account-check input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.on-account-note {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}
</style>
