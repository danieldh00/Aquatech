<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { completeMicrosoft, startMicrosoftSignIn } from '@/api/microsoft'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { useSubmit } from '@/composables/useSubmit'
import { session } from '@/session'
import { openAfterSignIn } from '@/utils/after-sign-in'

/**
 * Return page after signing in at Microsoft (ADR 0182), for a sign-in and for linking an account in Mijn profiel. The
 * page makes the call itself, because the session cookie (SameSite=Strict) does not come along on the way back from
 * Microsoft. The code never stays in the address bar: the page replaces its address before anything else.
 */

const route = useRoute()
const router = useRouter()
const failure = ref<string | null>(null)
const again = useSubmit()

function text(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null
}

// The router guard has waited for /api/me before this page opens, so no older answer overwrites the new session cookie.
onMounted(async () => {
  const state = text(route.query.state)
  const code = text(route.query.code)
  const error = text(route.query.error)
  await router.replace({ name: 'microsoft-return' })
  if (state === null) {
    failure.value = 'Microsoft gaf geen geldige aanmelding terug. Probeer het opnieuw.'
    return
  }
  try {
    const outcome = await completeMicrosoft({ state, code, error })
    if (outcome.status === 'linked') await router.replace({ name: 'security', query: { microsoft: 'gekoppeld' } })
    else if (outcome.status === 'code') await router.replace({ name: 'login', query: { stap: 'code', ...(outcome.back === '' ? {} : { terug: outcome.back }) } })
    else await openAfterSignIn(router, outcome.back)
  } catch (caught) {
    failure.value = caught instanceof ApiError ? caught.userMessage : 'Onbekende fout'
  }
})

/** Another try that always shows the list of accounts: Microsoft otherwise picks the same account again. */
async function chooseAccount(): Promise<void> {
  await again.run(async () => {
    window.location.assign(await startMicrosoftSignIn({ remember: false, choose: true, back: '' }))
  })
}
</script>

<template>
  <div class="return">
    <div class="card">
      <h1>Inloggen met Microsoft</h1>
      <p
        v-if="failure === null"
        role="status"
      >
        Even geduld, de aanmelding wordt afgerond.
      </p>
      <template v-else>
        <UiAlert tone="error">
          {{ again.error.value ?? failure }}
        </UiAlert>
        <RouterLink
          v-if="session.user"
          class="btn btn-primary"
          :to="{ name: 'security' }"
        >
          Terug naar Mijn profiel
        </RouterLink>
        <template v-else>
          <RouterLink
            class="btn btn-primary"
            :to="{ name: 'login' }"
          >
            Inloggen met wachtwoord
          </RouterLink>
          <UiButton
            :busy="again.busy.value"
            @click="chooseAccount"
          >
            Ander Microsoft-account kiezen
          </UiButton>
        </template>
      </template>
    </div>
  </div>
</template>

<style scoped>
.return {
  display: flex;
  justify-content: center;
  padding: 72px 0;
}

.card {
  display: flex;
  flex-direction: column;
  gap: 16px;
  width: 100%;
  max-width: 400px;
  padding: 32px;
}

.card > * {
  margin: 0;
}

/* A link that looks like the button below it. */
a.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  text-decoration: none;
}
</style>
