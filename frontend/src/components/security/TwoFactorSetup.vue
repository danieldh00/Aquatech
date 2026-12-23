<script setup lang="ts">
import { computed, ref } from 'vue'

import {
  confirmTwoFactor,
  enableTwoFactor,
  disableTwoFactor,
  fetchRecoveryCodes,
  fetchTwoFactorQrCode,
  isPasswordConfirmed,
  regenerateRecoveryCodes,
  secretFromOtpauthUrl,
  type TwoFactorQrCode,
} from '@/api/auth'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'

import PasswordConfirm from './PasswordConfirm.vue'
import RecoveryCodes from './RecoveryCodes.vue'

/**
 * Two-factor authentication, laid out like the old Mijn profiel: set it up (QR code, confirm with a code, save recovery
 * codes) or, when it is on, the AAN badge, the number of recovery codes left and the "Uitzetten" form (password + code).
 * New recovery codes stay available as a secondary action. A lost authenticator without recovery codes is handled by
 * the server-side emergency brake (ADR 0013).
 */
const props = defineProps<{ enabled: boolean, recoveryLeft?: number | null }>()
const emit = defineEmits<{ changed: [] }>()
const { busy, error, fieldError, run } = useSubmit()

type Step = 'idle' | 'confirm-password' | 'scan' | 'codes' | 'codes-failed'
const step = ref<Step>('idle')
const qr = ref<TwoFactorQrCode | null>(null)
const code = ref('')
const recoveryCodes = ref<string[]>([])
const offPassword = ref('')
const offCode = ref('')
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
  if (!ok) return
  await loadRecoveryCodes()
  emit('changed')
}

/** Turns 2FA off (password + code); the parent refreshes the session, after which a required role must set it up again. */
async function submitOff(): Promise<void> {
  const ok = await run(() => disableTwoFactor({ password: offPassword.value, code: offCode.value }))
  offPassword.value = ''
  offCode.value = ''
  if (ok) emit('changed')
}

function finish(): void {
  step.value = 'idle'
  recoveryCodes.value = []
}
</script>

<template>
  <UiCard title="Tweestapsverificatie">
    <template
      v-if="props.enabled"
      #actions
    >
      <span class="badge">Aan</span>
    </template>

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

    <form
      v-else-if="props.enabled"
      class="form off"
      novalidate
      @submit.prevent="submitOff"
    >
      <p
        v-if="typeof props.recoveryLeft === 'number'"
        class="hint"
      >
        Nog {{ props.recoveryLeft }} herstelcode{{ props.recoveryLeft === 1 ? '' : 's' }} over.
      </p>
      <p class="hint">
        Uitzetten kan met je wachtwoord en een code uit de app (of een herstelcode). Telefoon en herstelcodes kwijt?
        Vraag een beheerder om het uit te zetten.
      </p>
      <label for="off-password">Wachtwoord</label>
      <input
        id="off-password"
        v-model="offPassword"
        class="input"
        type="password"
        autocomplete="current-password"
        required
      >
      <label for="off-code">Code uit de app of herstelcode</label>
      <input
        id="off-code"
        v-model="offCode"
        class="input"
        autocomplete="one-time-code"
        required
      >
      <div class="actions">
        <UiButton
          type="submit"
          :busy="busy"
        >
          Uitzetten
        </UiButton>
        <UiButton
          :disabled="busy"
          @click="withConfirmedPassword(newRecoveryCodes)"
        >
          Nieuwe herstelcodes maken
        </UiButton>
      </div>
    </form>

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
      {{ fieldError('code') ?? fieldError('password') ?? error }}
    </p>
  </UiCard>
</template>

<style scoped>
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

/* AAN badge next to the title, like the old Mijn profiel. */
.badge {
  display: inline-block;
  padding: 2px 10px;
  border-radius: 999px;
  background: var(--at-green, #137a41);
  color: #fff;
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
}

.off {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.off > p,
.off > label {
  margin: 0;
}

.off > label {
  margin-top: 8px;
}

.off .actions {
  margin-top: auto;
  padding-top: 8px;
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
