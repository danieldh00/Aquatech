<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { setPassword } from '@/api/team'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Public screen behind the link of the invitation mail (ADR 0020): the user chooses a password. The token is read
 * once from the address, removed from it at once (no history, no Referer) and kept in memory only, never stored.
 */
const route = useRoute()
const router = useRouter()
const { busy, error, fieldError, run } = useSubmit()

// Read during setup, so the first render already knows whether the link is complete (no flash of an error).
const fromLink = route.query.token
const address = route.query.email
const token = ref(typeof fromLink === 'string' ? fromLink : '')
const email = ref(typeof address === 'string' ? address : '')
const password = ref('')
const confirmation = ref('')
const linkComplete = computed(() => token.value !== '' && email.value !== '')

/** The server reports a wrong or expired link under `email`; that is not something the user can type over. */
const generalError = computed(() => fieldError('email') ?? (fieldError('password') === undefined ? error.value : null))

onMounted(() => {
  if (fromLink !== undefined || address !== undefined) {
    void router.replace({ name: 'set-password' })
  }
})

async function submit(): Promise<void> {
  const ok = await run(() =>
    setPassword({ token: token.value, email: email.value, password: password.value, password_confirmation: confirmation.value }),
  )
  password.value = ''
  confirmation.value = ''
  if (!ok) return
  token.value = ''
  await router.replace({ name: 'login', query: { wachtwoord: 'ingesteld' } })
}
</script>

<template>
  <div class="set-password">
    <form
      class="card form"
      novalidate
      @submit.prevent="submit"
    >
      <h1>Wachtwoord instellen</h1>
      <template v-if="linkComplete">
        <p class="hint">
          Kies een wachtwoord voor <strong>{{ email }}</strong>. Daarna log je in en stel je de tweestapsverificatie in.
        </p>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Nieuw wachtwoord"
          hint="Minimaal 12 tekens. Een zin van een paar woorden werkt goed."
          required
          :error="fieldError('password')"
        >
          <UiInput
            :id="id"
            v-model="password"
            type="password"
            autocomplete="new-password"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Herhaal het wachtwoord"
          required
        >
          <UiInput
            :id="id"
            v-model="confirmation"
            type="password"
            autocomplete="new-password"
            :described-by="describedBy"
          />
        </UiField>
        <UiAlert
          v-if="generalError"
          tone="error"
        >
          {{ generalError }}
        </UiAlert>
        <UiButton
          variant="primary"
          type="submit"
          :busy="busy"
        >
          Wachtwoord instellen
        </UiButton>
      </template>
      <UiAlert
        v-else
        tone="error"
      >
        Deze link is onvolledig. Open de link uit de e-mail opnieuw, of vraag de beheerder om een nieuwe uitnodiging.
      </UiAlert>
    </form>
  </div>
</template>

<style scoped>
.set-password {
  display: flex;
  justify-content: center;
  padding: 72px 0;
}

.set-password .card {
  width: 100%;
  max-width: 420px;
  padding: 32px;
  gap: 14px;
}
</style>
