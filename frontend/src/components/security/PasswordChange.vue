<script setup lang="ts">
import { ref } from 'vue'

import { updatePassword } from '@/api/auth'
import UiAlert from '@/components/ui/UiAlert.vue'
import { markPasswordChanged, session } from '@/session'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'

/** Change the password. The backend enforces at least 12 characters and a data-breach check (ADR 0013). */
const { busy, error, fieldError, run } = useSubmit()
const current = ref('')
const next = ref('')
const repeat = ref('')
const saved = ref(false)

async function submit(): Promise<void> {
  saved.value = false
  const ok = await run(() =>
    updatePassword({ current_password: current.value, password: next.value, password_confirmation: repeat.value }),
  )
  current.value = ''
  next.value = ''
  repeat.value = ''
  saved.value = ok
  if (ok) markPasswordChanged()
}
</script>

<template>
  <UiCard title="Wachtwoord">
    <UiAlert
      v-if="session.user?.must_change_password"
      tone="warning"
    >
      Kies eerst een nieuw wachtwoord. Tot die tijd kun je niets anders in de app doen.
    </UiAlert>
    <form
      class="pw-form"
      novalidate
      @submit.prevent="submit"
    >
      <p
        id="new-password-hint"
        class="hint"
      >
        Minimaal 12 tekens. Wachtwoorden uit bekende datalekken worden geweigerd. Na het wijzigen word je op je andere
        toestellen uitgelogd.
      </p>
      <label for="current-password">Huidig wachtwoord</label>
      <input
        id="current-password"
        v-model="current"
        class="input"
        type="password"
        autocomplete="current-password"
        required
      >
      <p
        v-if="fieldError('current_password')"
        class="field-error"
      >
        {{ fieldError('current_password') }}
      </p>
      <label for="new-password">Nieuw wachtwoord</label>
      <input
        id="new-password"
        v-model="next"
        class="input"
        type="password"
        autocomplete="new-password"
        minlength="12"
        required
        aria-describedby="new-password-hint"
      >
      <p
        v-if="fieldError('password')"
        class="field-error"
      >
        {{ fieldError('password') }}
      </p>
      <label for="repeat-password">Herhaal nieuw wachtwoord</label>
      <input
        id="repeat-password"
        v-model="repeat"
        class="input"
        type="password"
        autocomplete="new-password"
        required
      >
      <p
        v-if="error && !fieldError('current_password') && !fieldError('password')"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <p
        v-if="saved"
        class="hint"
        role="status"
      >
        Je wachtwoord is gewijzigd.
      </p>
      <UiButton
        class="pw-submit"
        type="submit"
        variant="primary"
        :busy="busy"
      >
        Wachtwoord wijzigen
      </UiButton>
    </form>
  </UiCard>
</template>

<style scoped>
.pw-form {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.pw-form > * {
  margin: 0;
}
.pw-form label {
  margin-top: 8px;
}
.pw-submit {
  align-self: flex-start;
  margin-top: auto;
}
</style>
