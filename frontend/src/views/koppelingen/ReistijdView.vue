<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { routeServicePreload, saveRouteService, testRouteService, type RouteConnection } from '@/api/routeService'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Koppelingen > Reistijd en afstand (Melding: TAK-0364): the map service that finds kilometres and travel time
 * by road for a quote. The key is never shown; leave it empty to keep the stored one.
 */

const status = ref<RouteConnection | null>(null)
const enabled = ref(false)
const apiKey = ref('')
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const testing = useSubmit()

function fill(connection: RouteConnection): void {
  status.value = connection
  enabled.value = connection.enabled
  apiKey.value = ''
}

onMounted(async () => {
  try {
    fill(await routeServicePreload.take())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

const stateText = computed(() => {
  const connection = status.value
  if (connection === null) return ''
  if (connection.ready) return 'Actief: een installatie-offerte vult afstand en reistijd vanzelf in.'
  if (connection.enabled) return 'Aan, maar nog niet klaar: vul de API-sleutel in.'
  return 'Uit: afstand en reistijd vul je op de offerte zelf in.'
})

async function submit(): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    fill(await saveRouteService({ enabled: enabled.value, apiKey: apiKey.value }))
  })
  if (ok) notice.value = 'De koppeling is opgeslagen.'
}

async function check(): Promise<void> {
  notice.value = null
  await testing.run(async () => {
    const answer = await testRouteService()
    if (!answer.ok) throw new ApiError(answer.message, 422, answer.message)
    notice.value = answer.message
  })
}
</script>

<template>
  <UiPageHeader title="Reistijd en afstand" />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De koppeling kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <p v-else-if="loading">
      Laden…
    </p>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value || testing.error.value"
      tone="error"
    >
      {{ saving.error.value ?? testing.error.value }}
    </UiAlert>

    <form
      v-if="status !== null"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Koppeling met openrouteservice">
        <p class="muted">
          openrouteservice zoekt de afstand en reistijd over de weg op, heen en terug vanaf het vertrekadres bij
          Offertes &gt; Instellingen. Er gaan alleen coördinaten naartoe, nooit een naam of adres. Maak een gratis sleutel
          aan op openrouteservice.org (tot 2.000 opvragingen per dag) en vul die hier in. Zonder sleutel, of als de dienst
          niet bereikbaar is, typ je afstand en reistijd zelf.
        </p>
        <p class="state">
          {{ stateText }}
        </p>
        <label class="toggle">
          <input
            v-model="enabled"
            type="checkbox"
            name="enabled"
          >
          <span class="toggle-label">Afstand en reistijd opzoeken</span>
        </label>
        <UiField
          v-slot="{ id, describedBy }"
          label="API-sleutel"
          :status="status.api_key_set ? 'Een sleutel is opgeslagen; laat leeg om hem te houden.' : 'Nog geen sleutel opgeslagen.'"
        >
          <UiInput
            :id="id"
            v-model="apiKey"
            type="password"
            autocomplete="off"
            :described-by="describedBy"
          />
        </UiField>
        <div class="actions">
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value"
          >
            Opslaan
          </UiButton>
          <UiButton
            :busy="testing.busy.value"
            @click="check"
          >
            Verbinding testen
          </UiButton>
        </div>
      </UiCard>
    </form>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 16px;
}

.state {
  margin-block: 12px;
  color: var(--color-text-muted);
}

.toggle {
  display: flex;
  gap: 10px;
  align-items: center;
  min-height: var(--target-min);
  margin-bottom: 12px;
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.toggle input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.toggle-label {
  font-weight: 500;
}
</style>
