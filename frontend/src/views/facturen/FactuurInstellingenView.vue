<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchInvoiceSettings, saveInvoiceSettings, type InvoiceSettings } from '@/api/invoices'
import { QUOTE_KIND_OPTIONS, type QuoteKind } from '@/api/quote-installation'
import ChoiceSwitch from '@/components/ChoiceSwitch.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import SalesTabs from '../sales/SalesTabs.vue'
import { INVOICE_SUBTITLE, INVOICE_TABS, INVOICE_TITLE } from './invoice-tabs'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'

import BetalingsherinneringenCard from './BetalingsherinneringenCard.vue'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { inputToCents } from '@/utils/money'
import { inputToInt, UNREADABLE_NUMBER } from '@/utils/number-input'

import './invoices.css'

/**
 * Factuurinstellingen (ADR 0050): number prefix, payment term, texts of the invoice and the mail, webshop invoices,
 * revenue categories with their ledger account, and the company details printed on the invoice.
 */

const PROFILE_FIELDS: { key: string; label: string }[] = [
  { key: 'company_name', label: 'Bedrijfsnaam' },
  { key: 'address', label: 'Adres' },
  { key: 'email', label: 'E-mail' },
  { key: 'phone', label: 'Telefoon' },
  { key: 'website', label: 'Website' },
  { key: 'kvk', label: 'KvK-nummer' },
  { key: 'vat_number', label: 'Btw-nummer' },
  { key: 'iban', label: 'IBAN' },
  { key: 'bic', label: 'BIC' },
]

const loaded = ref<InvoiceSettings | null>(null)
const loadError = ref<string | null>(null)
const saved = ref(false)
const form = reactive({
  prefix: '',
  payment_days: '14',
  payment_text: '',
  footer: '',
  auto_send: false,
  mail_subject: '',
  mail_text: '',
  installation_mail_subject: '',
  installation_mail_text: '',
  web_orders: true,
  web_orders_finalize: true,
  supplement_pay_link_from_cents: '',
  web_credit_on_approval: false,
  debtor_start: '1000',
  draft_on_done: true,
})
const categories = ref<{ key: string; label: string; name: string; account: string }[]>([])
const profile = reactive<Record<string, string>>({})
const mailKind = ref<QuoteKind>('handel')
const submit = useSubmit()

const ready = computed(() => loaded.value !== null)

function fill(source: InvoiceSettings): void {
  loaded.value = source
  const settings = source.settings
  form.prefix = settings.prefix
  form.payment_days = String(settings.payment_days)
  form.payment_text = settings.payment_text
  form.footer = settings.footer
  form.auto_send = settings.auto_send
  form.mail_subject = settings.mail_subject
  form.mail_text = settings.mail_text
  form.installation_mail_subject = settings.installation_mail_subject
  form.installation_mail_text = settings.installation_mail_text
  form.web_orders = settings.web_orders
  form.web_orders_finalize = settings.web_orders_finalize
  form.supplement_pay_link_from_cents = settings.supplement_pay_link_from_cents === null ? '' : String(settings.supplement_pay_link_from_cents / 100).replace('.', ',')
  form.web_credit_on_approval = settings.web_credit_on_approval
  form.debtor_start = String(settings.debtor_start)
  form.draft_on_done = settings.draft_on_done
  categories.value = Object.entries(settings.categories).map(([key, category]) => {
    const [group = '', rate = ''] = key.split(':')
    return { key, label: `${source.groups[group] ?? group} ${rate}%`, name: category.name, account: category.account }
  })
  for (const field of PROFILE_FIELDS) profile[field.key] = source.profile[field.key] ?? ''
}

