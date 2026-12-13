<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { answerPortalAppointment, fetchPortalWorkOrder, portalPhotoUrl, type PortalDossier } from '@/api/portal'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'

import { APPOINTMENT_STATE, longDay, mediumMoment, plannedMoment, stateTone, workTone } from './portal-format'
import PortalModal from './PortalModal.vue'
import PortalPhotoView from './PortalPhotoView.vue'

/**
 * The delivery file of one work order as a window over Mijn portaal (the old portal showed it the same way): the
 * appointment with the answer box, the photos, the installation, zones, steps and materials. Never hours, crew
 * instructions or internal notes (ADR 0083).
 */
const props = defineProps<{ id: string }>()
const emit = defineEmits<{ close: []; changed: [] }>()

const KIND_LABELS: Record<string, string> = { voor: 'Voor de aanleg', tijdens: 'Tijdens de aanleg', na: 'Bij oplevering', oplevering: 'Bij oplevering' }

const dossier = ref<PortalDossier | null>(null)
const loadError = ref<string | null>(null)
const reason = ref('')
const reasonMissing = ref(false)
const enlarged = ref<{ src: string; caption: string } | null>(null)
const { busy: answering, error: answerError, run } = useSubmit()

onMounted(async () => {
  try {
    dossier.value = await fetchPortalWorkOrder(props.id)
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Kan de werkorder niet openen: Werkorder niet gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

const appointment = computed(() => dossier.value?.appointment ?? null)
const state = computed(() => appointment.value?.appointment.state ?? 'geen')
const waiting = computed(() => {
  const current = appointment.value
  if (current === null || current.planned_date === null || current.planned_date < current.today) return false
  return (current.status === 'open' || current.status === 'gepland') && state.value === 'wacht'
})
const response = computed(() => appointment.value?.appointment.response ?? null)
const done = computed(() => dossier.value?.progress?.done ?? dossier.value?.steps.filter((step) => step.done).length ?? 0)

/** The words above the delivery file. */
const heading = computed(() => `${dossier.value?.status === 'gereed' ? 'Opleverdossier' : 'Werkzaamheden'}: ${dossier.value?.title ?? ''}`)

/** Sends the answer; another moment needs a reason. */
async function answer(kind: 'bevestigd' | 'ander_moment'): Promise<void> {
  const current = dossier.value
  if (current === null) return
  reasonMissing.value = false
  if (kind === 'ander_moment' && reason.value.trim() === '') {
    reasonMissing.value = true
    return
  }
  await run(async () => {
    const updated = await answerPortalAppointment(current.id, { answer: kind, reason: kind === 'ander_moment' ? reason.value.trim() : '' })
    dossier.value = { ...current, appointment: updated, appointment_state: updated.appointment.state }
    emit('changed')
  })
}

/** Opens the print window of the browser. */
function print(): void {
  window.print()
}

/** Opens a photo enlarged. */
function enlarge(photo: PortalDossier['photos'][number]): void {
  enlarged.value = { src: portalPhotoUrl(props.id, photo.id, false), caption: photo.caption || KIND_LABELS[photo.kind] || '' }
}
</script>

<template>
  <PortalModal
    label="Werkzaamheden"
    wide
    @close="emit('close')"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="dossier === null">
      Laden…
    </p>
    <div
      v-else
      class="pt-dossier"
    >
      <h2>{{ heading }}</h2>
      <div class="pt-pills">
        <UiPill :tone="workTone(dossier.status)">
          {{ dossier.status_label }}
        </UiPill>
        <UiPill
          v-if="APPOINTMENT_STATE[state]"
          :tone="stateTone(state)"
        >
          {{ APPOINTMENT_STATE[state] }}
        </UiPill>
      </div>
      <dl class="pt-kv">
        <dt>Werkorder</dt><dd>{{ dossier.number }}</dd>
        <template v-if="dossier.quote_number">
          <dt>Offerte</dt>
          <dd>
            <RouterLink
              v-if="dossier.quote_id"
              :to="{ name: 'portal-quote', params: { id: dossier.quote_id } }"
            >
              {{ dossier.quote_number }}
            </RouterLink>
            <template v-else>
              {{ dossier.quote_number }}
            </template>
          </dd>
        </template>
        <template v-if="dossier.address || appointment?.address">
          <dt>Adres</dt><dd>{{ dossier.address || appointment?.address }}</dd>
        </template>
        <dt>Gepland</dt><dd>{{ plannedMoment(dossier) || 'Nog niet ingepland' }}</dd>
        <template v-if="dossier.installer">
          <dt>Monteur</dt><dd>{{ dossier.installer }}</dd>
        </template>
        <template v-if="dossier.report.completed_on">
          <dt>Opgeleverd</dt><dd>{{ longDay(dossier.report.completed_on) }}</dd>
        </template>
        <template v-if="dossier.report.signed_by">
          <dt>Getekend door</dt><dd>{{ dossier.report.signed_by }}</dd>
        </template>
      </dl>

      <div
        v-if="waiting"
        class="pt-answer"
      >
        <b>Komt dit moment u uit?</b>
        <textarea
          v-model="reason"
          placeholder="Opmerking of een moment dat u beter uitkomt (optioneel)"
          maxlength="2000"
          aria-label="Opmerking"
        />
        <p
          v-if="reasonMissing"
          class="pt-error"
          role="alert"
        >
          Geef aan welk moment u beter uitkomt.
        </p>
        <UiAlert
          v-if="answerError"
          tone="error"
        >
          {{ answerError }}
        </UiAlert>
        <div class="pt-actions">
          <UiButton
            variant="primary"
            :busy="answering"
            @click="answer('bevestigd')"
          >
            Afspraak bevestigen
          </UiButton>
          <UiButton
            :busy="answering"
            @click="answer('ander_moment')"
          >
            Ander moment vragen
          </UiButton>
        </div>
      </div>
      <p
        v-else-if="response"
        class="pt-muted-small"
      >
        {{ response.answer === 'bevestigd' ? 'Bevestigd' : 'Ander moment gevraagd' }} door {{ response.name }} op {{ mediumMoment(response.at) }}<template v-if="response.reason">
          : “{{ response.reason }}”
        </template>
      </p>

      <template v-if="dossier.report.notes">
        <h3>Opmerkingen bij de oplevering</h3>
        <div class="pt-notes">
          {{ dossier.report.notes }}
        </div>
      </template>

      <template v-if="dossier.photos.length > 0">
        <h3>Foto's</h3>
        <div class="pt-photos">
          <figure
            v-for="photo in dossier.photos"
            :key="photo.id"
          >
            <button
              type="button"
              title="Vergroten"
              @click="enlarge(photo)"
            >
              <img
                :src="portalPhotoUrl(dossier.id, photo.id, true)"
                :alt="photo.caption || KIND_LABELS[photo.kind] || 'Foto'"
                loading="lazy"
              >
            </button>
            <figcaption>{{ photo.caption || KIND_LABELS[photo.kind] || '' }}<template v-if="photo.taken_at">
              · {{ mediumMoment(photo.taken_at) }}
            </template></figcaption>
          </figure>
        </div>
      </template>

      <template v-if="dossier.design">
        <h3>Uw installatie</h3>
        <dl class="pt-kv">
          <template v-if="dossier.design.lawn_m2">
            <dt>Gazon</dt><dd>{{ Math.round(dossier.design.lawn_m2) }} m²</dd>
          </template>
          <template v-if="dossier.design.zones">
            <dt>Zones</dt><dd>{{ dossier.design.zones }}</dd>
          </template>
          <template v-if="dossier.design.sprinklers">
            <dt>Sproeiers</dt><dd>{{ dossier.design.sprinklers }}</dd>
          </template>
          <template v-if="dossier.design.pressure_bar">
            <dt>Waterdruk</dt><dd>{{ dossier.design.pressure_bar }} bar</dd>
          </template>
          <template v-if="dossier.design.flow_m3h">
            <dt>Debiet</dt><dd>{{ dossier.design.flow_m3h }} m³/u</dd>
          </template>
          <template v-if="dossier.design.main_pipe">
            <dt>Hoofdleiding</dt><dd>{{ dossier.design.main_pipe }}</dd>
          </template>
        </dl>
      </template>

      <template v-if="dossier.zones && dossier.zones.length > 0">
        <h3>Zones</h3>
        <div class="pt-tablewrap">
          <table class="pt-table">
            <thead>
              <tr><th>Zone</th><th>Soort</th><th>Onderdelen</th></tr>
            </thead>
            <tbody>
              <tr
                v-for="(zone, index) in dossier.zones"
                :key="index"
              >
                <td>{{ zone.name }}</td><td>{{ zone.kind }}</td><td class="pt-wrap">
                  {{ zone.parts }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <template v-if="dossier.steps.length > 0">
        <h3>Werkzaamheden ({{ done }} van {{ dossier.steps.length }} klaar)</h3>
        <ul class="pt-steps">
          <li
            v-for="(step, index) in dossier.steps"
            :key="index"
            :class="{ 'pt-steps__done': step.done }"
          >
            <span class="pt-steps__tick">{{ step.done ? '✓' : '○' }}</span>
            <span>{{ step.title }}</span>
            <span class="pt-steps__phase">{{ step.phase_label }}</span>
          </li>
        </ul>
      </template>

      <template v-if="dossier.materials && dossier.materials.length > 0">
        <h3>Gebruikte materialen</h3>
        <div class="pt-tablewrap">
          <table class="pt-table">
            <thead>
              <tr><th>Omschrijving</th><th class="pt-num">Aantal</th><th>Eenheid</th></tr>
            </thead>
            <tbody>
              <tr
                v-for="(material, index) in dossier.materials"
                :key="index"
              >
                <td class="pt-wrap">{{ material.description || material.code }}</td>
                <td class="pt-num">{{ (material.quantity_hundredths / 100).toLocaleString('nl-NL') }}</td>
                <td>{{ material.unit }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <div class="pt-actions pt-actions--top">
        <UiButton @click="print">
          Afdrukken of opslaan als PDF
        </UiButton>
      </div>
    </div>
    <PortalPhotoView
      v-if="enlarged"
      :src="enlarged.src"
      :caption="enlarged.caption"
      @close="enlarged = null"
    />
  </PortalModal>
</template>
