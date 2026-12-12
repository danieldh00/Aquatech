<script setup lang="ts">
import { ref } from 'vue'

import { updatePassword } from '@/api/auth'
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
}
</script>

<template>
  <section
    class="card"
    aria-labelledby="password-title"
  >
    <h2 id="password-title">
      Wachtwoord wijzigen
    </h2>
    <form
      class="form"
      novalidate
      @submit.prevent="submit"
    >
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
        id="new-password-hint"
        class="hint"
      >
        Minimaal 12 tekens. Wachtwoorden uit bekende datalekken worden geweigerd.
      </p>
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
      <button
        class="btn btn-primary"
        type="submit"
        :disabled="busy"
      >
        Wachtwoord opslaan
      </button>
    </form>
  </section>
</template>

<style scoped>
h2 {
  margin: 0 0 12px;
  font-size: 1.125rem;
}

.btn-primary {
  margin-top: 8px;
  align-self: flex-start;
}
</style>
