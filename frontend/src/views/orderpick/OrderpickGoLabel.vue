<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { downloadGoLabel, prepareGoLabel, registerGoLabel, type GoState, type GoUnit } from '@/api/orderpick'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

import { complete, draftOf, emptyColli, unitOf, type UnitDraft } from './go-units-core'

/**
 * The label step after "Picken afronden" (TAK-0042): "Label maken" proposes the colli from the picked pieces and, when
 * they are complete and within the limits, books the shipment at GO! at once; otherwise the colli are shown to correct
 * first. Then "Label printen" opens the label PDF. GO!'s own error text is shown as it is; the order stays "Gepickt"
 * and the step can be repeated or finished from the order on the pc.
 */

const props = defineProps<{
  orderId: string
  go: GoState
  picked: { line_id: string; qty: number }[]
  ready: boolean
  /** Number of the shipment that has left already ("Order gepickt" is done): the waybill goes to it by itself. */
  shipment?: number | null
}>()
const emit = defineEmits<{ registered: [reference: string] }>()

const state = ref<GoState>(props.go)
const units = ref<GoUnit[]>([])
const drafts = ref<UnitDraft[]>([])
const busy = ref(false)
const error = ref<string | null>(null)
const askOversize = ref(false)
const askPending = ref(false)
/** What the picker confirmed: GO! can ask both questions one after the other for the same registration. */
const confirmed = ref({ oversize: false, pending: false })
const label = ref<{ url: string; filename: string } | null>(null)

function show(proposal: GoState): void {
  const proposed = proposal.units ?? []
  // Without measures of any article there is no proposal: one empty colli to fill in, else the picker cannot go on.
  units.value = proposed.length > 0 ? proposed : [emptyColli()]
  drafts.value = units.value.map(draftOf)
}

function currentUnits(): GoUnit[] {
  return units.value.map((unit, index) => unitOf(drafts.value[index] ?? draftOf(unit), unit))
}

/** Proposes the colli; books at once when nothing needs a look. */
async function make(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    const proposal = await prepareGoLabel(props.orderId, props.picked)
    state.value = proposal
    if (proposal.registered === true) {
      emit('registered', proposal.reference ?? '')
      return
    }
    show(proposal)
    if ((proposal.missing ?? []).length === 0 && (proposal.warnings ?? []).length === 0 && complete(units.value)) await register()
  } catch (failure) {
    error.value = failure instanceof ApiError ? failure.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}