onMounted(async () => {
  try {
    fill(await fetchInvoiceSettings())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

async function save(): Promise<void> {
  saved.value = false
  const days = Number.parseInt(form.payment_days, 10)
  const debtorStart = inputToInt(form.debtor_start)
  const linkCents = inputToCents(form.supplement_pay_link_from_cents)
  if (submit.refuse({
    'settings.debtor_start': debtorStart === undefined && UNREADABLE_NUMBER,
    'settings.supplement_pay_link_from_cents': linkCents === undefined && UNREADABLE_NUMBER,
  })) return
  const ok = await submit.run(async () => {
    fill(
      await saveInvoiceSettings({
        settings: {
          ...form,
          payment_days: Number.isInteger(days) ? days : -1,
          debtor_start: debtorStart ?? 0,
          supplement_pay_link_from_cents: linkCents || null,
          categories: Object.fromEntries(categories.value.map((category) => [category.key, { name: category.name, account: category.account }])),
        },
        profile: Object.fromEntries(PROFILE_FIELDS.map((field) => [field.key, profile[field.key] === '' ? null : (profile[field.key] ?? null)])),
      }),
    )
  })
  saved.value = ok
}
</script>

<template>
  <UiPageHeader
    :title="INVOICE_TITLE"
    :subtitle="INVOICE_SUBTITLE"
  >
    <template #actions>
      <UiButton
        v-if="can('facturen.volledig')"
        variant="primary"
        :busy="submit.busy.value"
        :disabled="!ready"
        @click="save"
      >
        Opslaan
      </UiButton>
    </template>
  </UiPageHeader>

  <SalesTabs
    label="Facturen"
    current="settings"
    :items="INVOICE_TABS"
  />

  <div class="iv-stack">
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
      <UiEditArea right="facturen.volledig" note>
        <UiCard title="Nummering en betaling">
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Voorvoegsel factuurnummer"
              hint="Bijvoorbeeld F geeft F2026-0001."
              :error="submit.fieldError('settings.prefix')"
            >
              <UiInput
                :id="id"
                v-model="form.prefix"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Standaard betaaltermijn (dagen)"
              :error="submit.fieldError('settings.payment_days')"
            >
              <UiInput
                :id="id"
                v-model="form.payment_days"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Eerste debiteurnummer"
              hint="Nieuwe debiteuren krijgen het hoogste nummer plus één, maar minstens dit nummer."
              :error="submit.fieldError('settings.debtor_start')"
            >
              <UiInput
                :id="id"
                v-model="form.debtor_start"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Betaaltekst op de factuur"
              hint="Invulvelden: {dagen}, {iban}, {nummer}."
            >
              <UiTextarea
                :id="id"
                v-model="form.payment_text"
                :described-by="describedBy"
                :rows="3"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Voettekst"
            >
              <UiTextarea
                :id="id"
                v-model="form.footer"
                :described-by="describedBy"
                :rows="3"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <UiCard title="Mail">
          <label class="iv-check">
            <input
              v-model="form.auto_send"
              type="checkbox"
            >
            Factuur automatisch mailen zodra hij definitief is
          </label>
          <label class="iv-check">
            <input
              v-model="form.draft_on_done"
              type="checkbox"
            >
            Conceptfactuur klaarzetten zodra een werkorder op Gereed gaat (uren en materiaal; je controleert hem zelf)
          </label>
          <ChoiceSwitch
            v-model="mailKind"
            label="Factuurmail voor"
            :options="QUOTE_KIND_OPTIONS"
          />
          <UiFormGrid
            v-if="mailKind === 'handel'"
            :columns="2"
          >
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Onderwerp"
              :error="submit.fieldError('settings.mail_subject')"
            >
              <UiInput
                :id="id"
                v-model="form.mail_subject"
                :described-by="describedBy"
                :invalid="invalid"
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
                :rows="6"
              />
            </UiField>
          </UiFormGrid>
          <UiFormGrid
            v-else
            :columns="2"
          >
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Onderwerp"
              hint="Leeg = het onderwerp van Handel."
              :error="submit.fieldError('settings.installation_mail_subject')"
            >
              <UiInput
                :id="id"
                v-model="form.installation_mail_subject"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Tekst"
              hint="Leeg = de tekst van Handel."
            >
              <UiTextarea
                :id="id"
                v-model="form.installation_mail_text"
                :described-by="describedBy"
                :rows="6"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <UiCard title="Webshop">
          <label class="iv-check">
            <input
              v-model="form.web_orders"
              type="checkbox"
            >
            Betaalde webshopbestellingen krijgen vanzelf een factuur
          </label>
          <label class="iv-check">
            <input
              v-model="form.web_orders_finalize"
              type="checkbox"
              :disabled="!form.web_orders"
            >
            Die factuur meteen definitief en betaald maken (anders een concept)
          </label>
          <label class="iv-check">
            <input
              v-model="form.web_credit_on_approval"
              type="checkbox"
              :disabled="!form.web_orders"
            >
            Creditfactuur van een retour direct bij goedkeuren maken (anders pas bij Afronden)
          </label>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Betaallink op bijfactuur vanaf (€)"
            hint="Bijfactuur van een toegevoegd artikel op een betaalde bestelling: altijd met QR-code, een betaallink pas vanaf dit bedrag. Leeg = nooit."
            :error="submit.fieldError('settings.supplement_pay_link_from_cents')"
          >
            <UiInput
              :id="id"
              v-model="form.supplement_pay_link_from_cents"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
              :disabled="!form.web_orders"
            />
          </UiField>
        </UiCard>

        <UiCard title="Omzetcategorieën">
          <p class="iv-sub">
            Per soort en btw-tarief een naam en grootboekrekening voor de export.
          </p>
          <UiFormGrid :columns="2">
            <template
              v-for="category in categories"
              :key="category.key"
            >
              <UiField
                v-slot="{ id, describedBy }"
                :label="`${category.label}: naam`"
              >
                <UiInput
                  :id="id"
                  v-model="category.name"
                  :described-by="describedBy"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy }"
                :label="`${category.label}: grootboek`"
              >
                <UiInput
                  :id="id"
                  v-model="category.account"
                  :described-by="describedBy"
                />
              </UiField>
            </template>
          </UiFormGrid>
        </UiCard>

        <UiCard title="Bedrijfsgegevens op de factuur">
          <UiFormGrid :columns="3">
            <UiField
              v-for="field in PROFILE_FIELDS"
              :key="field.key"
              v-slot="{ id, describedBy, invalid }"
              :label="field.label"
              :error="submit.fieldError(`profile.${field.key}`)"
            >
              <UiInput
                :id="id"
                v-model="profile[field.key]"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <BetalingsherinneringenCard />
      </UiEditArea>
    </template>
  </div>
</template>
