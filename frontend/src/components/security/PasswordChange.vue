<script setup lang="ts">
import { ref } from 'vue'

import { updatePassword } from '@/api/auth'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiHelp from '@/components/ui/UiHelp.vue'
import { useSubmit } from '@/composables/useSubmit'

/** Change the password. The backend enforces at least 12 characters and a data-breach check (ADR 0013). */
const emit = defineEmits<{ changed: [] }>()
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
  if (ok) emit('changed')
}
</script>

<template>
  <UiCard title="Wachtwoord">
    <form
      class="pw-form"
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
      <UiHelp
        id="new-password-hint"
        text="Minimaal 12 tekens. Wachtwoorden uit bekende datalekken worden geweigerd. Na het wijzigen word je op je andere toestellen uitgelogd."
      >
        <label for="new-password">Nieuw wachtwoord</label>
      </UiHelp>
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
.pw-form label,
.pw-form .ui-help {
  margin-top: 8px;
}
.pw-form .ui-help label {
  margin-top: 0;
}
#repeat-password {
  margin-bottom: 8px;
}
.pw-submit {
  align-self: flex-start;
  margin-top: auto;
}
</style>
