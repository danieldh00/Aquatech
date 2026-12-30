<script setup lang="ts">
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { computed } from 'vue'
import { centsToInput, formatCents } from '@/utils/money'
import { formatHours, inputToHours, numberError } from './installation-form'
import { useQuoteEditorContext } from './useQuoteEditor'

/** The hours of the job at a glance, with the rate and the correction on labour (Melding: TAK-0362). */
const { installation, lines, totals } = useQuoteEditorContext()
const { customerView, goToMissing, result, settings, work } = installation

/** Time on site and travel, for our own planning: the price does not follow it (Melding: TAK-0411, TAK-0417). */
const planning = computed(() => result.value?.planning ?? null)
const workshop = computed(() => inputToHours(work.workshop, work.workshop_stored) ?? 0)
const tooMuchWorkshop = computed(() => result.value !== null && workshop.value > result.value.expected_minutes_hundredths)

/** Typed amounts stay as they are when the labour is corrected. */
const typedAmounts = computed(() => work.correction.trim() !== '' && lines.value.some((line) => line.post !== null && line.post.amount.trim() !== ''))
</script>

<template>
  <UiCard title="Uren en arbeid">
    <div
      v-if="result"
      class="qt-margin-cards"
    >
      <div>
        <span>Normale uren</span>
        <b>{{ formatHours(result.normal_minutes_hundredths) }}</b>
      </div>
      <div>
        <span>Verwachte uren</span>
        <b>{{ formatHours(result.expected_minutes_hundredths) }}</b>
      </div>
      <template v-if="planning">
        <template v-if="workshop > 0">
          <div>
            <span>In de werkplaats</span>
            <b>{{ formatHours(workshop) }}</b>
          </div>
          <div>
            <span>Op locatie</span>
            <b>{{ formatHours(planning.onsite_minutes_hundredths) }}</b>
          </div>
        </template>
        <div>
          <span>Reistijd</span>
          <b>{{ result.travel.minutes_hundredths > 0 ? formatHours(planning.travel_minutes_hundredths) : '–' }}</b>
        </div>
        <div>
          <span>Totaal voor de planning</span>
          <b>{{ formatHours(planning.total_minutes_hundredths) }}</b>
        </div>
      </template>
      <div>
        <span>Klant betaalt excl. btw</span>
        <b>{{ formatCents(totals?.excl_cents) }}</b>
      </div>
    </div>
    <p
      v-if="planning"
      class="qt-sub"
    >
      Totaal voor de planning = {{ planning.installers > 1 ? `uren op locatie gedeeld door ${planning.installers} monteurs` : 'uren op locatie' }} + reistijd heen en terug ({{ planning.days }} {{ planning.days === 1 ? 'werkdag' : 'werkdagen' }}). Alleen intern, verandert de prijs niet.
    </p>
    <UiAlert
      v-if="tooMuchWorkshop"
      tone="warning"
    >
      De tijd in de werkplaats is meer dan de verwachte uren. Opslaan kan wel.
    </UiAlert>
    <p v-if="result && result.missing > 0">
      <button
        type="button"
        class="qt-textlink"
        @click="goToMissing"
      >
        {{ result.missing }} {{ result.missing === 1 ? 'artikel' : 'artikelen' }} zonder installatietijd
      </button>
    </p>
    <UiFormGrid :columns="3">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Uurtarief hoofdmonteur"
        hint="Alleen intern. Leeg = standaard."
        :error="numberError(work.hourly_rate)"
      >
        <UiInput
          :id="id"
          v-model="work.hourly_rate"
          :invalid="invalid"
          inputmode="decimal"
          :placeholder="centsToInput(settings?.hourly_rate_cents)"
          :described-by="describedBy"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Correctie op totaal arbeid (%)"
        hint="Verandert alleen bedragen, geen uren."
        :status="typedAmounts ? 'Posten met een aangepast bedrag veranderen niet mee.' : undefined"
        :error="numberError(work.correction, 'correction')"
      >
        <UiInput
          :id="id"
          v-model="work.correction"
          :invalid="invalid"
          placeholder="0"
          :described-by="describedBy"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Tijd in werkplaats (u)"
        hint="Deel van de verwachte uren. Alleen intern."
        :error="numberError(work.workshop)"
      >
        <UiInput
          :id="id"
          v-model="work.workshop"
          :invalid="invalid"
          inputmode="decimal"
          placeholder="0"
          :described-by="describedBy"
        />
      </UiField>
    </UiFormGrid>
    <div class="qt-actions">
      <UiButton @click="customerView = true">
        Wat de klant ziet
      </UiButton>
    </div>
  </UiCard>
</template>