/** Registers the colli; without `confirm` it is a new attempt, for which earlier confirmations do not count. */
async function register(confirm?: 'oversize' | 'pending'): Promise<void> {
  confirmed.value = confirm === undefined ? { oversize: false, pending: false } : { ...confirmed.value, [confirm]: true }
  busy.value = true
  error.value = null
  askOversize.value = false
  askPending.value = false
  try {
    state.value = await registerGoLabel(props.orderId, currentUnits(), confirmed.value)
    emit('registered', state.value.reference ?? '')
  } catch (failure) {
    if (failure instanceof ApiError && failure.code === 'go_oversize') askOversize.value = true
    else if (failure instanceof ApiError && failure.code === 'go_pending') askPending.value = true
    error.value = failure instanceof ApiError ? failure.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}

/** Fetches the label as a blob; the button becomes a link, because phones block a new tab after a wait. */
async function fetchLabel(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    const file = await downloadGoLabel(props.orderId)
    if (label.value !== null) URL.revokeObjectURL(label.value.url)
    label.value = { url: URL.createObjectURL(file.blob), filename: file.filename }
  } catch (failure) {
    error.value = failure instanceof ApiError ? failure.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}

onBeforeUnmount(() => {
  if (label.value !== null) URL.revokeObjectURL(label.value.url)
})
</script>

<template>
  <!-- Named: the next round may already be on the table, and this waybill is not for that parcel. -->
  <UiCard :title="shipment ? `Verzendlabel GO! voor zending ${String(shipment)} (al gepickt)` : 'Verzendlabel GO!'">
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>

    <template v-if="state.registered === true">
      <p class="op-sub">
        Aangemeld bij GO!, vrachtbrief {{ state.reference }}.
      </p>
      <div class="op-links">
        <a
          v-if="label"
          class="op-link"
          :href="label.url"
          :download="label.filename"
          target="_blank"
          rel="noopener"
        >Label openen</a>
        <UiButton
          v-if="state.has_label"
          :busy="busy"
          @click="fetchLabel"
        >
          {{ label ? 'Label opnieuw ophalen' : 'Label printen' }}
        </UiButton>
        <p
          v-else
          class="op-sub"
        >
          GO! gaf geen label mee. Maak het op de pc vanuit de bestelling (Zendingen).
        </p>
      </div>
      <p class="op-sub">
        {{ shipment ? 'De vrachtbrief is de volgcode van de zending.' : 'Klaar? Kies "Order gepickt": de vrachtbrief gaat als volgcode mee met de zending.' }}
      </p>
    </template>

    <template v-else>
      <p
        v-if="!ready"
        class="op-sub"
      >
        Rond eerst alle regels af (OK of Niet aanwezig). Daarna kun je het label maken.
      </p>
      <template v-if="units.length > 0">
        <UiAlert
          v-if="(state.missing ?? []).length > 0"
          tone="warning"
        >
          Zonder maten of gewicht: {{ (state.missing ?? []).join(', ') }}. Vul de colli hieronder in.
        </UiAlert>
        <UiAlert
          v-for="warning in state.warnings ?? []"
          :key="warning.index"
          tone="warning"
        >
          {{ warning.message }}
        </UiAlert>
        <ul class="op-shipments">
          <li
            v-for="(draft, index) in drafts"
            :key="index"
          >
            <span class="op-strong">{{ units[index]?.kind }} {{ units[index]?.contents }}</span>
            <div class="op-go-fields">
              <UiField label="Aantal">
                <template #default="{ id, describedBy, invalid }">
                  <UiInput
                    :id="id"
                    v-model="draft.quantity"
                    inputmode="numeric"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </template>
              </UiField>
              <UiField label="Lengte (cm)">
                <template #default="{ id, describedBy, invalid }">
                  <UiInput
                    :id="id"
                    v-model="draft.length"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </template>
              </UiField>
              <UiField label="Breedte (cm)">
                <template #default="{ id, describedBy, invalid }">
                  <UiInput
                    :id="id"
                    v-model="draft.width"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </template>
              </UiField>
              <UiField label="Hoogte (cm)">
                <template #default="{ id, describedBy, invalid }">
                  <UiInput
                    :id="id"
                    v-model="draft.height"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </template>
              </UiField>
              <UiField label="Gewicht (kg)">
                <template #default="{ id, describedBy, invalid }">
                  <UiInput
                    :id="id"
                    v-model="draft.weight"
                    inputmode="decimal"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </template>
              </UiField>
            </div>
          </li>
        </ul>
      </template>
      <div class="op-finish">
        <UiButton
          v-if="units.length === 0"
          variant="primary"
          :busy="busy"
          :disabled="!ready"
          @click="make"
        >
          Label maken
        </UiButton>
        <UiButton
          v-else-if="!askOversize && !askPending"
          variant="primary"
          :busy="busy"
          @click="register()"
        >
          Aanmelden bij GO!
        </UiButton>
        <UiButton
          v-if="askOversize"
          variant="danger"
          :busy="busy"
          @click="register('oversize')"
        >
          Toch aanmelden (te groot)
        </UiButton>
        <UiButton
          v-if="askPending"
          variant="danger"
          :busy="busy"
          @click="register('pending')"
        >
          Opnieuw aanmelden (eerst bij GO! controleren)
        </UiButton>
      </div>
    </template>
  </UiCard>
</template>

<style scoped>
.op-go-fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(7rem, 1fr));
  gap: 8px;
}
</style>
