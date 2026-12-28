<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { cancelAtGo, downloadGoLabel, fetchGoState, registerAtGo, type GoAddress, type GoRegistration, type GoState } from '@/api/goExpress'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'

/**
 * GO! Express for one transport order (Melding: TAK-0035): register with service, pickup day and window and both
 * addresses (filled from the order and Beheer, editable), then the waybill number, the label and the track link.
 * Units above the limits of the service need a second, explicit "Toch aanmelden". Cancelling works until two hours
 * before pickup. Shows nothing when the carrier of the order is not GO!.
 */

const props = defineProps<{
  transportOrderId: string
  /** The shipment units on the screen differ from the stored ones, which are what GO! gets. */
  unsavedUnits?: boolean
}>()
/** Registering and cancelling also change the status of the transport order itself, which the screen around this shows (Melding: TAK-0438). */
const emit = defineEmits<{ changed: [] }>()

const state = ref<GoState | null>(null)
const form = ref<GoRegistration | null>(null)
const loadError = ref<string | null>(null)
/** A warning the user must confirm before registering again: units above the limits, or an unconfirmed earlier attempt. */
const confirmation = ref<{ code: 'go_oversize' | 'go_pending'; message: string } | null>(null)
const confirmed = ref({ oversize: false, pending: false })
const register = useSubmit()
const cancelling = useSubmit()
const labelling = useSubmit()

function fill(next: GoState): void {
  state.value = next
  form.value = next.defaults === null ? null : { ...next.defaults, consignor: { ...next.defaults.consignor }, consignee: { ...next.defaults.consignee } }
}

