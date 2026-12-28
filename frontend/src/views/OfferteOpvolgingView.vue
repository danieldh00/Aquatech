<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchQuoteFollowUp, saveQuoteFollowUp, type QuoteFollowUp } from '@/api/quoteFollowUp'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Instellingen > Offerte-opvolging (ADR 0133): a sent quote without an answer gets a friendly reminder with
 * the link to the online quote after the chosen days. Never for a quote with an answer, an expired quote or a quote
 * that was only shared by link. On and off is the module Automatische opvolging.
 */

const REMINDERS = [
  { value: '1', label: 'Eén' },
  { value: '2', label: 'Twee (even lang na de eerste)' },
] as const

const loaded = ref<QuoteFollowUp | null>(null)
const loadError = ref<string | null>(null)
const saved = ref(false)
const enabled = ref(false)
const afterDays = ref('7')
const maxReminders = ref('1')
const submit = useSubmit()

const waitsFor = computed(() => {
  const settings = loaded.value
  if (settings === null || !enabled.value) return []
  const reasons: string[] = []
  if (!settings.quotes_on) reasons.push('de module Offertes staat uit (Beheer > Modules)')
  if (!settings.mail_ready) reasons.push('er is nog geen mailaccount ingesteld')
  if (!settings.address_ready) reasons.push('het openbare adres van de app is nog niet ingevuld (Beheer > Instellingen)')
  return reasons
})

function fill(source: QuoteFollowUp): void {
  loaded.value = source
  enabled.value = source.enabled
  afterDays.value = String(source.after_days)
  maxReminders.value = String(source.max_reminders)
}

onMounted(async () => {
  try {
    fill(await fetchQuoteFollowUp())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** A typed number, or -1 so the server says what is wrong. */
function whole(value: string): number {
  const parsed = Number.parseInt(value, 10)
  return Number.isInteger(parsed) ? parsed : -1
}

async function save(): Promise<void> {
  saved.value = false
  saved.value = await submit.run(async () => {
    fill(await saveQuoteFollowUp({ enabled: enabled.value, after_days: whole(afterDays.value), max_reminders: whole(maxReminders.value) }))
  })
}
</script>

<template>
  <UiPageHeader
    title="Offerte-opvolging"
    subtitle="Een vriendelijke herinnering aan klanten die niet op een gemailde offerte reageren."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De instelling kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loaded === null">
      Laden…
    </p>
    <template v-if="loaded">
      <UiAlert
        v-if="waitsFor.length > 0"
        tone="warning"
      >
        Er gaan nog geen herinneringen uit: {{ waitsFor.join('; ') }}.
      </UiAlert>
      <UiAlert
        v-if="submit.error.value"
        tone="error"
      >
        {{ submit.error.value }}
      </UiAlert>
      <UiAlert
        v-if="saved"
        tone="success"
      >
        De offerte-opvolging is opgeslagen.
      </UiAlert>

      <form
        novalidate
        @submit.prevent="save"
      >
        <UiCard title="Offerte-opvolging">
          <p class="muted">
            Heeft een klant na het mailen van een offerte niet gereageerd, dan stuurt AquaTech na het gekozen aantal dagen
            automatisch een vriendelijke herinnering met de knop naar de digitale offerte. Er komt geen herinnering voor een
            offerte met antwoord, een verlopen offerte of een offerte die alleen via een link is gedeeld. De tekst pas je aan bij
            <RouterLink :to="{ name: 'mail-layout' }">
              Huisstijl > Mail-opmaak
            </RouterLink>.
          </p>
          <UiFormGrid>
            <label class="toggle full">
              <input
                v-model="enabled"
                type="checkbox"
                name="enabled"
              >
              <span class="toggle-label">Offerte-opvolging in deze omgeving</span>
            </label>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Herinnering na (dagen zonder reactie)"
              hint="Tussen 2 en 60 dagen."
              :error="submit.fieldError('after_days')"
            >
              <UiInput
                :id="id"
                v-model="afterDays"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Aantal herinneringen per offerte"
              :error="submit.fieldError('max_reminders')"
            >
              <UiSelect
                :id="id"
                v-model="maxReminders"
                :described-by="describedBy"
                :options="REMINDERS"
              />
            </UiField>
          </UiFormGrid>
          <div class="form-actions">
            <UiButton
              type="submit"
              variant="primary"
              :busy="submit.busy.value"
            >
              Opslaan
            </UiButton>
          </div>
        </UiCard>
      </form>
    </template>
  </div>
</template>
