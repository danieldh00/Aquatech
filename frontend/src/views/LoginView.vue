<script setup lang="ts">
import { nextTick, onMounted, ref, useTemplateRef } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { completeTwoFactorChallenge, login } from '@/api/auth'
import { microsoftEnabled, startMicrosoftSignIn } from '@/api/microsoft'
import { fetchSetupOpen } from '@/api/setup'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import { useSubmit } from '@/composables/useSubmit'
import { openAfterSignIn } from '@/utils/after-sign-in'

/** Sign-in in two steps: email (or the user name of the old app) + password, then the authenticator code (or a recovery code). */
const route = useRoute()
const router = useRouter()
const { busy, error, fieldError, run } = useSubmit()

/** Coming from Microsoft, which asked for no second step (MicrosoftTerugView): the own code follows here. */
const fromMicrosoft = route.query.stap === 'code'
const step = ref<'password' | 'code'>(fromMicrosoft ? 'code' : 'password')
const microsoft = ref(false)
const useRecovery = ref(false)
const email = ref('')
const password = ref('')
/** Coming from the mobile app (/pwa): it is a personal phone, so "Ingelogd blijven" starts ticked (Melding: TAK-0150). */
const fromMobileApp = typeof route.query.terug === 'string' && route.query.terug.startsWith('/pwa')
const remember = ref(fromMobileApp)
const code = ref('')
const codeInput = useTemplateRef<HTMLInputElement>('codeInput')
/** Coming from the set-password screen of an invitation. */
const passwordSet = route.query.wachtwoord === 'ingesteld'

/** A fresh install has no account yet: the first-start screen takes over (closed by the server once an account exists). */
onMounted(async () => {
  void microsoftEnabled().then((enabled) => { microsoft.value = enabled }).catch(() => undefined)
  if (fromMicrosoft) {
    codeInput.value?.focus()
    // A reload starts over: the step before the code is only known to the server, and for a short time.
    await router.replace({ name: 'login', query: { ...route.query, stap: undefined } })
    return
  }
  try {
    if (await fetchSetupOpen()) await router.replace({ name: 'first-start' })
  } catch {
    // Not reachable or closed: stay on the sign-in page.
  }
})

/** The server session exists now; loading it inside `run` shows a message when /api/me fails. */
async function finish(): Promise<void> {
  await run(() => openAfterSignIn(router, route.query.terug))
}

/** Leaves for Microsoft; it returns to MicrosoftTerugView. */
async function withMicrosoft(): Promise<void> {
  const back = typeof route.query.terug === 'string' ? route.query.terug : ''
  await run(async () => {
    window.location.assign(await startMicrosoftSignIn({ remember: remember.value, choose: false, back }))
  })
}

async function submitPassword(): Promise<void> {
  const result = { needsCode: false }
  const ok = await run(async () => {
    result.needsCode = (await login(email.value, password.value, remember.value)).two_factor
  })
  password.value = ''
  if (!ok) return
  if (result.needsCode) {
    step.value = 'code'
    await nextTick()
    codeInput.value?.focus()
  } else {
    await finish()
  }
}

async function submitCode(): Promise<void> {
  const value = code.value.replace(/\s/g, '')
  const input = useRecovery.value ? { recovery_code: value } : { code: value }
  const ok = await run(() => completeTwoFactorChallenge(input))
  code.value = ''
  if (ok) await finish()
}

function toggleRecovery(): void {
  useRecovery.value = !useRecovery.value
  code.value = ''
}
</script>

