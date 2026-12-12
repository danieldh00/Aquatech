<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { answerPortalAppointment, fetchPortalWorkOrder, PORTAL_APPOINTMENT_LABELS, portalPhotoUrl, type PortalDossier } from '@/api/portal'
import { PHOTO_KINDS, workOrderDate } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'

import './portaal.css'

/**
 * One work order in Mijn portaal (ADR 0083): the appointment (confirm, or ask another moment), the progress of the
 * steps, the delivery report and the photos the company shares. Never hours, crew, instructions or internal notes.
 */
const route = useRoute()
const id = computed(() => String(route.params.id))
const dossier = ref<PortalDossier | null>(null)
const loadError = ref<string | null>(null)
const asking = ref(false)
const reason = ref('')
const answering = useSubmit()

onMounted(async () => {
  try {
    dossier.value = await fetchPortalWorkOrder(id.value)
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Deze werkorder is niet gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

const appointment = computed(() => dossier.value?.appointment ?? null)
const state = computed(() => appointment.value?.appointment.state ?? 'geen')
const canAnswer = computed(() => {
  const current = appointment.value
  if (current === null || current.planned_date === null || current.planned_date < current.today) return false
  return (current.status === 'open' || current.status === 'gepland') && state.value === 'wacht'
})
const moment = computed(() => {
  const current = appointment.value
  if (current === null || current.planned_date === null) return 'Nog niet ingepland'
  const days = current.dates.length > 1 ? current.dates.map((date) => workOrderDate(date)).join(', ') : workOrderDate(current.planned_date)
  const time = current.start_time ? ` · ${current.start_time}${current.end_time ? `-${current.end_time}` : ''}` : ''
  return `${days}${time}`
})
const stepsDone = computed(() => dossier.value?.steps.filter((step) => step.done).length ?? 0)

/** Sends the answer and shows the new state. */
async function answer(kind: 'bevestigd' | 'ander_moment'): Promise<void> {
  const current = dossier.value
  if (current === null) return
  await answering.run(async () => {
    const updated = await answerPortalAppointment(current.id, { answer: kind, reason: kind === 'ander_moment' ? reason.value.trim() : '' })
    dossier.value = { ...current, appointment: updated, appointment_state: updated.appointment.state }
    asking.value = false
  })
}
</script>

<template>
  <p class="pt-back">
    <RouterLink :to="{ name: 'portal' }">
      Terug naar Mijn portaal
    </RouterLink>
  </p>

  <UiPageHeader
    :title="dossier ? `${dossier.number} · ${dossier.title || 'Werkzaamheden'}` : 'Werkorder'"
    :subtitle="dossier?.appointment.quote_number ? `Uit offerte ${dossier.appointment.quote_number}` : undefined"
  />

  <div class="pt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="dossier === null">
      Laden…
    </p>
    <template v-else>
      <UiCard title="Afspraak">
        <div class="pt-row">
          <span class="pt-name">{{ moment }}</span>
          <UiPill :tone="state === 'bevestigd' ? 'success' : state === 'wacht' ? 'warning' : 'neutral'">
            {{ dossier.status === 'gereed' || dossier.status === 'geannuleerd' ? dossier.status_label : (PORTAL_APPOINTMENT_LABELS[state] ?? dossier.status_label) }}
          </UiPill>
          <span
            v-if="dossier.appointment.address"
            class="pt-sub"
          >{{ dossier.appointment.address }}</span>
          <RouterLink
            v-if="dossier.location"
            class="pt-link"
            :to="{ name: 'portal-location', params: { key: dossier.location } }"
          >
            Installatiedossier van dit adres
          </RouterLink>
          <span
            v-if="dossier.appointment.appointment.response?.current && dossier.appointment.appointment.response.reason"
            class="pt-sub"
          >Uw bericht: {{ dossier.appointment.appointment.response.reason }}</span>
        </div>
        <UiAlert
          v-if="answering.error.value"
          tone="error"
        >
          {{ answering.error.value }}
        </UiAlert>
        <div
          v-if="canAnswer && !asking"
          class="pt-actions"
        >
          <UiButton
            variant="primary"
            :busy="answering.busy.value"
            @click="answer('bevestigd')"
          >
            Afspraak bevestigen
          </UiButton>
          <UiButton @click="asking = true">
            Ander moment vragen
          </UiButton>
        </div>
        <form
          v-if="canAnswer && asking"
          class="pt-stack"
          @submit.prevent="answer('ander_moment')"
        >
          <UiField
            v-slot="{ id: fieldId, describedBy, invalid }"
            label="Welk moment komt u beter uit?"
            :error="answering.fieldError('reason')"
          >
            <UiTextarea
              :id="fieldId"
              v-model="reason"
              :described-by="describedBy"
              :invalid="invalid"
              :maxlength="1000"
            />
          </UiField>
          <div class="pt-actions">
            <UiButton
              type="submit"
              variant="primary"
              :busy="answering.busy.value"
            >
              Versturen
            </UiButton>
            <UiButton @click="asking = false">
              Annuleren
            </UiButton>
          </div>
        </form>
      </UiCard>

      <UiCard
        v-if="dossier.steps.length > 0"
        :title="`Voortgang (${stepsDone} van ${dossier.steps.length})`"
      >
        <ul class="pt-list">
          <li
            v-for="(step, index) in dossier.steps"
            :key="index"
            :class="{ 'pt-done': step.done }"
          >
            {{ step.title }}
          </li>
        </ul>
      </UiCard>

      <UiCard
        v-if="dossier.report.completed_on || dossier.report.notes"
        title="Oplevering"
      >
        <p
          v-if="dossier.report.completed_on"
          class="pt-name"
        >
          Opgeleverd op {{ workOrderDate(dossier.report.completed_on) }}<template v-if="dossier.report.signed_by">, getekend door {{ dossier.report.signed_by }}</template>
        </p>
        <p v-if="dossier.report.notes">
          {{ dossier.report.notes }}
        </p>
      </UiCard>

      <UiCard
        v-if="dossier.photos.length > 0"
        title="Foto's"
      >
        <ul class="pt-photos">
          <li
            v-for="photo in dossier.photos"
            :key="photo.id"
          >
            <a
              :href="portalPhotoUrl(dossier.id, photo.id, false)"
              target="_blank"
              rel="noopener"
            >
              <img
                :src="portalPhotoUrl(dossier.id, photo.id, true)"
                :alt="photo.caption || PHOTO_KINDS[photo.kind as keyof typeof PHOTO_KINDS] || 'Foto'"
                loading="lazy"
              >
            </a>
            <span class="pt-sub">{{ photo.caption || PHOTO_KINDS[photo.kind as keyof typeof PHOTO_KINDS] }}</span>
          </li>
        </ul>
      </UiCard>
    </template>
  </div>
</template>
