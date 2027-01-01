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
 * Beheer > Koppelingen > Track & trace (Melding: TAK-0649): the key of 17TRACK, which tells where the parcels of suppliers
 * are. The key is never shown.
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
  if (saving.refuse({ key: key.value.trim() === '' && 'Plak hier de sleutel van 17TRACK.' })) return
  if (await store(key.value.trim())) await check()
}

async function remove(): Promise<void> {
  if (await store('')) notice.value = 'De sleutel is verwijderd. Pakketten worden niet meer automatisch gevolgd.'
}

async function check(): Promise<void> {
  notice.value = null
  saving.error.value = null
  await testing.run(async () => {
    const quota = await testTrackKey()
    notice.value = `De sleutel werkt. Je kunt deze maand nog ${String(quota.left)} van de ${String(quota.total)} pakketten laten volgen.`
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
      novalidate
      @submit.prevent="submit"
    >
      <UiCard title="Pakketten van leveranciers volgen met 17TRACK">
        <p class="muted">
          {{ keySet
            ? 'Actief: elk uur wordt opgezocht waar de pakketten bij klantorders zijn. De klant ziet alleen de status en de verwachte dag.'
            : 'Uit: je zet de status van een pakket zelf op de inkooporder.' }}
        </p>
        <ol
          v-if="!keySet"
          class="steps"
        >
          <li>
            Maak een gratis account op <a
              href="https://api.17track.net"
              target="_blank"
              rel="noopener noreferrer"
            >api.17track.net</a>. Gratis kun je 100 pakketten per maand volgen.
          </li>
          <li>Open daar Settings en kopieer de Security key.</li>
          <li>Plak de sleutel hieronder en klik op Opslaan en testen.</li>
        </ol>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Sleutel van 17TRACK"
          hint="Aan 17TRACK sturen we alleen het volgnummer en de vervoerder, nooit gegevens van de klant of de bestelling."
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
