<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  fetchMailStatus,
  sendTestMail,
  settingsPreload,
  testAiKey,
  updateSettings,
  type MailSource,
  type MailStatus,
  type Setting,
  type SettingsMap,
  type SettingsPatch,
} from '@/api/settings'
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
 * Beheer > Instellingen: general settings of the organisation. Only changed values are sent. A secret is never shown:
 * the field stays empty, a typed value replaces it and "Wissen" removes it.
 */

interface Field {
  key: string
  label: string
  hint?: string
}

const sections: { title: string; fields: Field[] }[] = [
  {
    title: 'Algemeen',
    fields: [
      { key: 'appPublicUrl', label: 'Openbaar adres van de app', hint: 'Basis voor klantlinks in mails en de AI-koppeling, bijv. https://hub.example.nl/app/.' },
      { key: 'debugMode', label: 'Foutopsporing', hint: 'Beheerders zien bij een fout de details in plaats van een algemene melding.' },
    ],
  },
  {
    title: 'Bewaartermijnen',
    fields: [
      { key: 'auditRetentionDays', label: 'Auditlog (dagen)' },
      { key: 'logRetentionDays', label: 'Applicatielogboek (dagen)' },
      { key: 'logErrorRetentionDays', label: 'Foutregels (dagen)', hint: 'Mislukte achtergrondtaken en opgeloste meldingen van de bewaking.' },
      { key: 'ipRetentionDays', label: 'IP-adressen (dagen)' },
    ],
  },
  {
    title: 'Webshop: online betalen',
    fields: [
      { key: 'shopPublicUrl', label: 'Webadres van de webshop', hint: 'Klanten keren na het betalen hierheen terug, bijv. https://shop.example.nl/.' },
      { key: 'mollieApiKey', label: 'API-sleutel van Mollie', hint: 'live_… of test_…; wordt versleuteld bewaard. Zonder sleutel en webadres geen online betalen.' },
    ],
  },
  {
    title: 'Webshop: offerte aanvragen',
    fields: [
      { key: 'shopQuoteRequestMinEuro', label: 'Vanaf bedrag (euro excl. btw)', hint: 'Zakelijke klanten zien de knop Offerte aanvragen vanaf dit bedrag. Aan/uit staat bij Modules.' },
    ],
  },
  {
    title: 'E-mail (Microsoft Graph)',
    fields: [
      { key: 'mailGraphTenantId', label: 'Tenant-id', hint: 'Directory (tenant) ID of domeinnaam van Microsoft Entra.' },
      { key: 'mailGraphClientId', label: 'Client-id', hint: 'Application (client) ID van de app-registratie.' },
      { key: 'mailSender', label: 'Afzender', hint: 'Het postvak waaruit de mail vertrekt, bijv. info@example.nl.' },
      { key: 'mailGraphSecret', label: 'Clientgeheim', hint: 'Wordt versleuteld bewaard. Zonder alle vier geldt de instelling van de server.' },
    ],
  },
  {
    title: 'AI',
    fields: [
      { key: 'anthropicApiKey', label: 'API-sleutel van Anthropic', hint: 'De eigen sleutel van de organisatie; wordt versleuteld bewaard.' },
      { key: 'aiEnabled', label: 'AI-functies aan' },
      { key: 'aiModel', label: 'Model', hint: 'Voor plan herkennen en inkoopdocumenten.' },
      { key: 'aiDailyLimit', label: 'AI-verzoeken per dag' },
      { key: 'aiHourlyPerIp', label: 'AI-verzoeken per uur per bezoeker' },
      { key: 'aiEurCentsPerUsd', label: 'Koers (eurocent per dollar)', hint: 'Voor de kosten in euro\'s.' },
      { key: 'relatedAiModel', label: 'Model voor Past bij' },
      { key: 'descriptionAiModel', label: 'Model voor omschrijvingen' },
      { key: 'descriptionBulkDailyItems', label: 'Omschrijvingen per dag (bulk)' },
      { key: 'relatedAiDailyItems', label: 'Past bij: artikelen per dag' },
      { key: 'planCorpus', label: 'Tekeningen bewaren om de herkenning te verbeteren', hint: 'Een goedgekeurd plan bewaart dan zijn tekening (versleuteld) en het eindplan, om de herkenning mee te meten.' },
    ],
  },
]

const settings = ref<SettingsMap>({})
/** Form values: text for text and choice fields, a number (or '') for numbers, true/false for switches. */
const form = ref<Record<string, string | number | boolean>>({})
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const mailStatus = ref<MailStatus | null>(null)
const mailSource = computed<MailSource | null>(() => mailStatus.value?.source ?? null)
const mailNotice = ref<string | null>(null)
const testing = useSubmit()

