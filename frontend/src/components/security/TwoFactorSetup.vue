<script setup lang="ts">
import { computed, ref } from 'vue'

import {
  confirmTwoFactor,
  enableTwoFactor,
  fetchRecoveryCodes,
  fetchTwoFactorQrCode,
  isPasswordConfirmed,
  regenerateRecoveryCodes,
  secretFromOtpauthUrl,
  type TwoFactorQrCode,
} from '@/api/auth'
import { useSubmit } from '@/composables/useSubmit'

import PasswordConfirm from './PasswordConfirm.vue'
import RecoveryCodes from './RecoveryCodes.vue'

/**
 * Two-factor authentication: set it up (QR code, confirm with a code, save recovery codes) or, when it is
 * already on, make new recovery codes. Turning 2FA off is deliberately not offered: it is mandatory, and a
 * lost authenticator without recovery codes is handled by the server-side emergency brake (ADR 0013).
 */
const props = defineProps<{ enabled: boolean }>()
const emit = defineEmits<{ changed: [] }>()
const { busy, error, fieldError, run } = useSubmit()

type Step = 'idle' | 'confirm-password' | 'scan' | 'codes' | 'codes-failed'
const step = ref<Step>('idle')
const qr = ref<TwoFactorQrCode | null>(null)
const code = ref('')
const recoveryCodes = ref<string[]>([])
let afterConfirm: (() => Promise<void>) | null = null

const qrSrc = computed(() => (qr.value ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(qr.value.svg)}` : ''))
const manualKey = computed(() => (qr.value ? secretFromOtpauthUrl(qr.value.url) : null))

/** Runs `action` now if the password was confirmed recently, otherwise after the password step. */
async function withConfirmedPassword(action: () => Promise<void>): Promise<void> {
  const status = { confirmed: false }
  const ok = await run(async () => {
    status.confirmed = await isPasswordConfirmed()
  })
  if (!ok) return
  if (status.confirmed) {
    await action()
  } else {
    afterConfirm = action
    step.value = 'confirm-password'
  }
}

async function onPasswordConfirmed(): Promise<void> {
  const action = afterConfirm
  afterConfirm = null
  step.value = 'idle'
  if (action) await action()
}

async function startSetup(): Promise<void> {
  const ok = await run(async () => {
    await enableTwoFactor()
    qr.value = await fetchTwoFactorQrCode()
  })
  if (ok) step.value = 'scan'
}

async function submitCode(): Promise<void> {
  const ok = await run(() => confirmTwoFactor(code.value.replace(/\s/g, '')))
  code.value = ''
  if (!ok) return
  // 2FA is on at the server now: tell the parent right away, then fetch the codes as a separate step.
  emit('changed')
  await loadRecoveryCodes()
}

/** Shows the recovery codes; a failure offers a retry instead of sending the owner back to the scan step. */
async function loadRecoveryCodes(): Promise<void> {
  const ok = await run(async () => {
    recoveryCodes.value = await fetchRecoveryCodes()
  })
  step.value = ok ? 'codes' : 'codes-failed'
  qr.value = null // only after leaving the scan step, so it never shows an empty image
}

/** Stops halfway through the setup. 2FA stays unconfirmed, so it does not count as enabled. */
function cancelSetup(): void {
  step.value = 'idle'
  qr.value = null
  code.value = ''
}

async function newRecoveryCodes(): Promise<void> {
  const ok = await run(() => regenerateRecoveryCodes())
  if (ok) await loadRecoveryCodes()
}

function finish(): void {
  step.value = 'idle'
  recoveryCodes.value = []
}
</script>

<template>
  <section
    class="card"
    aria-labelledby="two-factor-title"
  >
    <h2 id="two-factor-title">
      Tweestapsverificatie
    </h2>

    <PasswordConfirm
      v-if="step === 'confirm-password'"
      @confirmed="onPasswordConfirmed"
      @cancel="step = 'idle'"
    />

    <div
      v-else-if="step === 'scan'"
      class="scan"
    >
      <p>Scan de QR-code met je authenticator-app en vul de code in die de app toont.</p>
      <img
        :src="qrSrc"
        alt="QR-code voor je authenticator-app"
        width="192"
        height="192"
      >
      <p
        v-if="manualKey"
        class="hint"
      >
        Kun je niet scannen? Voer deze sleutel handmatig in: <code>{{ manualKey }}</code>
      </p>
      <form
        class="form"
        novalidate
        @submit.prevent="submitCode"
      >
        <label for="setup-code">Code uit de app</label>
        <input
          id="setup-code"
          v-model="code"
          class="input"
          inputmode="numeric"
          autocomplete="one-time-code"
          required
        >
        <div class="actions">
          <button
            class="btn btn-primary"
            type="submit"
            :disabled="busy"
          >
            Bevestigen
          </button>
          <button
            class="btn btn-secondary"
            type="button"
            @click="cancelSetup"
          >
            Annuleren
          </button>
        </div>
      </form>
    </div>

    <div v-else-if="step === 'codes-failed'">
      <p>Tweestapsverificatie staat aan, maar de herstelcodes konden niet worden opgehaald.</p>
      <button
        class="btn btn-primary"
        type="button"
        :disabled="busy"
        @click="loadRecoveryCodes"
      >
        Opnieuw proberen
      </button>
    </div>

    <RecoveryCodes
      v-else-if="step === 'codes'"
      :codes="recoveryCodes"
      @done="finish"
    />

    <div v-else-if="props.enabled">
      <p>Tweestapsverificatie staat aan.</p>
      <button
        class="btn btn-secondary"
        type="button"
        :disabled="busy"
        @click="withConfirmedPassword(newRecoveryCodes)"
      >
        Nieuwe herstelcodes maken
      </button>
    </div>

    <div v-else>
      <p>Tweestapsverificatie is verplicht. Stel hem in voordat je verdergaat.</p>
      <button
        class="btn btn-primary"
        type="button"
        :disabled="busy"
        @click="withConfirmedPassword(startSetup)"
      >
        Tweestapsverificatie instellen
      </button>
    </div>

    <p
      v-if="error && step !== 'confirm-password'"
      class="form-error"
      role="alert"
    >
      {{ fieldError('code') ?? error }}
    </p>
  </section>
</template>

<style scoped>
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

h2 {
  margin: 0 0 12px;
  font-size: 1.125rem;
}

p {
  margin: 0 0 12px;
}

.scan img {
  display: block;
  margin-bottom: 12px;
  background: #ffffff;
}

.scan code {
  word-break: break-all;
}

.form .btn-primary {
  margin-top: 8px;
  align-self: flex-start;
}
</style>
