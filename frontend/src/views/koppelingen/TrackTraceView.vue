<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { saveTrackKey, testTrackKey, trackKeyPreload } from '@/api/parcels'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Koppelingen > Track & trace (Melding: TAK-0649): which parcels of suppliers are followed by themselves, and the
 * key of DHL for those outside DHL eCommerce in the Netherlands. The key is never shown.
 */

const keySet = ref<boolean | null>(null)
const key = ref('')
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const testing = useSubmit()

onMounted(async () => {
  try {
    keySet.value = await trackKeyPreload.take()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

async function store(value: string): Promise<boolean> {
  notice.value = null
  testing.error.value = null
  return saving.run(async () => {
    keySet.value = await saveTrackKey(value)
    key.value = ''
  })
}

async function submit(): Promise<void> {
  if (saving.refuse({ key: key.value.trim() === '' && 'Plak hier de sleutel van DHL.' })) return
  if (await store(key.value.trim())) await check()
}

async function remove(): Promise<void> {
  if (await store('')) notice.value = 'De sleutel is verwijderd. DHL Express en DHL buiten Nederland volgen we niet meer vanzelf.'
}

async function check(): Promise<void> {
  notice.value = null
  saving.error.value = null
  await testing.run(async () => {
    await testTrackKey()
    notice.value = 'De sleutel werkt. Pakketten van DHL worden nu vanzelf gevolgd.'
  })
}
</script>

<template>
  <UiPageHeader title="Track & trace" />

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
      v-if="keySet !== null"
      class="stack"
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Welke pakketten volgen we vanzelf?">
        <ul class="steps">
          <li><strong>DHL eCommerce (Nederland)</strong>: elk uur, zonder sleutel. Dit zijn nummers als JVGL… en 3S….</li>
          <li><strong>DHL Express en DHL in andere landen</strong>: {{ keySet ? 'elke twee uur, met de sleutel hieronder.' : 'pas als hieronder een sleutel van DHL staat.' }}</li>
          <li><strong>DPD, BRT, GLS, UPS, PostNL en andere vervoerders</strong>: open de link op de inkooporder en zet de status met de hand.</li>
        </ul>
      </UiCard>
      <UiCard title="Sleutel van DHL">
        <p class="muted">
          Alleen nodig voor DHL Express en DHL buiten Nederland. De sleutel is gratis, goed voor 250 vragen per dag.
        </p>
        <ol
          v-if="!keySet"
          class="steps"
        >
          <li>
            Maak een account op <a
              href="https://developer.dhl.com"
              target="_blank"
              rel="noopener noreferrer"
            >developer.dhl.com</a> met het e-mailadres van het bedrijf.
          </li>
          <li>Kies bij je account My Apps en dan Create App.</li>
          <li>Voeg de API Shipment Tracking - Unified toe en vraag toegang aan.</li>
          <li>Staat de aanvraag op goedgekeurd, kopieer dan de API Key (niet de API Secret).</li>
          <li>Plak de sleutel hieronder en klik op Opslaan en testen.</li>
        </ol>
        <p class="muted">
          DHL vraagt hiervoor twee dingen. Bij deze pakketten staat op de bestelpagina van de klant klein Delivered by Deutsche Post DHL Group. En 30 dagen na aankomst wissen we het volgnummer en de link; de status blijft staan.
        </p>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Sleutel van DHL"
          hint="Aan DHL sturen we alleen het volgnummer, nooit gegevens van de klant of de bestelling."
          :status="keySet ? 'Er is een sleutel opgeslagen. Plak een nieuwe om hem te vervangen.' : undefined"
          :error="saving.fieldError('key')"
        >
          <UiInput
            :id="id"
            v-model="key"
            type="password"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <div class="actions">
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value || testing.busy.value"
          >
            Opslaan en testen
          </UiButton>
          <template v-if="keySet">
            <UiButton
              :busy="testing.busy.value"
              @click="check"
            >
              Verbinding testen
            </UiButton>
            <UiButton
              :busy="saving.busy.value"
              @click="remove"
            >
              Sleutel verwijderen
            </UiButton>
          </template>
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

.steps {
  display: grid;
  gap: 6px;
  margin: 0 0 16px;
  padding-left: 20px;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 16px;
}
</style>
