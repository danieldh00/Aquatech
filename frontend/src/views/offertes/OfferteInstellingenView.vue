<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchQuoteSettings, saveQuoteSettings, VAT_RATES, type QuoteSettings } from '@/api/quotes'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { centsToInput, inputToCents } from '@/utils/money'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'

import './quotes.css'

/** Offerte-instellingen (ADR 0070): numbering, tariffs, default texts and the mail of the quote. */

const ready = ref(false)
const loadError = ref<string | null>(null)
const saved = ref(false)
const submit = useSubmit()
const vatOptions = VAT_RATES.map((rate) => ({ value: String(rate), label: `${String(rate)}%` }))

const form = reactive({
  number_prefix: '',
  valid_days: '30',
  hourly_rate: '',
  hourly_cost: '',
  min_margin: '',
  markup: '',
  vat_rate: '21',
  call_out: '',
  intro: '',
  terms: '',
  mail_subject: '',
  mail_text: '',
  deposit_invoice: true,
})

function fill(source: QuoteSettings): void {
  form.number_prefix = source.number_prefix
  form.valid_days = String(source.valid_days)
  form.hourly_rate = centsToInput(source.hourly_rate_cents)
  form.hourly_cost = centsToInput(source.hourly_cost_cents)
  form.min_margin = centsToInput(source.min_margin_bp)
  form.markup = centsToInput(source.markup_bp)
  form.vat_rate = String(source.vat_rate)
  form.call_out = centsToInput(source.call_out_cents)
  form.intro = source.intro ?? ''
  form.terms = source.terms ?? ''
  form.mail_subject = source.mail_subject ?? ''
  form.mail_text = source.mail_text ?? ''
  form.deposit_invoice = source.deposit_invoice
  ready.value = true
}

onMounted(async () => {
  try {
    fill(await fetchQuoteSettings())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** A typed amount or percentage as whole cents or basis points; an unreadable value becomes 0. */
function whole(text: string): number {
  const value = inputToCents(text)
  return typeof value === 'number' ? value : 0
}

async function save(): Promise<void> {
  saved.value = false
  const days = Number.parseInt(form.valid_days, 10)
  const ok = await submit.run(async () => {
    fill(
      await saveQuoteSettings({
        number_prefix: form.number_prefix,
        valid_days: Number.isInteger(days) ? days : -1,
        hourly_rate_cents: whole(form.hourly_rate),
        hourly_cost_cents: whole(form.hourly_cost),
        min_margin_bp: whole(form.min_margin),
        markup_bp: whole(form.markup),
        vat_rate: Number(form.vat_rate),
        call_out_cents: whole(form.call_out),
        intro: form.intro || null,
        terms: form.terms || null,
        mail_subject: form.mail_subject || null,
        mail_text: form.mail_text || null,
        deposit_invoice: form.deposit_invoice,
      }),
    )
  })
  saved.value = ok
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
        :disabled="!ready"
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

    <template v-if="ready">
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
              label="Uurtarief (excl. btw)"
              :error="submit.fieldError('hourly_rate_cents')"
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
              :error="submit.fieldError('hourly_cost_cents')"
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
              :error="submit.fieldError('call_out_cents')"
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
              :error="submit.fieldError('min_margin_bp')"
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
              :error="submit.fieldError('markup_bp')"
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

        <UiCard title="Standaardteksten">
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id, describedBy }"
              label="Inleiding"
            >
              <UiTextarea
                :id="id"
                v-model="form.intro"
                :described-by="describedBy"
                :rows="4"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Voorwaarden"
            >
              <UiTextarea
                :id="id"
                v-model="form.terms"
                :described-by="describedBy"
                :rows="4"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <UiCard title="Mail en aanbetaling">
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id, describedBy }"
              label="Onderwerp"
            >
              <UiInput
                :id="id"
                v-model="form.mail_subject"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Tekst"
            >
              <UiTextarea
                :id="id"
                v-model="form.mail_text"
                :described-by="describedBy"
                :rows="5"
              />
            </UiField>
          </UiFormGrid>
          <label class="qt-check">
            <input
              v-model="form.deposit_invoice"
              type="checkbox"
            >
            Bij akkoord vanzelf een aanbetalingsfactuur maken
          </label>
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
