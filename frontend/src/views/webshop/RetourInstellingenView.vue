<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchReturnOptions, saveReturnOptions, type ReturnOptions } from '@/api/webshop-returns'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Webshop > Retouren (ADR 0173, Melding: TAK-0370): how long a consumer can request a return in the shop. A
 * business customer never can; staff enter a return on the order itself, without a period.
 */

const coolingOff = ref('14')
const receipt = ref('5')
const loading = ref(true)
const loadError = ref<string | null>(null)
const formError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

function fill(options: ReturnOptions): void {
  coolingOff.value = String(options.cooling_off_days)
  receipt.value = String(options.receipt_days)
}

onMounted(async () => {
  try {
    fill(await fetchReturnOptions())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

/** A typed whole number of days within the bounds, or null. */
function days(text: string, min: number, max: number): number | null {
  const value = /^\d+$/.test(text.trim()) ? Number(text) : Number.NaN
  return value >= min && value <= max ? value : null
}

async function submit(): Promise<void> {
  notice.value = null
  formError.value = null
  const period = days(coolingOff.value, 14, 365)
  const margin = days(receipt.value, 0, 60)
  if (period === null) {
    formError.value = 'De bedenktijd is een heel aantal dagen van 14 tot 365. Korter dan 14 dagen mag niet.'
    return
  }
  if (margin === null) {
    formError.value = 'De dagen na verzending zijn een heel aantal van 0 tot 60.'
    return
  }
  const ok = await saving.run(async () => {
    fill(await saveReturnOptions({ cooling_off_days: period, receipt_days: margin }))
  })
  if (ok) notice.value = 'De retourinstellingen zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="Retouren"
    subtitle="Particuliere klanten en gasten vragen een retour aan in de webshop, binnen de bedenktijd. Zakelijke klanten kunnen dat niet. Een medewerker voert altijd een retour in bij de bestelling, ook zakelijk en ook na de bedenktijd."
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
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Particulier">
        <div class="grid">
          <UiField
            v-slot="{ id, describedBy }"
            label="Bedenktijd na ontvangst (dagen)"
            hint="Minimaal 14, dat is het wettelijke minimum. De webshop noemt overal dit aantal."
          >
            <UiInput
              :id="id"
              v-model="coolingOff"
              name="cooling_off_days"
              :described-by="describedBy"
              inputmode="numeric"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Ontvangst onbekend: verzending plus (dagen)"
            hint="Is de ontvangstdatum niet bekend, dan begint de bedenktijd dit aantal dagen na de verzending."
          >
            <UiInput
              :id="id"
              v-model="receipt"
              name="receipt_days"
              :described-by="describedBy"
              inputmode="numeric"
              autocomplete="off"
            />
          </UiField>
        </div>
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
}

.actions {
  display: flex;
  margin-top: 14px;
}
</style>
