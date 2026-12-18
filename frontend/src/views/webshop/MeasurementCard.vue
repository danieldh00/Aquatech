<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchMeasurement, saveMeasurement, type MeasurementSettings } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Webshop > Zoekmachines: the measurement IDs of the shop (Google Analytics 4 and Microsoft Clarity). Switching a
 * tool on or off is the module switch in Beheer > Modules; the shop only loads a tool whose module is on and which has an ID,
 * and only after the visitor accepted the cookies.
 */

const analyticsId = ref('')
const clarityId = ref('')
const state = ref<MeasurementSettings | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

onMounted(async () => {
  try {
    state.value = await fetchMeasurement()
    analyticsId.value = state.value.analytics_id
    clarityId.value = state.value.clarity_id
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

async function submit(): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    state.value = await saveMeasurement(analyticsId.value, clarityId.value)
    analyticsId.value = state.value.analytics_id
    clarityId.value = state.value.clarity_id
  })
  if (ok) notice.value = 'De meet-ID’s zijn opgeslagen.'
}
</script>

<template>
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De meet-ID’s konden niet worden geladen: {{ loadError }}
  </UiAlert>
  <form
    v-else-if="state !== null"
    class="stack"
    novalidate
    @submit.prevent="submit"
  >
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <UiCard title="Meten (Google Analytics en Clarity)">
      <p class="muted">
        Vul de meet-ID’s in en zet het onderdeel aan bij Beheer > Modules. Zonder ID of met het onderdeel uit laadt de webshop niets. Bezoekers meten we pas na toestemming voor cookies.
      </p>
      <div class="grid">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Google Analytics-ID"
          hint="Begint met G-, bijvoorbeeld G-ABC123DEF4. Leeg laten om niet te meten."
          :error="saving.fieldError('analytics_id')"
        >
          <UiInput
            :id="id"
            v-model="analyticsId"
            name="analytics_id"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="G-ABC123DEF4"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Clarity-project-ID"
          hint="Acht tot twaalf kleine letters en cijfers. Leeg laten om niet te meten."
          :error="saving.fieldError('clarity_id')"
        >
          <UiInput
            :id="id"
            v-model="clarityId"
            name="clarity_id"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="k1l2m3n4o5"
          />
        </UiField>
      </div>
      <p class="muted">
        Google Analytics staat {{ state.analytics_on ? 'aan' : 'uit' }}, Clarity staat {{ state.clarity_on ? 'aan' : 'uit' }} (Beheer > Modules).
      </p>
    </UiCard>
    <div class="actions">
      <UiButton
        type="submit"
        variant="primary"
        :busy="saving.busy.value"
      >
        Meet-ID’s opslaan
      </UiButton>
    </div>
  </form>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.muted {
  color: var(--color-text-muted);
}

.grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 16px;
  margin: 12px 0;
}

.actions {
  display: flex;
  justify-content: flex-start;
}
</style>
