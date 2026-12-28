<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'

import { decideConsent, fetchConsentRequest, type ConsentRequest } from '@/api/ai-connector'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEmpty from '@/components/ui/UiEmpty.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { leaveApp } from '@/utils/leave'

/**
 * Consent screen of the AI connection (/app/koppelen?aanvraag=…): an AI app such as Claude asks to work on behalf of
 * the signed-in user. Shows the app, where it returns to and what it may do; Toestaan or Weigeren sends the browser
 * back to the app. Errors the server could not send back to the app arrive as `?fout=…`.
 */

const ERRORS: Record<string, string> = {
  onbekende_app: 'Deze app is niet (meer) bekend bij AquaTech. Verwijder de koppeling in de app en voeg hem opnieuw toe.',
  terugkeeradres: 'Het terugkeeradres van deze app klopt niet.',
  ongeldig: 'De aanvraag van de app is onvolledig of ongeldig.',
}

/** The API client keeps only the status, so the reasons per status are told here. */
function failureText(failure: unknown): string {
  if (!(failure instanceof ApiError)) return 'Onbekende fout.'
  if (failure.status === 404) return 'Deze aanvraag is verlopen of al afgehandeld.'
  if (failure.status === 403) return 'Je kunt hier geen AI-app koppelen: de AI-koppeling staat uit, of je rol mag er niets mee.'
  return failure.userMessage
}

const route = useRoute()
const request = ref<ConsentRequest | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const busy = ref(false)
const leaving = ref(false)
const decideError = ref<string | null>(null)

function single(value: unknown): string {
  return typeof value === 'string' ? value : ''
}

/** With one of these scopes the app writes in AquaTech itself, not only concepts. */
const DIRECT_SCOPES = ['klanten.aanmaken', 'werkregistratie.boeken']
const writesDirectly = computed(() => request.value?.scopes.some((scope) => DIRECT_SCOPES.includes(scope.key)) ?? false)

const requestId = computed(() => single(route.query.aanvraag))

onMounted(async () => {
  const error = single(route.query.fout)
  if (error !== '' || requestId.value === '') {
    loadError.value = ERRORS[error] ?? 'Er is geen aanvraag om te koppelen. Start het koppelen vanuit de app.'
    loading.value = false
    return
  }
  try {
    request.value = await fetchConsentRequest(requestId.value)
  } catch (failure) {
    loadError.value = failureText(failure)
  } finally {
    loading.value = false
  }
})

async function decide(allow: boolean): Promise<void> {
  if (busy.value) return
  busy.value = true
  decideError.value = null
  try {
    const target = await decideConsent(requestId.value, allow)
    // The request is used up: the buttons stay off while the browser goes back to the app.
    leaving.value = true
    leaveApp(target)
  } catch (failure) {
    decideError.value = failureText(failure)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiPageHeader
    title="App koppelen"
    subtitle="Een AI-app vraagt toegang tot AquaTech namens jou."
  />

  <div class="stack">
    <UiCard v-if="loading">
      <UiEmpty>Aanvraag laden…</UiEmpty>
    </UiCard>
    <UiAlert
      v-else-if="loadError"
      tone="error"
    >
      Koppelen niet gelukt: {{ loadError }} Sluit dit venster en probeer het opnieuw vanuit de app.
    </UiAlert>

    <UiCard
      v-else-if="request"
      :title="`${request.app} koppelen aan AquaTech`"
    >
      <p class="lead">
        {{ request.app }} wil namens jou in AquaTech werken. Sta dit alleen toe als je dit zelf net in de app hebt gevraagd.
      </p>
      <dl class="facts">
        <dt>Account</dt>
        <dd>{{ request.account }}</dd>
        <dt>Terug naar</dt>
        <dd>{{ request.host }}</dd>
      </dl>
      <h3 class="scopes-title">
        De app mag:
      </h3>
      <ul class="scopes">
        <li
          v-for="scope in request.scopes"
          :key="scope.key"
        >
          {{ scope.label }}
        </li>
      </ul>
      <UiAlert tone="warning">
        <template v-if="writesDirectly">
          Een AI kan zich vergissen. Wat deze app boekt of aanmaakt, staat meteen in AquaTech, zonder dat jij het nog goedkeurt. Offertes en
          werkorders blijven concepten. Controleer het resultaat. Intrekken kan altijd bij AI-koppeling.
        </template>
        <template v-else>
          Een AI kan zich vergissen. De app maakt alleen concepten; jij controleert en verstuurt zelf. Intrekken kan altijd bij AI-koppeling.
        </template>
      </UiAlert>
      <UiAlert
        v-if="decideError"
        tone="error"
      >
        {{ decideError }}
      </UiAlert>
      <div class="actions">
        <UiButton
          :busy="busy"
          :disabled="leaving"
          @click="decide(false)"
        >
          Weigeren
        </UiButton>
        <UiButton
          variant="primary"
          :busy="busy"
          :disabled="leaving"
          @click="decide(true)"
        >
          Toestaan
        </UiButton>
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
  max-width: 720px;
}

.lead {
  margin: 0 0 12px;
}

.facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
  margin: 0 0 16px;
}

.facts dt {
  color: var(--color-text-muted);
}

.facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}

.scopes-title {
  margin: 0 0 4px;
  font-size: 1rem;
}

.scopes {
  margin: 0 0 16px;
  padding-left: 20px;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
  margin-top: 16px;
}
</style>
