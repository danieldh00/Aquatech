<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchMeasurement, saveMeasurement, type MeasurementIds, type MeasurementSettings } from '@/api/webshop-settings'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Beheer > Koppelingen > Google en meten: the IDs of the services that measure and advertise in the shop (Melding: TAK-0596).
 * Switching a service on or off is the module switch in Beheer > Modules; the shop only loads a service whose module is on and
 * which has an ID, and only after the visitor allowed its category.
 */

const ids = reactive<MeasurementIds>({ analytics_id: '', clarity_id: '', ads_id: '', ads_label: '', tag_manager_id: '' })
const state = ref<MeasurementSettings | null>(null)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = useSubmit()

/** Shows what is stored. */
function fill(settings: MeasurementSettings): void {
  state.value = settings
  const { analytics_id, clarity_id, ads_id, ads_label, tag_manager_id } = settings
  Object.assign(ids, { analytics_id, clarity_id, ads_id, ads_label, tag_manager_id })
}

onMounted(async () => {
  try {
    fill(await fetchMeasurement())
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** With Tag Manager on, the container loads Google Ads and the shop leaves its own Google Ads ID unused. */
const containerLeads = computed(() => state.value !== null && state.value.tag_manager_on && state.value.tag_manager_id !== '' && state.value.ads_id !== '')

/** The state of a service in words. */
function stateText(on: boolean, id: string): string {
  if (on && id !== '') return 'Staat aan.'
  if (on) return 'Staat aan, maar doet niets zonder ID.'
  return id !== '' ? 'Het ID is opgeslagen, maar het onderdeel staat nog uit bij Beheer > Modules.' : 'Staat uit.'
}

async function submit(): Promise<void> {
  notice.value = null
  const ok = await saving.run(async () => {
    fill(await saveMeasurement(ids))
  })
  if (ok) notice.value = 'De ID’s zijn opgeslagen.'
}
</script>

<template>
  <UiPageHeader title="Google en meten" />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De ID’s konden niet worden geladen: {{ loadError }}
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
    <p class="muted">
      Vul hier de ID’s in en zet het onderdeel aan bij <RouterLink :to="{ name: 'modules' }">Beheer > Modules</RouterLink>. De webshop laadt een dienst pas nadat de bezoeker daar toestemming voor geeft: Analytisch voor meten, Marketing voor advertenties.
    </p>

    <UiCard title="Meten">
      <div class="grid">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Google Analytics-ID"
          hint="Begint met G-, bijvoorbeeld G-ABC123DEF4. Leeg laten om niet te meten."
          :error="saving.fieldError('analytics_id')"
        >
          <UiInput
            :id="id"
            v-model="ids.analytics_id"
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
            v-model="ids.clarity_id"
            name="clarity_id"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="k1l2m3n4o5"
          />
        </UiField>
      </div>
      <p class="muted">
        Google Analytics: {{ stateText(state.analytics_on, state.analytics_id) }} Clarity: {{ stateText(state.clarity_on, state.clarity_id) }}
      </p>
    </UiCard>

    <UiCard title="Google Ads">
      <p class="muted">
        Geeft elke echte bestelling één keer door als aankoop, met bestelnummer en bedrag. Er gaan geen klantgegevens mee.
      </p>
      <div class="grid">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Google Ads-ID"
          hint="Begint met AW-, bijvoorbeeld AW-123456789. Staat in Google Ads bij de conversieactie."
          :error="saving.fieldError('ads_id')"
        >
          <UiInput
            :id="id"
            v-model="ids.ads_id"
            name="ads_id"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="AW-123456789"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Conversielabel van de aankoop"
          hint="Het deel na de schuine streep in AW-123456789/AbC-dEfGhIjK."
          :error="saving.fieldError('ads_label')"
        >
          <UiInput
            :id="id"
            v-model="ids.ads_label"
            name="ads_label"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="AbC-dEfGhIjK"
          />
        </UiField>
      </div>
      <p
        v-if="containerLeads"
        class="muted"
      >
        Tag Manager staat aan en laadt Google Ads. De webshop gebruikt deze twee velden nu niet, zodat een bestelling niet dubbel telt.
      </p>
      <p
        v-else
        class="muted"
      >
        {{ stateText(state.ads_on, state.ads_id) }}
      </p>
    </UiCard>

    <UiCard title="Google Tag Manager">
      <p class="muted">
        Alleen nodig als je tags in Tag Manager beheert. Zet Google Ads dan in Tag Manager. Zet Google Analytics er niet ook in als het hierboven is ingevuld, anders telt elk bezoek dubbel.
      </p>
      <div class="grid">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Tag Manager-ID"
          hint="Begint met GTM-, bijvoorbeeld GTM-ABC1234. Leeg laten als je Tag Manager niet gebruikt."
          :error="saving.fieldError('tag_manager_id')"
        >
          <UiInput
            :id="id"
            v-model="ids.tag_manager_id"
            name="tag_manager_id"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="GTM-ABC1234"
          />
        </UiField>
      </div>
      <p class="muted">
        {{ stateText(state.tag_manager_on, state.tag_manager_id) }}
      </p>
    </UiCard>

    <div class="actions">
      <UiButton
        type="submit"
        variant="primary"
        :busy="saving.busy.value"
      >
        Opslaan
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

.stack > .muted {
  margin: 0;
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
