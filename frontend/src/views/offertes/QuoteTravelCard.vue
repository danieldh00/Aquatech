<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { can } from '@/session'
import { formatCents, numberToInput } from '@/utils/money'
import { hoursToInput, numberError } from './installation-form'
import { useQuoteEditorContext } from './useQuoteEditor'

/** Travel costs of an Installatie quote, spread over the lines or as a line of their own (Melding: TAK-0364). */
const { filledLines, installation, locked, preview, quote, totals } = useQuoteEditorContext()
const { callOutLine, lookUpTravel, result, settings, travelBusy, travelMessage, typeTravel, work } = installation

const MODES = [
  { value: 'verdelen', label: 'Verdelen over alle regels' },
  { value: 'regel', label: 'Aparte regel' },
  { value: 'niet', label: 'Niet rekenen' },
] as const

const travel = computed(() => (work.mode === 'niet' ? null : (result.value?.travel ?? null)))

/** What the travel costs add to the quote, as a percentage to read. */
const percentage = computed(() => {
  const excl = totals.value?.excl_cents ?? 0
  const amount = travel.value?.amount_cents ?? 0
  return amount > 0 && excl > amount ? `${((amount / (excl - amount)) * 100).toLocaleString('nl-NL', { maximumFractionDigits: 1 })}%` : null
})

/** Per line: without travel, its share and what the customer sees. */
const shares = computed(() => {
  if (work.mode !== 'verdelen') return []
  return filledLines.value.map((line, index) => {
    const row = locked.value ? quote.value?.lines.find((saved) => saved.key === line.key) : preview.value?.lines[index]
    const share = row?.travel_share_cents ?? 0
    return { key: line.id, name: line.description, amount: row?.amount_cents ?? null, share }
  }).filter((row) => row.share !== 0)
})
</script>

<template>
  <UiCard title="Reiskosten">
    <fieldset class="qt-choices">
      <legend class="qt-sub">
        Alleen intern: de klant ziet geen aandeel of percentage.
      </legend>
      <label
        v-for="mode in MODES"
        :key="mode.value"
        class="qt-check"
      >
        <input
          v-model="work.mode"
          type="radio"
          name="reiskosten"
          :value="mode.value"
        >
        {{ mode.label }}
      </label>
    </fieldset>
    <template v-if="work.mode !== 'niet'">
      <UiAlert
        v-if="result?.km_rate_missing"
        tone="warning"
      >
        De kilometerprijs is nog niet ingevuld, dus de kilometers tellen voor € 0.
        <RouterLink
          v-if="can('instellingen.inzien')"
          :to="{ name: 'quote-settings' }"
        >
          Vul hem in bij de instellingen
        </RouterLink>
      </UiAlert>
      <UiAlert
        v-if="callOutLine"
        tone="warning"
      >
        De regel "{{ callOutLine.description }}" staat er ook nog: dan betaalt de klant de rit dubbel. Verwijder die regel.
      </UiAlert>
      <UiAlert
        v-if="travelMessage"
        tone="info"
      >
        {{ travelMessage }}
      </UiAlert>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Km per bezoek"
          :hint="`Heen en terug vanaf ${settings?.departure_address ?? 'het vertrekpunt'}`"
          :error="numberError(work.km)"
        >
          <UiInput
            :id="id"
            :model-value="work.km"
            :invalid="invalid"
            inputmode="decimal"
            :described-by="describedBy"
            @update:model-value="typeTravel('km', $event)"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Reistijd per bezoek (u)"
          hint="Heen en terug"
          :error="numberError(work.travel_hours)"
        >
          <UiInput
            :id="id"
            :model-value="work.travel_hours"
            :invalid="invalid"
            inputmode="decimal"
            :described-by="describedBy"
            @update:model-value="typeTravel('travel_hours', $event)"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Monteurs in de prijs"
          :hint="`Standaard ${settings?.default_installers ?? 1}`"
          :error="numberError(work.installers, 'whole')"
        >
          <UiInput
            :id="id"
            v-model="work.installers"
            :invalid="invalid"
            inputmode="numeric"
            :placeholder="String(settings?.default_installers ?? 1)"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Werkdagen"
          hint="Leeg = berekend"
          :error="numberError(work.days, 'whole')"
        >
          <UiInput
            :id="id"
            v-model="work.days"
            :invalid="invalid"
            inputmode="numeric"
            :placeholder="travel ? String(travel.days) : ''"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Bussen"
          hint="Leeg = berekend"
          :error="numberError(work.vans, 'whole')"
        >
          <UiInput
            :id="id"
            v-model="work.vans"
            :invalid="invalid"
            inputmode="numeric"
            :placeholder="travel ? String(travel.vans) : ''"
            :described-by="describedBy"
          />
        </UiField>
      </UiFormGrid>
      <div
        v-if="!locked"
        class="qt-actions"
      >
        <UiButton
          :busy="travelBusy"
          @click="lookUpTravel"
        >
          Afstand opzoeken
        </UiButton>
      </div>
      <dl
        v-if="travel"
        class="qt-customer"
      >
        <dt>{{ travel.days }} {{ travel.days === 1 ? 'dag' : 'dagen' }} × {{ travel.vans }} {{ travel.vans === 1 ? 'bus' : 'bussen' }} × {{ numberToInput(travel.km_hundredths) }} km × {{ formatCents(travel.km_rate_cents) }}</dt>
        <dd>{{ formatCents(travel.km_cents) }}</dd>
        <dt>{{ travel.days }} {{ travel.days === 1 ? 'dag' : 'dagen' }} × {{ travel.installers }} {{ travel.installers === 1 ? 'monteur' : 'monteurs' }} × {{ hoursToInput(travel.minutes_hundredths) || '0' }} u × {{ formatCents(travel.hour_rate_cents) }}</dt>
        <dd>{{ formatCents(travel.hours_cents) }}</dd>
        <dt class="qt-strong">
          Totaal reiskosten<template v-if="percentage">
            ({{ percentage }})
          </template>
        </dt>
        <dd class="qt-strong">
          {{ formatCents(travel.amount_cents) }}
        </dd>
      </dl>
      <details v-if="shares.length > 0">
        <summary>Aandeel per regel</summary>
        <div
          class="qt-scroll"
          data-layout-scroll-x
          tabindex="0"
          role="region"
          aria-label="Aandeel reiskosten per regel"
        >
          <table class="qt-shares">
            <thead>
              <tr>
                <th scope="col">
                  Regel
                </th>
                <th scope="col">
                  Zonder reis
                </th>
                <th scope="col">
                  Aandeel
                </th>
                <th scope="col">
                  Klant ziet
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in shares"
                :key="row.key"
              >
                <td>{{ row.name }}</td>
                <td>{{ row.amount === null ? '–' : formatCents(row.amount - row.share) }}</td>
                <td>{{ formatCents(row.share) }}</td>
                <td>{{ formatCents(row.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>
    </template>
  </UiCard>
</template>
