<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { createOwner, fetchSetupOpen } from '@/api/setup'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * First start (public): while the server has no account yet, the person who installed it makes the owner account
 * with the setup code from the server environment (SETUP_CODE). Afterwards the sign-in page asks for the
 * mandatory two-factor setup. Once an account exists this screen is closed.
 */
const router = useRouter()
const { busy, error, fieldError, run } = useSubmit()

const checked = ref(false)
const open = ref(false)
const code = ref('')
const name = ref('')
const email = ref('')
const password = ref('')
const confirmation = ref('')

onMounted(async () => {
  try {
    open.value = await fetchSetupOpen()
  } catch {
    open.value = false
  }
  checked.value = true
  if (!open.value) await router.replace({ name: 'login' })
})

async function submit(): Promise<void> {
  const ok = await run(() =>
    createOwner({ code: code.value, name: name.value, email: email.value, password: password.value, password_confirmation: confirmation.value }),
  )
  password.value = ''
  confirmation.value = ''
  if (!ok) return
  code.value = ''
  await router.replace({ name: 'login', query: { wachtwoord: 'ingesteld' } })
}
</script>

<template>
  <div class="first-start">
    <form
      v-if="checked && open"
      class="card form"
      novalidate
      @submit.prevent="submit"
    >
      <h1>Eerste start</h1>
      <p class="hint">
        Maak het eerste account aan. De setupcode staat in de omgeving van de server (<code>SETUP_CODE</code>).
        Daarna log je in en stel je de tweestapsverificatie in.
      </p>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Setupcode"
        required
        :error="fieldError('code')"
      >
        <UiInput
          :id="id"
          v-model="code"
          type="password"
          autocomplete="off"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Naam"
        required
        :error="fieldError('name')"
      >
        <UiInput
          :id="id"
          v-model="name"
          autocomplete="name"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="E-mailadres"
        required
        :error="fieldError('email')"
      >
        <UiInput
          :id="id"
          v-model="email"
          type="email"
          autocomplete="username"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Wachtwoord"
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
        v-if="error && fieldError('code') === undefined && fieldError('password') === undefined"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <UiButton
        variant="primary"
        type="submit"
        :busy="busy"
      >
        Account aanmaken
      </UiButton>
    </form>
  </div>
</template>

<style scoped>
.first-start {
  display: flex;
  justify-content: center;
  padding: 72px 0;
}

.first-start .card {
  width: 100%;
  max-width: 420px;
  padding: 32px;
  gap: 14px;
}
</style>