const mailSourceText: Record<MailSource, string> = {
  settings: 'De mail gaat via de gegevens hierboven.',
  environment: 'De mail gaat via de instelling op de server (hierboven is niet alles ingevuld).',
  none: 'De mail is nog niet ingesteld: er gaat geen mail uit.',
}

async function loadMailStatus(): Promise<void> {
  try {
    mailStatus.value = await fetchMailStatus()
  } catch {
    mailStatus.value = null
  }
}

/** One sentence about the automatic take-over from the old app, or nothing when it did not run. */
const importText = computed<string | null>(() => {
  const taken = mailStatus.value?.import
  if (taken === null || taken === undefined) return null
  const when = taken.at === null ? '' : ` op ${new Date(taken.at).toLocaleDateString('nl-NL')}`
  if (!taken.complete) return `De oude app had geen bruikbare Microsoft Graph-gegevens (gecontroleerd${when}); vul ze hierboven in.`
  if (taken.secret !== 'imported') return `Gegevens overgenomen uit de oude app${when}, maar zonder clientgeheim; vul het geheim hierboven in.`
  return `Overgenomen uit de oude app${when}.`
})

async function testMail(): Promise<void> {
  mailNotice.value = null
  await testing.run(async () => {
    mailNotice.value = await sendTestMail()
  })
}

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

function formValue(setting: Setting): string | number | boolean {
  if (setting.type === 'bool') return setting.value === true
  if (setting.type === 'secret') return ''
  return setting.value === null ? '' : String(setting.value)
}

function fill(map: SettingsMap): void {
  settings.value = map
  form.value = Object.fromEntries(Object.entries(map).map(([key, setting]) => [key, formValue(setting)]))
}

onMounted(async () => {
  void loadMailStatus()
  try {
    fill(await settingsPreload.take())
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    loading.value = false
  }
})

/** The sections with only the fields the server knows, each with its setting. */
const visibleSections = computed(() =>
  sections
    .map((section) => ({
      title: section.title,
      entries: section.fields.flatMap((field) => {
        const item = settings.value[field.key]
        return item === undefined ? [] : [{ field, item }]
      }),
    }))
    .filter((section) => section.entries.length > 0),
)

function text(key: string): string {
  const value = form.value[key]
  return typeof value === 'boolean' || value === undefined ? '' : String(value)
}

function setText(key: string, value: string): void {
  form.value = { ...form.value, [key]: value }
}

function setChecked(key: string, event: Event): void {
  form.value = { ...form.value, [key]: (event.target as HTMLInputElement).checked }
}

function limits(item: Setting): string | undefined {
  return item.min !== null && item.max !== null ? `Van ${String(item.min)} tot ${String(item.max)}.` : undefined
}

function hintOf(field: Field, item: Setting): string | undefined {
  const parts = [field.hint, item.type === 'int' ? limits(item) : undefined]
  if (item.type === 'secret') parts.push(item.set ? `Ingesteld${item.hint === null ? '' : ` (${item.hint})`}. Laat leeg om te houden.` : 'Nog niet ingesteld.')
  const joined = parts.filter((part) => part !== undefined).join(' ')
  return joined === '' ? undefined : joined
}

/** Only what differs from the loaded state; an empty secret field means "keep". */
function changes(): SettingsPatch {
  const patch: SettingsPatch = {}
  for (const [key, item] of Object.entries(settings.value)) {
    const value = form.value[key]
    if (value === undefined) continue
    if (item.type === 'secret') {
      if (typeof value === 'string' && value.trim() !== '') patch[key] = value.trim()
    } else if (item.type === 'bool') {
      if (value !== item.value) patch[key] = value
    } else if (item.type === 'int') {
      // A number input hands over a number (Vue casts type="number"); an emptied one gives ''.
      const number = typeof value === 'string' ? (value.trim() === '' ? Number.NaN : Number(value)) : Number(value)
      if (number !== item.value) patch[key] = Number.isInteger(number) ? number : String(value)
    } else if (value !== (item.value ?? '')) {
      patch[key] = value
    }
  }
  return patch
}

async function save(patch: SettingsPatch, done: string): Promise<void> {
  notice.value = null
  if (Object.keys(patch).length === 0) {
    notice.value = 'Er is niets gewijzigd.'
    return
  }
  const ok = await saving.run(async () => {
    fill(await updateSettings(patch))
  })
  if (ok) {
    notice.value = done
    void loadMailStatus()
  }
}

function submit(): Promise<void> {
  return save(changes(), 'De instellingen zijn opgeslagen.')
}

/** "Sleutel testen" for the AI key: a newly typed key is saved first, then the stored key is tried on the chosen model. */
async function testAi(): Promise<void> {
  const typed = text('anthropicApiKey').trim()
  if (typed !== '') {
    await save({ anthropicApiKey: typed }, 'De sleutel is opgeslagen.')
    if (saving.error.value !== null || Object.keys(saving.fieldErrors.value).length > 0) return
  }
  const result = { model: '' }
  const ok = await saving.run(async () => {
    result.model = await testAiKey()
  })
  if (ok) notice.value = `De sleutel werkt (model ${result.model}).`
}

