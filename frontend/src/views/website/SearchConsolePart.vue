<script setup lang="ts">
import { ref } from 'vue'

import { connectGoogle, disconnect, saveGoogleKey, type Connections } from '@/api/website-connections'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

import { GOOGLE_KEY_COMMANDS } from './google-key-commands'

/** Connects Google Search Console in three steps. Google has no sign-in for this without steps of its own. */
const props = defineProps<{ state: Connections['google'] }>()
const emit = defineEmits<{ change: [state: Connections] }>()

const { busy, error, fieldError, run } = useSubmit()
/** The first two steps are only needed once. */
const open = ref(props.state.email === '')

async function pick(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  await run(async () => { emit('change', await saveGoogleKey(await file.text())) })
  input.value = ''
}

async function connect(): Promise<void> {
  await run(async () => { emit('change', await connectGoogle()) })
}

async function remove(): Promise<void> {
  if (!await askConfirm({ title: 'Koppeling verwijderen', text: 'De sleutel van Google wordt verwijderd. Bij Websitecijfers staan dan geen cijfers van Google meer.', confirm: 'Verwijderen', danger: true })) return
  await run(async () => { emit('change', await disconnect('google')) })
}
</script>

<template>
  <UiCard title="Google Search Console">
    <p class="google-text">
      Toont bij Websitecijfers hoe de website het doet in Google. De Hub leest daar alleen, en dient er zelf de sitemap in.
    </p>
    <UiAlert :tone="state.site ? 'success' : 'info'">
      {{ state.site ? `Gekoppeld met ${state.site}.` : state.email ? 'De sleutel is ingelezen. Nu nog koppelen bij stap 3.' : 'Nog niet gekoppeld.' }}
      <RouterLink
        v-if="state.site && can('rapportages.inzien')"
        class="google-link"
        to="/websitecijfers?deel=google"
      >
        Bekijk de cijfers
      </RouterLink>
    </UiAlert>
    <details :open="open">
      <summary>Sleutel maken en inlezen (stap 1 en 2)</summary>
      <ol>
        <li>
          <p>
            Accepteer eerst de
            <a
              href="https://console.developers.google.com/terms/universal"
              target="_blank"
              rel="noopener noreferrer"
            >voorwaarden van Google</a>. Zonder akkoord stopt het commando. Een betaalrekening is niet nodig. Open daarna met hetzelfde Google-account
            <a
              href="https://shell.cloud.google.com/?show=terminal"
              target="_blank"
              rel="noopener noreferrer"
            >Google Cloud Shell</a>, plak dit en druk op Enter. Aan het eind downloadt je browser sleutel.json.
          </p>
          <pre>{{ GOOGLE_KEY_COMMANDS }}</pre>
          <p class="google-text">
            Ging er iets mis? Plak het gerust nog een keer: het gaat verder met wat er al staat.
          </p>
        </li>
        <li>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Bestand sleutel.json"
            hint="Wordt versleuteld bewaard en is hier niet meer te lezen. Gooi het bestand daarna weg."
            :error="fieldError('key')"
          >
            <input
              :id="id"
              type="file"
              accept=".json,application/json"
              :aria-describedby="describedBy"
              :aria-invalid="invalid || undefined"
              :disabled="busy"
              @change="pick"
            >
          </UiField>
        </li>
      </ol>
    </details>
    <template v-if="state.email">
      <p>
        Stap 3: de website bewijst zelf bij Google dat aquatechservice.nl van jullie is. In Search Console hoef je niets toe te voegen. Eigenaren kunnen er een mail van Google over krijgen. Meldt Google dat de Site Verification API uit staat? Zet hem
        <a
          :href="state.enable_url"
          target="_blank"
          rel="noopener noreferrer"
        >bij Google</a> aan en probeer het na een paar minuten opnieuw.
      </p>
      <UiAlert
        v-if="fieldError('site') ?? (fieldError('key') ? null : error)"
        tone="error"
      >
        {{ fieldError('site') ?? error }}
      </UiAlert>
      <div class="google-actions">
        <UiButton
          variant="primary"
          :busy="busy"
          @click="connect"
        >
          {{ state.site ? 'Opnieuw controleren' : 'Koppelen met Google' }}
        </UiButton>
        <UiButton
          variant="danger"
          :disabled="busy"
          aria-label="Koppeling verwijderen: Google Search Console"
          @click="remove"
        >
          Koppeling verwijderen
        </UiButton>
      </div>
    </template>
    <UiAlert
      v-else-if="error && !fieldError('key')"
      tone="error"
    >
      {{ error }}
    </UiAlert>
  </UiCard>
</template>

<style scoped>
p {
  max-width: 90ch;
  margin: 0;
}

.google-text {
  color: var(--color-text-muted);
}

.google-link {
  display: inline-block;
  padding: 4px 0;
}

summary {
  padding: 4px 0;
  cursor: pointer;
}

ol {
  display: grid;
  margin: 8px 0 0;
  padding-left: 20px;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

pre {
  margin: 8px 0;
  padding: 12px 14px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  user-select: all;
}

.google-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
