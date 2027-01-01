<script setup lang="ts">
import { ref } from 'vue'

import { removeTurnstile, saveTurnstile, type TurnstileState } from '@/api/website-settings'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/** The keys of Cloudflare Turnstile. Wrong keys cannot close the contact form: until a visitor passed, every form goes through. */
const props = defineProps<{ start: TurnstileState }>()

const state = ref(props.start)
const key = ref('')
const secret = ref('')
const { busy, error, fieldError, run } = useSubmit()
const { markClean } = useDirtyBlock('Cloudflare Turnstile', () => [key.value, secret.value])
markClean()

async function save(): Promise<void> {
  await run(async () => {
    state.value = await saveTurnstile({ key: key.value.trim(), secret: secret.value.trim() })
    key.value = secret.value = ''
    markClean()
  })
}

async function turnOff(): Promise<void> {
  if (!await askConfirm({ title: 'Turnstile uitzetten', text: 'De sleutels worden verwijderd. Het contactformulier werkt dan zonder deze controle.', confirm: 'Uitzetten', danger: true })) return
  await run(async () => { state.value = await removeTurnstile() })
}
</script>

<template>
  <form
    novalidate
    @submit.prevent="save"
  >
    <UiCard title="Cloudflare Turnstile">
      <p class="turnstile-text">
        Houdt programma's die spam versturen weg bij het contactformulier. De meeste bezoekers merken er niets van; alleen bij twijfel vraagt Cloudflare om een vakje aan te vinken.
      </p>
      <UiAlert :tone="state.site_key ? 'success' : 'info'">
        {{ state.site_key ? `Turnstile staat aan, met sitesleutel ${state.site_key}.` : 'Turnstile staat uit.' }}
        <template v-if="state.unproven">
          De sleutels zijn nieuw: tot de eerste aanvraag die Cloudflare goedkeurt, komt elke aanvraag binnen.
        </template>
      </UiAlert>
      <UiAlert
        v-if="state.problem"
        tone="warning"
      >
        Op {{ state.problem }} kon Cloudflare een aanvraag niet controleren. Die is wel binnengekomen. Komt dit vaker voor, vul de sleutels dan opnieuw in.
      </UiAlert>
      <ol>
        <li>
          Open
          <a
            href="https://dash.cloudflare.com/?to=/:account/turnstile"
            target="_blank"
            rel="noopener noreferrer"
          >Turnstile in Cloudflare</a>
          en kies Add widget.
        </li>
        <li>Zet bij Hostname Management <strong>{{ state.hosts.join(' en ') }}</strong> erbij en kies als Widget Mode Managed. Laat pre-clearance uit.</li>
        <li>Kopieer de Site Key en de Secret Key hierheen.</li>
      </ol>
      <div class="turnstile-keys">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Sitesleutel (site key)"
          required
          :error="fieldError('key')"
        >
          <UiInput
            :id="id"
            v-model="key"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Geheime sleutel (secret key)"
          required
          :error="fieldError('secret')"
        >
          <UiInput
            :id="id"
            v-model="secret"
            type="password"
            autocomplete="new-password"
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
      <div class="turnstile-actions">
        <UiButton
          type="submit"
          variant="primary"
          :busy="busy"
        >
          Sleutels opslaan
        </UiButton>
        <UiButton
          v-if="state.site_key"
          variant="danger"
          :disabled="busy"
          @click="turnOff"
        >
          Uitzetten
        </UiButton>
      </div>
    </UiCard>
  </form>
</template>

<style scoped>
.turnstile-text {
  max-width: 90ch;
  color: var(--color-text-muted);
}

ol {
  padding-left: 20px;
}

.turnstile-keys {
  display: grid;
  max-width: 720px;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.turnstile-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
