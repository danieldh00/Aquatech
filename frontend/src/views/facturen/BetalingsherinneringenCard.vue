<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchReminderSettings, saveReminderSettings, type ReminderSettings, type ReminderStep } from '@/api/invoices'
import { QUOTE_KIND_OPTIONS, type QuoteKind } from '@/api/quote-installation'
import ChoiceSwitch from '@/components/ChoiceSwitch.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Facturen > Instellingen > Betalingsherinneringen (ADR 0053): per step on/off, days past the due date, subject and
 * text, when to stop, and what the reminders still wait for (module, mail, IBAN). Saved apart from the other settings.
 */

const loaded = ref<ReminderSettings | null>(null)
const loadError = ref<string | null>(null)
const saved = ref(false)
const stopAfter = ref('90')
const steps = ref<(Omit<ReminderStep, 'days'> & { days: string })[]>([])
const kind = ref<QuoteKind>('handel')
const submit = useSubmit()

const waitsFor = computed(() => {
  const settings = loaded.value
  if (settings === null) return []
  const reasons: string[] = []
  if (!settings.module_on) reasons.push('de module Betalingsherinneringen staat uit (Beheer > Modules)')
  if (!settings.mail_ready) reasons.push('er is nog geen mailaccount ingesteld')
  if (!settings.iban_ready) reasons.push('de bedrijfsgegevens hebben nog geen IBAN')
  return reasons
})
const placeholders = computed(() => (loaded.value?.placeholders ?? []).map((name) => `{${name}}`).join(', '))

function fill(source: ReminderSettings): void {
  loaded.value = source
  stopAfter.value = String(source.stop_after_days)
  steps.value = source.steps.map((step) => ({ ...step, days: String(step.days) }))
}

onMounted(async () => {
  try {
    fill(await fetchReminderSettings())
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
    fill(
      await saveReminderSettings({
        stop_after_days: whole(stopAfter.value),
        steps: steps.value.map((step) => ({ key: step.key, enabled: step.enabled, days: whole(step.days), subject: step.subject, text: step.text, installation_subject: step.installation_subject, installation_text: step.installation_text })),
      }),
    )
  })
}
</script>

<template>
  <UiCard title="Betalingsherinneringen">
    <p class="iv-sub">
      Een factuur die na de vervaldatum nog open staat krijgt vanzelf een herinnering, daarna een aanmaning. Elke stap gaat één keer per factuur.
      Klanten met "geen herinneringen" op de klantkaart worden overgeslagen.
    </p>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De herinneringen konden niet worden geladen: {{ loadError }}
    </UiAlert>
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
        Herinneringen opgeslagen.
      </UiAlert>

      <ChoiceSwitch
        v-model="kind"
        label="Teksten voor"
        :options="QUOTE_KIND_OPTIONS"
      />
      <div
        v-for="(step, index) in steps"
        :key="step.key"
        class="iv-reminder-step"
      >
        <label class="iv-check">
          <input
            v-model="step.enabled"
            type="checkbox"
          >
          {{ step.title }}
        </label>
        <UiFormGrid :columns="2">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Dagen na de vervaldatum"
            :error="submit.fieldError(`steps.${index}.days`)"
          >
            <UiInput
              :id="id"
              v-model="step.days"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="!step.enabled"
            />
          </UiField>
          <template v-if="kind === 'handel'">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Onderwerp"
              :error="submit.fieldError(`steps.${index}.subject`)"
            >
              <UiInput
                :id="id"
                v-model="step.subject"
                :described-by="describedBy"
                :invalid="invalid"
                :disabled="!step.enabled"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Tekst"
              :hint="`Invulvelden: ${placeholders}.`"
            >
              <UiTextarea
                :id="id"
                v-model="step.text"
                :described-by="describedBy"
                :rows="6"
              />
            </UiField>
          </template>
          <template v-else>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Onderwerp"
              hint="Leeg = het onderwerp van Handel."
              :error="submit.fieldError(`steps.${index}.installation_subject`)"
            >
              <UiInput
                :id="id"
                v-model="step.installation_subject"
                :described-by="describedBy"
                :invalid="invalid"
                :disabled="!step.enabled"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Tekst"
              :hint="`Leeg = de tekst van Handel. Invulvelden: ${placeholders}.`"
            >
              <UiTextarea
                :id="id"
                v-model="step.installation_text"
                :described-by="describedBy"
                :rows="6"
              />
            </UiField>
          </template>
        </UiFormGrid>
      </div>

      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Stoppen na (dagen na de vervaldatum)"
          hint="Daarna gaat er geen automatische mail meer uit; bel of mail de klant zelf."
          :error="submit.fieldError('stop_after_days')"
        >
          <UiInput
            :id="id"
            v-model="stopAfter"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </UiFormGrid>
      <div class="iv-actions">
        <UiButton
          variant="primary"
          :busy="submit.busy.value"
          @click="save"
        >
          Herinneringen opslaan
        </UiButton>
      </div>
    </template>
  </UiCard>
</template>
