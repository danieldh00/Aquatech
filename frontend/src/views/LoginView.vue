<script setup lang="ts">
import { nextTick, onMounted, ref, useTemplateRef } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { completeTwoFactorChallenge, login, type Me } from '@/api/auth'
import { fetchSetupOpen } from '@/api/setup'
import UiAlert from '@/components/ui/UiAlert.vue'
import { useSubmit } from '@/composables/useSubmit'
import { refreshSession } from '@/session'
import { safeRedirect } from '@/utils/safe-redirect'

/** Sign-in in two steps: email (or the user name of the old app) + password, then the authenticator code (or a recovery code). */
const route = useRoute()
const router = useRouter()
const { busy, error, fieldError, run } = useSubmit()

const step = ref<'password' | 'code'>('password')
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
  try {
    if (await fetchSetupOpen()) await router.replace({ name: 'first-start' })
  } catch {
    // Not reachable or closed: stay on the sign-in page.
  }
})

/**
 * The server session exists now; load it inside `run` so a failing /api/me shows a message instead
 * of leaving a silent sign-in screen.
 */
async function finish(): Promise<void> {
  const result: { user: Me | null } = { user: null }
  const ok = await run(async () => {
    result.user = await refreshSession()
  })
  if (!ok) return
  const target = result.user?.two_factor_enabled === false ? '/beveiliging' : safeRedirect(route.query.terug)
  // The planner is its own page next to the SPA (ADR 0077): a full page load, not a route.
  if (target === '/beregening' || target.startsWith('/beregening/')) {
    window.location.assign(`/app${target}`)
    return
  }
  // The mobile app lives at /pwa/, outside the SPA (Melding: TAK-0036): also a full page load.
  if (target === '/pwa' || target.startsWith('/pwa/')) {
    window.location.assign(`/pwa${target.slice('/pwa'.length)}`)
    return
  }
  await router.replace(target)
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
      <label class="remember">
        <input
          v-model="remember"
          type="checkbox"
          aria-describedby="remember-hint"
        >
        Ingelogd blijven
      </label>
      <p
        id="remember-hint"
        class="hint"
      >
        Dit apparaat blijft 30 dagen ingelogd, ook na sluiten van de browser. Alleen op je eigen apparaat.
      </p>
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
    </form>

    <form
      v-else
      class="card form"
      novalidate
      @submit.prevent="submitCode"
    >
      <h1>Tweestapsverificatie</h1>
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

.remember {
  display: flex;
  gap: 8px;
  align-items: center;
  min-height: var(--target-min);
  margin-top: 4px;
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
