<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchQuoteSettings, saveQuoteSettings, VAT_RATES, type QuoteSettings } from '@/api/quotes'
import { fetchQuoteTermsFiles, type QuoteTermsFiles } from '@/api/quote-terms'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'

import { hasUnreadableHelper, newKey, numberError } from './installation-form'
import QuoteTermsFileField from './QuoteTermsFileField.vue'
import QuoteTextsCard from './QuoteTextsCard.vue'
import './quotes.css'
import { settingsForm, settingsToSend, type QuoteSettingsForm } from './settings-form'

/** Offerte-instellingen (ADR 0070): numbering, tariffs, travel, helpers, and the texts and mail
 * of each kind of quote. */

const loadError = ref<string | null>(null)
const saved = ref(false)
const submit = useSubmit()
const vatOptions = VAT_RATES.map((rate) => ({ value: String(rate), label: `${String(rate)}%` }))

const form = ref<QuoteSettingsForm | null>(null)
const termsFiles = ref<QuoteTermsFiles | null>(null)

function fill(source: QuoteSettings): void {
  form.value = settingsForm(source)
}

onMounted(async () => {
  try {
    const [settings, files] = await Promise.all([fetchQuoteSettings(), fetchQuoteTermsFiles()])
    fill(settings)
    termsFiles.value = files
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

async function save(): Promise<void> {
  const current = form.value
  if (current === null) return
  saved.value = false
  // The message is at the field.
  if ([current.hourly_rate, current.hourly_cost, current.call_out, current.min_margin, current.markup, current.km_rate, current.travel_rate, current.day_hours].some((text) => numberError(text) !== undefined)
    || hasUnreadableHelper(current.helpers)) {
    submit.error.value = 'Verbeter eerst het getal dat niet te lezen is.'
    return
  }
  saved.value = await submit.run(async () => {
    fill(await saveQuoteSettings(settingsToSend(current)))
  })
}

function addHelper(): void {
  form.value?.helpers.push({ key: newKey(), name: '', rate: '', tempo: '50', days: '' })
}
</script>

<template>
  <UiPageHeader
    title="Offerte-instellingen"
    subtitle="Nummering, tarieven, standaardteksten en mail van de offerte."
  >
    <template #actions>
      <UiButton
        v-if="can('instellingen.bewerken')"
        variant="primary"
        :busy="submit.busy.value"
        :disabled="form === null"
        @click="save"
      >
        Opslaan
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="qt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De instellingen konden niet worden geladen: {{ loadError }}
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
      Opgeslagen.
    </UiAlert>

    <template v-if="form">
      <UiEditArea right="instellingen.bewerken" note>
        <UiCard title="Nummering en geldigheid">
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Voorvoegsel offertenummer"
              :error="submit.fieldError('number_prefix')"
            >
              <UiInput
                :id="id"
                v-model="form.number_prefix"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Geldig (dagen)"
              :error="submit.fieldError('valid_days')"
            >
              <UiInput
                :id="id"
                v-model="form.valid_days"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <UiCard title="Tarieven en marge">
          <UiFormGrid :columns="3">
            <UiField
              v-if="can('gegevens.projectbedragen')"
              v-slot="{ id, describedBy, invalid }"
              label="Uurtarief hoofdmonteur (excl. btw)"
              :error="numberError(form.hourly_rate) ?? submit.fieldError('hourly_rate_cents')"
            >
              <UiInput
                :id="id"
                v-model="form.hourly_rate"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-if="can('gegevens.nacalculatie')"
              v-slot="{ id, describedBy, invalid }"
              label="Kostprijs per uur"
              :error="numberError(form.hourly_cost) ?? submit.fieldError('hourly_cost_cents')"
            >
              <UiInput
                :id="id"
                v-model="form.hourly_cost"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-if="can('gegevens.projectbedragen')"
              v-slot="{ id, describedBy, invalid }"
              label="Voorrijkosten"
              :error="numberError(form.call_out) ?? submit.fieldError('call_out_cents')"
            >
              <UiInput
                :id="id"
                v-model="form.call_out"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-if="can('gegevens.marges')"
              v-slot="{ id, describedBy, invalid }"
              label="Minimale marge (%)"
              hint="0 = geen waarschuwing"
              :error="numberError(form.min_margin) ?? submit.fieldError('min_margin_bp')"
            >
              <UiInput
                :id="id"
                v-model="form.min_margin"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-if="can('gegevens.marges')"
              v-slot="{ id, describedBy, invalid }"
              label="Opslag op materiaal (%)"
              :error="numberError(form.markup) ?? submit.fieldError('markup_bp')"
            >
              <UiInput
                :id="id"
                v-model="form.markup"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Standaard btw-tarief"
            >
              <UiSelect
                :id="id"
                v-model="form.vat_rate"
                :described-by="describedBy"
                :options="vatOptions"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <UiCard title="Reiskosten en werkdag">
          <UiFormGrid :columns="3">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Vertrekadres"
              :error="submit.fieldError('departure_address')"
            >
              <UiInput
                :id="id"
                v-model="form.departure_address"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-if="can('gegevens.projectbedragen')"
              v-slot="{ id, describedBy, invalid }"
              label="Prijs per km (excl. btw)"
              hint="Leeg = nog geen reiskosten berekenen"
              :error="numberError(form.km_rate) ?? submit.fieldError('km_rate_cents')"
            >
              <UiInput
                :id="id"
                v-model="form.km_rate"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-if="can('gegevens.projectbedragen')"
              v-slot="{ id, describedBy, invalid }"
              label="Uurtarief reistijd"
              hint="Leeg = uurtarief hoofdmonteur"
              :error="numberError(form.travel_rate) ?? submit.fieldError('travel_rate_cents')"
            >
              <UiInput
                :id="id"
                v-model="form.travel_rate"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Uren per werkdag"
              :error="numberError(form.day_hours) ?? submit.fieldError('day_hours_hundredths')"
            >
              <UiInput
                :id="id"
                v-model="form.day_hours"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Monteurs per bus"
              :error="submit.fieldError('installers_per_van')"
            >
              <UiInput
                :id="id"
                v-model="form.installers_per_van"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Standaard aantal monteurs"
              hint="Waarmee de prijs rekent"
              :error="submit.fieldError('default_installers')"
            >
              <UiInput
                :id="id"
                v-model="form.default_installers"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
          <label class="qt-check">
            <input
              v-model="form.travel_in_day"
              type="checkbox"
            >
            Reistijd valt binnen de werkdag
          </label>
          <p class="qt-sub">
            De afstand opzoeken gaat via
            <RouterLink :to="{ name: 'route-service' }">
              Koppelingen &gt; Reistijd en afstand
            </RouterLink>. De posten staan bij
            <RouterLink :to="{ name: 'installation-templates' }">
              Installatiesjablonen
            </RouterLink>.
          </p>
        </UiCard>

        <UiCard
          v-if="can('gegevens.nacalculatie')"
          title="Hulpen"
        >
          <p class="qt-sub">
            Wie er meehelpt en wat dat kost. Alleen intern: een hulp verandert de kosten en de dagen, nooit de prijs voor de klant.
          </p>
          <div
            v-for="(helper, index) in form.helpers"
            :key="helper.key"
            class="qt-crew"
          >
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Naam"
              :error="submit.fieldError(`helpers.${String(index)}.name`)"
            >
              <UiInput
                :id="id"
                v-model="helper.name"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, invalid }"
              label="Kosten per uur"
              :error="numberError(helper.rate)"
            >
              <UiInput
                :id="id"
                v-model="helper.rate"
                :invalid="invalid"
                inputmode="decimal"
              />
            </UiField>
            <UiField
              v-slot="{ id, invalid }"
              label="Tempo (%)"
              :error="numberError(helper.tempo, 'whole')"
            >
              <UiInput
                :id="id"
                v-model="helper.tempo"
                :invalid="invalid"
                inputmode="numeric"
              />
            </UiField>
            <UiButton
              class="qt-line-remove"
              variant="ghost"
              :aria-label="`${helper.name || 'Hulp'} verwijderen`"
              @click="form.helpers.splice(index, 1)"
            >
              ×
            </UiButton>
          </div>
          <UiButton @click="addHelper">
            + Hulp
          </UiButton>
        </UiCard>

        <QuoteTextsCard
          v-model="form.installation"
          title="Offerteteksten Installatie"
          mail-follows="Handel"
          :field-error="submit.fieldError"
        >
          <QuoteTermsFileField
            v-if="termsFiles"
            v-model="termsFiles"
            kind="installatie"
            :may-edit="can('instellingen.bewerken')"
          />
        </QuoteTextsCard>
        <QuoteTextsCard
          v-model="form.trade"
          title="Offerteteksten Handel"
          :field-error="(field) => submit.fieldError(`trade_${field}`)"
        >
          <QuoteTermsFileField
            v-if="termsFiles"
            v-model="termsFiles"
            kind="handel"
            :may-edit="can('instellingen.bewerken')"
          />
        </QuoteTextsCard>
        <UiCard title="Aanbetaling">
          <label class="qt-check">
            <input
              v-model="form.deposit_invoice"
              type="checkbox"
            >
            Bij akkoord vanzelf een aanbetalingsfactuur maken
          </label>
          <p>
            Dit geldt voor offertes met de oude aanbetaling. Betaalmomenten met eigen percentages stel je in bij
            <RouterLink :to="{ name: 'payment-schedules' }">
              Beheer &gt; Betaalschema's
            </RouterLink>.
          </p>
        </UiCard>
      </UiEditArea>
      <UiCard title="Bedrijfsgegevens">
        <p>
          De bedrijfsgegevens op offertes en facturen (naam, adres, KvK, btw-nummer, IBAN) zijn dezelfde en staan bij
          <RouterLink :to="{ name: 'invoice-settings' }">
            Facturen &gt; Instellingen
          </RouterLink>.
        </p>
      </UiCard>
    </template>
  </div>
</template>