function clearSecret(key: string): Promise<void> {
  return save({ [key]: '' }, 'De sleutel is gewist.')
}

const generalError = computed(() => (Object.keys(saving.fieldErrors.value).length > 0 ? 'Controleer de gemarkeerde velden.' : saving.error.value))
</script>

<template>
  <UiPageHeader
    title="Instellingen"
    subtitle="Algemene instellingen van de organisatie. Een wijziging geldt meteen."
  />

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De instellingen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <p
      v-if="loading"
      class="muted"
    >
      Instellingen laden…
    </p>

    <form
      v-if="!loading && !loadError"
      id="settings-form"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard
        v-for="section in visibleSections"
        :key="section.title"
        :title="section.title"
      >
        <UiFormGrid>
          <template
            v-for="{ field, item } in section.entries"
            :key="field.key"
          >
            <label
              v-if="item.type === 'bool'"
              class="toggle full"
            >
              <input
                type="checkbox"
                :name="field.key"
                :checked="form[field.key] === true"
                @change="setChecked(field.key, $event)"
              >
              <span>
                <span class="toggle-label">{{ field.label }}</span>
                <span
                  v-if="field.hint"
                  class="hint"
                >{{ field.hint }}</span>
              </span>
            </label>
            <UiField
              v-else
              v-slot="{ id, describedBy, invalid }"
              :class="{ full: item.type === 'url' || item.type === 'secret' || item.type === 'text' }"
              :label="field.label"
              :hint="hintOf(field, item)"
              :error="saving.fieldError(field.key)"
            >
              <UiSelect
                v-if="item.type === 'choice'"
                :id="id"
                :model-value="text(field.key)"
                :described-by="describedBy"
                :invalid="invalid"
                :options="item.options"
                @update:model-value="setText(field.key, $event)"
              />
              <div
                v-else-if="item.type === 'secret'"
                class="secret"
              >
                <UiInput
                  :id="id"
                  :model-value="text(field.key)"
                  type="password"
                  autocomplete="off"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :placeholder="item.set ? 'Nieuwe sleutel' : 'Sleutel'"
                  @update:model-value="setText(field.key, $event)"
                />
                <UiButton
                  v-if="item.set"
                  variant="ghost"
                  :busy="saving.busy.value"
                  @click="clearSecret(field.key)"
                >
                  Wissen
                </UiButton>
                <UiButton
                  v-if="field.key === 'anthropicApiKey'"
                  :busy="saving.busy.value"
                  @click="testAi"
                >
                  Sleutel testen
                </UiButton>
              </div>
              <UiInput
                v-else
                :id="id"
                :model-value="text(field.key)"
                :type="item.type === 'int' ? 'number' : item.type === 'text' ? 'text' : 'url'"
                :inputmode="item.type === 'int' ? 'numeric' : item.type === 'text' ? 'text' : 'url'"
                autocomplete="off"
                :described-by="describedBy"
                :invalid="invalid"
                @update:model-value="setText(field.key, $event)"
              />
            </UiField>
          </template>
        </UiFormGrid>
      </UiCard>

      <UiAlert
        v-if="generalError"
        tone="error"
      >
        {{ generalError }}
      </UiAlert>
      <div class="actions">
        <UiButton
          variant="primary"
          type="submit"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
      </div>
    </form>

    <UiCard
      v-if="!loading && !loadError"
      title="Testmail"
    >
      <div class="stack">
        <p class="muted">
          {{ mailSource === null ? 'Stuur een testmail naar je eigen adres om de mail te controleren.' : mailSourceText[mailSource] }}
          Stuur eerst een testmail voordat je gebruikers uitnodigt.
        </p>
        <p
          v-if="importText"
          class="muted"
        >
          {{ importText }}
        </p>
        <UiAlert
          v-if="mailNotice"
          tone="success"
        >
          {{ mailNotice }}
        </UiAlert>
        <UiAlert
          v-if="testing.error.value"
          tone="error"
        >
          {{ testing.error.value }}
        </UiAlert>
        <div class="actions">
          <UiButton
            :busy="testing.busy.value"
            :disabled="mailSource === 'none'"
            @click="testMail"
          >
            Testmail sturen
          </UiButton>
        </div>
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-end;
}

.secret {
  display: flex;
  gap: 8px;
  align-items: center;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  min-height: var(--target-min);
  padding: 6px 0;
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
  display: block;
  font-weight: 500;
}

.toggle .hint {
  display: block;
  font-size: 0.8125rem;
  color: var(--color-text-muted);
}
</style>
