<script setup lang="ts">
import { computed } from 'vue'

import OtherSessions from '@/components/security/OtherSessions.vue'
import PasswordChange from '@/components/security/PasswordChange.vue'
import TwoFactorSetup from '@/components/security/TwoFactorSetup.vue'
import { useSubmit } from '@/composables/useSubmit'
import { refreshSession, session } from '@/session'

/** Account security: mandatory two-factor authentication, password change and signing out elsewhere. */
const twoFactorEnabled = computed(() => session.user?.two_factor_enabled === true)
const { error, run } = useSubmit()

/** After a 2FA change the session must reflect it, otherwise the guard keeps the owner here. */
async function onChanged(): Promise<void> {
  await run(async () => {
    await refreshSession()
  })
}
</script>

<template>
  <h1>Beveiliging</h1>
  <p
    v-if="error"
    class="form-error"
    role="alert"
  >
    {{ error }} Herlaad de pagina om het opnieuw te proberen.
  </p>
  <div class="sections">
    <TwoFactorSetup
      :enabled="twoFactorEnabled"
      @changed="onChanged"
    />
    <PasswordChange v-if="twoFactorEnabled" />
    <OtherSessions v-if="twoFactorEnabled" />
  </div>
</template>

<style scoped>
.sections {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr));
  gap: 20px;
  align-items: start;
}
</style>
