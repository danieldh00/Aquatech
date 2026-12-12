<script setup lang="ts">
import { ref } from 'vue'

import { confirmPassword } from '@/api/auth'
import { useSubmit } from '@/composables/useSubmit'

/** Asks for the current password before a sensitive change (Fortify password confirmation). */
const emit = defineEmits<{ confirmed: []; cancel: [] }>()
const { busy, error, fieldError, run } = useSubmit()
const password = ref('')

async function submit(): Promise<void> {
  const ok = await run(() => confirmPassword(password.value))
  password.value = ''
  if (ok) emit('confirmed')
}
</script>

<template>
  <form
    class="form"
    novalidate
    @submit.prevent="submit"
  >
    <label for="confirm-password">Bevestig met je wachtwoord</label>
    <input
      id="confirm-password"
      v-model="password"
      class="input"
      type="password"
      autocomplete="current-password"
      required
    >
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ fieldError('password') ?? error }}
    </p>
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
        @click="emit('cancel')"
      >
        Annuleren
      </button>
    </div>
  </form>
</template>

<style scoped>
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 8px;
}
</style>