<template>
  <div class="login">
    <form
      v-if="step === 'password'"
      class="card form"
      novalidate
      @submit.prevent="submitPassword"
    >
      <h1>Inloggen</h1>
      <UiAlert
        v-if="passwordSet"
        tone="success"
      >
        Je wachtwoord is ingesteld. Log nu in met je e-mailadres en het nieuwe wachtwoord.
      </UiAlert>
      <label for="email">E-mailadres of gebruikersnaam</label>
      <input
        id="email"
        v-model="email"
        class="input"
        type="text"
        autocapitalize="none"
        spellcheck="false"
        autocomplete="username"
        required
        :aria-invalid="fieldError('email') ? 'true' : undefined"
        :aria-describedby="fieldError('email') ? 'email-error' : undefined"
      >
      <p
        v-if="fieldError('email')"
        id="email-error"
        class="field-error"
      >
        {{ fieldError('email') }}
      </p>
      <label for="password">Wachtwoord</label>
      <input
        id="password"
        v-model="password"
        class="input"
        type="password"
        autocomplete="current-password"
        required
        :aria-invalid="fieldError('password') ? 'true' : undefined"
        :aria-describedby="fieldError('password') ? 'password-error' : undefined"
      >
      <p
        v-if="fieldError('password')"
        id="password-error"
        class="field-error"
      >
        {{ fieldError('password') }}
      </p>
      <UiHelp
        id="remember-hint"
        class="remember-row"
        text="Dit apparaat blijft 30 dagen ingelogd, ook na sluiten van de browser. Alleen op je eigen apparaat."
      >
        <label class="remember">
          <input
            v-model="remember"
            type="checkbox"
            aria-describedby="remember-hint"
          >
          Ingelogd blijven
        </label>
      </UiHelp>
      <p
        v-if="error && !fieldError('email') && !fieldError('password')"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <button
        class="btn btn-primary"
        type="submit"
        :disabled="busy"
      >
        Inloggen
      </button>
      <p class="hint">
        Daarna vraagt de app om de code uit je authenticator-app.
      </p>
      <template v-if="microsoft">
        <p class="or">
          of
        </p>
        <button
          class="btn btn-secondary microsoft"
          type="button"
          :disabled="busy"
          @click="withMicrosoft"
        >
          Inloggen met Microsoft
        </button>
      </template>
    </form>

    <form
      v-else
      class="card form"
      novalidate
      @submit.prevent="submitCode"
    >
      <h1>Tweestapsverificatie</h1>
      <p
        v-if="fromMicrosoft"
        class="hint"
      >
        Microsoft vroeg niet om een tweede stap. Vul daarom nog de code uit je app in.
      </p>
      <label for="code">{{ useRecovery ? 'Herstelcode' : 'Code uit je authenticator-app' }}</label>
      <input
        id="code"
        ref="codeInput"
        v-model="code"
        class="input"
        :inputmode="useRecovery ? 'text' : 'numeric'"
        :autocomplete="useRecovery ? 'off' : 'one-time-code'"
        required
      >
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ fieldError('code') ?? fieldError('recovery_code') ?? error }}
      </p>
      <button
        class="btn btn-primary"
        type="submit"
        :disabled="busy"
      >
        Bevestigen
      </button>
      <button
        class="btn-link"
        type="button"
        @click="toggleRecovery"
      >
        {{ useRecovery ? 'Code uit de app gebruiken' : 'Een herstelcode gebruiken' }}
      </button>
    </form>
  </div>
</template>

<style scoped>
.login {
  display: flex;
  justify-content: center;
  padding: 72px 0;
}

.login .card {
  width: 100%;
  max-width: 400px;
  padding: 32px;
}

h1 {
  margin-bottom: 16px;
}

.btn-primary {
  margin-top: 16px;
}

.or {
  display: flex;
  gap: 12px;
  align-items: center;
  margin: 16px 0;
  color: var(--color-text-muted);
}

.or::before,
.or::after {
  flex: 1;
  border-top: 1px solid var(--color-border);
  content: '';
}

.microsoft {
  width: 100%;
}

.remember-row {
  margin-top: 4px;
}

.remember {
  display: flex;
  gap: 8px;
  align-items: center;
  min-height: var(--target-min);
  font-weight: 400;
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.remember input {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}
</style>
