<script setup lang="ts">
import { ref } from 'vue'

import { disconnect, saveClarityToken, type Connections } from '@/api/website-connections'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can } from '@/session'

/** Takes the token with which the Hub reads the figures of Microsoft Clarity. */
defineProps<{ state: Connections['clarity'] }>()
const emit = defineEmits<{ change: [state: Connections] }>()

const token = ref('')
const { busy, error, fieldError, run } = useSubmit()
const { markClean } = useDirtyBlock('Microsoft Clarity', () => token.value)
markClean()

async function save(): Promise<void> {
  await run(async () => {
    emit('change', await saveClarityToken(token.value.trim()))
    token.value = ''
    markClean()
  })
}

async function remove(): Promise<void> {
  if (!await askConfirm({ title: 'Koppeling verwijderen', text: 'Het token van Clarity wordt verwijderd. De bewaarde cijfers blijven staan; er komen geen nieuwe bij.', confirm: 'Verwijderen', danger: true })) return
  await run(async () => { emit('change', await disconnect('clarity')) })
}
</script>

<template>
  <form
    novalidate
    @submit.prevent="save"
  >
    <UiCard title="Microsoft Clarity">
      <p class="clarity-text">
        Toont bij Websitecijfers waar bezoekers vastlopen. De Hub haalt elke nacht de cijfers op.
      </p>
      <UiAlert :tone="state.connected ? 'success' : 'info'">
        {{ state.connected ? 'Gekoppeld.' : 'Nog niet gekoppeld.' }}
        <template v-if="state.sessions !== null">
          {{ state.sessions > 0 ? `Clarity zag de laatste drie dagen ${String(state.sessions)} bezoeken.` : 'Clarity heeft nog geen bezoeken gemeld.' }} De eerste cijfers staan er na middernacht.
        </template>
        <RouterLink
          v-else-if="state.connected && can('rapportages.inzien')"
          class="clarity-link"
          to="/websitecijfers?deel=clarity"
        >
          Bekijk de cijfers
        </RouterLink>
      </UiAlert>
      <UiAlert
        v-if="!state.measures"
        tone="warning"
      >
        Clarity meet de website nog niet. Vul eerst het project-ID in bij Statistieken.
      </UiAlert>
      <p>
        Open je project in
        <a
          href="https://clarity.microsoft.com/projects"
          target="_blank"
          rel="noopener noreferrer"
        >Clarity</a>
        en ga naar Settings, Data Export, Generate new API token. Geef het een naam zonder spaties, bijvoorbeeld website-beheer. Alleen een beheerder van het project kan dit.
      </p>
      <div class="clarity-token">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Token"
          :hint="state.connected ? 'Er is een token opgeslagen, versleuteld. Een nieuw token komt ervoor in de plaats.' : 'Wordt versleuteld bewaard en is hier niet meer te lezen.'"
          :error="fieldError('token')"
        >
          <UiInput
            :id="id"
            v-model="token"
            type="password"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </div>
      <UiAlert
        v-if="error"
        tone="error"
      >
        {{ error }}
      </UiAlert>
      <div class="clarity-actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="busy"
          :disabled="token.trim() === ''"
        >
          Token opslaan
        </UiButton>
        <UiButton
          v-if="state.connected"
          variant="danger"
          :disabled="busy"
          aria-label="Koppeling verwijderen: Microsoft Clarity"
          @click="remove"
        >
          Koppeling verwijderen
        </UiButton>
      </div>
      <p class="clarity-text">
        Elke poging telt mee voor de tien keer per dag dat Clarity cijfers geeft.
      </p>
    </UiCard>
  </form>
</template>

<style scoped>
p {
  max-width: 90ch;
  margin: 0;
}

.clarity-text {
  color: var(--color-text-muted);
}

.clarity-link {
  display: inline-block;
  padding: 4px 0;
}

.clarity-token {
  max-width: 720px;
}

.clarity-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