watch(
  () => props.transportOrderId,
  async (id) => {
    loadError.value = null
    try {
      fill(await fetchGoState(id))
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
  },
  { immediate: true },
)

const parties = computed<{ key: 'consignor' | 'consignee'; title: string }[]>(() => [
  { key: 'consignor', title: 'Ophaaladres' },
  { key: 'consignee', title: 'Afleveradres' },
])

const addressFields: { key: keyof GoAddress; label: string; type?: string }[] = [
  { key: 'name', label: 'Naam' },
  { key: 'street', label: 'Straat' },
  { key: 'house_number', label: 'Huisnummer' },
  { key: 'postcode', label: 'Postcode' },
  { key: 'city', label: 'Plaats' },
  { key: 'country', label: 'Land (2 letters)' },
  { key: 'phone', label: 'Telefoon', type: 'tel' },
  { key: 'email', label: 'E-mailadres', type: 'email' },
]

async function submit(confirm: boolean): Promise<void> {
  const current = form.value
  if (current === null || props.unsavedUnits) return
  // A confirmation counts for this registration only: a new "Aanmelden" asks again (Melding: TAK-0395).
  if (!confirm) confirmed.value = { oversize: false, pending: false }
  if (confirm && confirmation.value !== null) {
    confirmed.value[confirmation.value.code === 'go_oversize' ? 'oversize' : 'pending'] = true
  }
  confirmation.value = null
  await register.run(async () => {
    try {
      fill(await registerAtGo(props.transportOrderId, current, confirmed.value.oversize, confirmed.value.pending))
      emit('changed')
    } catch (error) {
      if (error instanceof ApiError && (error.code === 'go_oversize' || error.code === 'go_pending')) {
        confirmation.value = { code: error.code, message: error.userMessage }
        return
      }
      throw error
    }
  })
}

async function cancel(): Promise<void> {
  await cancelling.run(async () => {
    fill(await cancelAtGo(props.transportOrderId))
    emit('changed')
  })
}

async function label(): Promise<void> {
  await labelling.run(async () => {
    const file = await downloadGoLabel(props.transportOrderId)
    saveFile(file.blob, file.filename)
  })
}
</script>

<template>
  <section
    v-if="loadError || state?.go"
    class="go"
    aria-label="GO! Express"
  >
    <h4>
      GO! Express
      <UiPill
        v-if="state?.test"
        tone="warning"
      >
        testmodus
      </UiPill>
    </h4>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      GO! kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-for="message in [register.error.value, cancelling.error.value, labelling.error.value].filter(Boolean)"
      :key="message ?? ''"
      tone="error"
    >
      {{ message }}
    </UiAlert>

    <template v-if="state && state.reference !== ''">
      <p>
        Vrachtbrief <strong>{{ state.reference }}</strong> · {{ state.status_text || state.status }}
      </p>
      <div class="actions">
        <UiButton
          v-if="state.has_label"
          variant="primary"
          :busy="labelling.busy.value"
          @click="label"
        >
          Label printen
        </UiButton>
        <a
          v-if="state.tracking_url"
          :href="state.tracking_url"
          target="_blank"
          rel="noopener noreferrer"
        >Volg de zending bij GO!</a>
        <UiButton
          v-if="state.cancellable"
          variant="ghost"
          :busy="cancelling.busy.value"
          @click="cancel"
        >
          Annuleren bij GO!
        </UiButton>
      </div>
    </template>

    <p
      v-else-if="state && !state.ready"
      class="muted"
    >
      De GO!-koppeling is nog niet klaar: vul de gegevens in bij Beheer > Koppelingen > GO! Express.
    </p>

    <form
      v-else-if="state && form"
      novalidate
      @submit.prevent="submit(false)"
    >
      <UiFormGrid :columns="4">
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Service"
          :error="register.fieldError('service')"
        >
          <UiSelect
            :id="id"
            v-model="form.service"
            :options="state.services.map((service) => ({ value: service.key, label: service.label }))"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Ophaaldag"
          :error="register.fieldError('pickup_on')"
        >
          <UiInput
            :id="id"
            v-model="form.pickup_on"
            :described-by="describedBy"
            type="date"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Ophalen vanaf"
          :error="register.fieldError('pickup_from')"
        >
          <UiInput
            :id="id"
            v-model="form.pickup_from"
            :described-by="describedBy"
            type="time"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Ophalen tot"
          :error="register.fieldError('pickup_to')"
        >
          <UiInput
            :id="id"
            v-model="form.pickup_to"
            :described-by="describedBy"
            type="time"
          />
        </UiField>
        <template
          v-for="party in parties"
          :key="party.key"
        >
          <h5 class="full">
            {{ party.title }}
          </h5>
          <UiField
            v-for="field in addressFields"
            :key="`${party.key}.${field.key}`"
            v-slot="{ id, describedBy }"
            :label="field.label"
            :error="register.fieldError(`${party.key}.${field.key}`)"
          >
            <UiInput
              :id="id"
              v-model="form[party.key][field.key]"
              :described-by="describedBy"
              :type="field.type ?? 'text'"
            />
          </UiField>
        </template>
        <UiField
          v-slot="{ id, describedBy }"
          class="full"
          label="Instructie voor de chauffeur"
          :error="register.fieldError('instructions')"
        >
          <UiInput
            :id="id"
            v-model="form.instructions"
            :described-by="describedBy"
          />
        </UiField>
      </UiFormGrid>
      <UiAlert
        v-if="confirmation"
        tone="warning"
      >
        {{ confirmation.message }}
      </UiAlert>
      <UiAlert
        v-if="unsavedUnits"
        tone="warning"
      >
        Sla eerst de zendingseenheden op. GO! krijgt wat is opgeslagen.
      </UiAlert>
      <div class="actions">
        <UiButton
          v-if="confirmation"
          variant="primary"
          :busy="register.busy.value"
          :disabled="unsavedUnits"
          @click="submit(true)"
        >
          {{ confirmation.code === 'go_pending' ? 'Toch opnieuw aanmelden' : 'Toch aanmelden' }}
        </UiButton>
        <UiButton
          v-else
          type="submit"
          variant="primary"
          :busy="register.busy.value"
          :disabled="unsavedUnits"
        >
          Aanmelden bij GO!
        </UiButton>
      </div>
    </form>
  </section>
</template>

<style scoped>
.go {
  display: grid;
  gap: 8px;
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid var(--color-border);
}

.go h4 {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
}

.go h5 {
  margin: 8px 0 0;
}

.muted {
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  margin-top: 8px;
}
</style>
