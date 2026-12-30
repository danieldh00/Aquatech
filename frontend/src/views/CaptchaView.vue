<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { CAPTCHA_PROVIDERS, captchaPreload, saveCaptcha, testCaptchaSecret, type CaptchaInput, type CaptchaSetting } from '@/api/captcha'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { readNumber, UNREADABLE_NUMBER } from '@/utils/number-input'

/**
 * Beheer > Captcha en spam (ADR 0121): the invisible captcha of the public forms (drawing without an account, and the
 * shop forms the shop relays). Honeypot, fill time and limits always apply; the captcha comes on top. The secret is
 * never shown; leave it empty to keep the stored one.
 */

const UNREACHABLE = [
  { value: 'allow', label: 'Doorlaten (de andere beveiligingen blijven gelden)' },
  { value: 'block', label: 'Blokkeren tot de dienst weer werkt' },
] as const

const SECRET_CHECKS: Record<string, string> = {
  ok: 'De dienst kent de geheime sleutel.',
  invalid: 'Let op: de dienst kent deze geheime sleutel niet. Controleer de sleutel.',
  unreachable: 'De dienst was niet bereikbaar om de geheime sleutel te controleren.',
}

const form = ref<CaptchaInput | null>(null)
const minScore = ref('0,5')
const status = ref<CaptchaSetting | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const warning = ref<string | null>(null)
const saving = useSubmit()

function fill(setting: CaptchaSetting): void {
  status.value = setting
  minScore.value = setting.min_score.toFixed(1).replace('.', ',')
  form.value = {
    enabled: setting.enabled,
    provider: setting.provider,
    site_key: setting.site_key,
    min_score: setting.min_score,
    on_unreachable: setting.on_unreachable,
    secret: '',
  }
}

onMounted(async () => {
  try {
    fill(await captchaPreload.take())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

function setEnabled(event: Event): void {
  if (form.value !== null) form.value = { ...form.value, enabled: (event.target as HTMLInputElement).checked }
}

/** "Sleutel testen": a newly typed secret is saved first, then the provider is asked about the stored one. */
async function testSecret(): Promise<void> {
  const current = form.value
  if (current === null) return
  if (current.secret.trim() !== '') {
    await submit()
    if (saving.error.value !== null || Object.keys(saving.fieldErrors.value).length > 0) return
  }
  notice.value = null
  warning.value = null
  const result = { value: '' }
  const ok = await saving.run(async () => {
    result.value = await testCaptchaSecret()
  })
  if (!ok) return
  if (result.value === 'ok') notice.value = 'De dienst kent de geheime sleutel.'
  else if (result.value === 'not_set') warning.value = 'Er is nog geen geheime sleutel opgeslagen.'
  else warning.value = SECRET_CHECKS[result.value] ?? null
}

async function submit(): Promise<void> {
  const current = form.value
  if (current === null) return
  notice.value = null
  warning.value = null
  const score = readNumber(minScore.value)
  if (saving.refuse({ min_score: typeof score !== 'string' && UNREADABLE_NUMBER })) return
  const ok = await saving.run(async () => {
    const answer = await saveCaptcha({ ...current, min_score: Number(score) })
    fill(answer.captcha)
    if (answer.secret_check !== null && answer.secret_check !== 'ok') warning.value = SECRET_CHECKS[answer.secret_check] ?? null
  })
  if (ok) notice.value = 'De captcha is opgeslagen.'
}
</script>

<template>
  <UiPageHeader
    title="Captcha en spam"
    subtitle="Beveiliging van de openbare formulieren tegen robots en spam."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De instelling kon niet worden geladen: {{ loadError }}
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
      v-if="warning"
      tone="warning"
    >
      {{ warning }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <UiAlert
      v-if="status?.switched_off"
      tone="warning"
    >
      De captcha staat uit met de noodschakelaar op de server (CAPTCHA_DISABLED=1).
    </UiAlert>

    <form
      v-if="form !== null && status !== null"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Altijd aan">
        <p class="muted">
          Elk openbaar formulier (tekening indienen, registreren, wachtwoord vergeten, afrekenen als gast, offerte aanvragen,
          zakelijk account aanvragen) heeft een verborgen lokveld voor robots, een minimale invultijd en limieten per bezoeker
          en per e-mailadres. Een weigering staat in het auditlog, zonder persoonsgegevens.
        </p>
      </UiCard>

      <UiCard title="Onzichtbare captcha">
        <p>
          <UiPill :tone="status.active ? 'success' : 'neutral'">
            {{ status.active ? 'Actief' : 'Uit' }}
          </UiPill>
        </p>
        <p class="muted">
          Het script van de dienst laadt pas als een bezoeker een formulier verstuurt. Zonder actieve captcha staat er niets
          van de dienst in de pagina.
        </p>
        <UiFormGrid>
          <label class="toggle full">
            <input
              type="checkbox"
              name="enabled"
              :checked="form.enabled"
              @change="setEnabled"
            >
            <span class="toggle-label">Captcha gebruiken</span>
          </label>
          <UiField
            v-slot="{ id, describedBy }"
            label="Dienst"
            hint="Turnstile zet geen volgcookies en vraagt geen score."
            :error="saving.fieldError('provider')"
          >
            <UiSelect
              :id="id"
              v-model="form.provider"
              :described-by="describedBy"
              :options="CAPTCHA_PROVIDERS"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Sitesleutel"
            :hint="form.provider === 'turnstile' ? 'Begint met 0x.' : 'Begint met 6L, 40 tekens.'"
            :error="saving.fieldError('site_key')"
          >
            <UiInput
              :id="id"
              v-model="form.site_key"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Geheime sleutel"
            :status="status.secret_set ? 'Ingesteld. Leeg laten om hem te houden.' : 'Nog niet ingesteld.'"
            :error="saving.fieldError('secret')"
          >
            <UiInput
              :id="id"
              v-model="form.secret"
              :described-by="describedBy"
              type="password"
              autocomplete="new-password"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Minimumscore (reCAPTCHA)"
            hint="0,1 tot 0,9; 0,5 is een goede start."
            :error="saving.fieldError('min_score')"
          >
            <UiInput
              :id="id"
              v-model="minScore"
              :described-by="describedBy"
              inputmode="decimal"
              :disabled="form.provider !== 'recaptcha'"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Als de dienst niet bereikbaar is"
            class="full"
            :error="saving.fieldError('on_unreachable')"
          >
            <UiSelect
              :id="id"
              v-model="form.on_unreachable"
              :described-by="describedBy"
              :options="UNREACHABLE"
            />
          </UiField>
        </UiFormGrid>
      </UiCard>

      <div class="actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="saving.busy.value"
        >
          Opslaan
        </UiButton>
        <UiButton
          :busy="saving.busy.value"
          @click="testSecret"
        >
          Sleutel testen
        </UiButton>
      </div>
    </form>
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
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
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
  font-weight: 500;
}
</style>
