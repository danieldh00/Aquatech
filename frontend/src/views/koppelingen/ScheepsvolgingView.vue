<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { aisPreload, saveAis, testAis, type AisConnection } from '@/api/aisStream'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Koppelingen > Scheepsvolging (TAK-0088): the free aisstream.io feed that follows the vessels of open
 * shipments and moves the expected arrival. The key is never shown; leave it empty to keep the stored one.
 */

const status = ref<AisConnection | null>(null)
const enabled = ref(false)
const apiKey = ref('')
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()
const testing = useSubmit()

function fill(connection: AisConnection): void {
  status.value = connection
  enabled.value = connection.enabled
  apiKey.value = ''
}

onMounted(async () => {
  try {
    fill(await aisPreload.take())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})

const stateText = computed(() => {
  const connection = status.value
  if (connection === null) return ''
  if (connection.ready) return 'Actief: elk uur worden de schepen van openstaande zendingen opgezocht.'
  if (connection.enabled) return 'Aan, maar nog niet klaar: vul de API-sleutel in.'
  return 'Uit: de verwachte aankomst van schepen wordt niet automatisch aangepast.'
})

async function submit(): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    fill(await saveAis({ enabled: enabled.value, apiKey: apiKey.value }))
  })
  if (ok) notice.value = 'De koppeling is opgeslagen.'
}

async function check(): Promise<void> {
  notice.value = null
  await testing.run(async () => {
    const answer = await testAis()
    if (!answer.ok) throw new ApiError(answer.message, 422, answer.message)
    notice.value = answer.message
  })
}
</script>

<template>
  <UiPageHeader title="Scheepsvolging" />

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
      <UiCard title="Koppeling met aisstream.io">
        <p class="muted">
          aisstream.io is een gratis dienst met scheepssignalen (AIS). Bij een zending met een IMO-nummer per etappe zoekt
          het systeem het schip elk uur op en past de verwachte aankomst aan. Waar geen dekking is (midden op zee) blijft
          de laatst bekende aankomst staan; een zelf ingevulde verwachte aankomst gaat altijd voor. Maak een gratis
          sleutel aan op aisstream.io (inloggen met GitHub) en vul die hier in.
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
          <span class="toggle-label">Schepen volgen via aisstream.io</span>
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
