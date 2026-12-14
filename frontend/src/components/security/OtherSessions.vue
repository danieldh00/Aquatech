<script setup lang="ts">
import { ref } from 'vue'

import { endOtherSessions } from '@/api/auth'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * "Overal elders uitloggen" (ADR 0013): withdraws "Ingelogd blijven" on every device and ends the other sessions.
 * This browser stays signed in for now, but has to sign in again (with 2FA) once its session expires.
 */
const { busy, error, run } = useSubmit()
const done = ref(false)

async function submit(): Promise<void> {
  done.value = false
  done.value = await run(async () => {
    await endOtherSessions()
  })
}
</script>

<template>
  <UiCard title="Ingelogde apparaten">
    <div class="sessions">
      <p class="hint">
        Kwijt je een apparaat of heb je "Ingelogd blijven" aangezet op een apparaat dat niet van jou is? Log dan overal
        elders uit. Dit apparaat blijft ingelogd tot de sessie verloopt; zet daarna bij het inloggen opnieuw "Ingelogd blijven" aan. Koppelingen met Claude blijven werken.
      </p>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <p
        v-if="done"
        class="hint"
        role="status"
      >
        Je bent op alle andere apparaten uitgelogd.
      </p>
      <UiButton
        class="sessions-button"
        :busy="busy"
        @click="submit"
      >
        Overal elders uitloggen
      </UiButton>
    </div>
  </UiCard>
</template>

<style scoped>
.sessions {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.sessions > * {
  margin: 0;
}
.sessions-button {
  align-self: flex-start;
}
</style>
