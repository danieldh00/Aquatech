<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'

import { answerAppointment, fetchAppointment, tokenFromHash, type CompanyContact, type PublicAppointment } from '@/api/appointment'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'

import './workorders.css'

/**
 * The appointment page for the customer (ADR 0081), opened from the mail: `/app/afspraak#t=<token>`. The customer
 * sees the planned moment and confirms it or asks another one; staff open it with `?voorbeeld=1` from the work
 * order, then the visit does not count as "seen". The token stays in the fragment and goes to the API as a header.
 */
const route = useRoute()
const token = tokenFromHash(window.location.hash)
const preview = route.query.voorbeeld === '1'

const appointment = ref<PublicAppointment | null>(null)
const contact = ref<CompanyContact | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const choice = ref<'bevestigd' | 'ander_moment' | null>(null)
const form = reactive({ name: '', reason: '' })
const answering = useSubmit()

const dayFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

function day(value: string): string {
  const date = new Date(`${value}T00:00:00Z`)
  return Number.isNaN(date.getTime()) ? value : dayFormat.format(date)
}

const when = computed(() => {
  const current = appointment.value
  if (current === null || current.planned_date === null) return ''
  const time = current.start_time ? ` vanaf ${current.start_time}${current.end_time ? ` tot ${current.end_time}` : ''}` : ''
  return `${day(current.planned_date)}${time}`
})

const state = computed(() => appointment.value?.appointment.state ?? 'geen')
const answered = computed(() => appointment.value?.appointment.response?.current === true)
const open = computed(() => {
  const current = appointment.value
  return current !== null && current.planned_date !== null && ['open', 'gepland'].includes(current.status) && current.planned_date >= current.today && !answered.value
})

async function load(): Promise<void> {
  if (token === null) {
    loadError.value = 'Deze link is niet compleet. Open de link uit de e-mail opnieuw.'
    loading.value = false
    return
  }
  try {
    const result = await fetchAppointment(token, preview)
    appointment.value = result.appointment
    contact.value = result.profile
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404
      ? 'Deze link werkt niet meer. Neem contact met ons op voor een nieuwe link.'
      : 'De afspraak kon niet worden geladen. Probeer het later opnieuw.'
  } finally {
    loading.value = false
  }
}

async function answer(): Promise<void> {
  if (token === null || choice.value === null) return
  const chosen = choice.value
  await answering.run(async () => {
    appointment.value = await answerAppointment(token, { answer: chosen, name: form.name.trim(), reason: form.reason.trim() })
    choice.value = null
  })
}

onMounted(() => {
  void load()
})
</script>

<template>
  <div class="wo-stack wo-public">
    <UiPageHeader :title="contact ? `Afspraak met ${contact.company_name}` : 'Uw afspraak'" />

    <p
      v-if="loading"
      class="wo-sub"
    >
      Afspraak laden…
    </p>
    <UiAlert
      v-else-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>

    <template v-else-if="appointment">
      <UiAlert
        v-if="preview"
        tone="info"
      >
        Voorbeeld: zo ziet de klant deze pagina. Een antwoord hier telt als antwoord van de klant.
      </UiAlert>

      <UiCard :title="appointment.title || `Werkorder ${appointment.number}`">
        <dl class="wo-facts">
          <dt>Wanneer</dt>
          <dd>{{ when || 'Nog niet gepland' }}</dd>
          <template v-if="appointment.dates.length > 1">
            <dt>Werkdagen</dt>
            <dd>{{ appointment.dates.map(day).join(', ') }}</dd>
          </template>
          <template v-if="appointment.address">
            <dt>Adres</dt>
            <dd>{{ appointment.address }}</dd>
          </template>
          <template v-if="appointment.customer">
            <dt>Voor</dt>
            <dd>{{ appointment.customer }}</dd>
          </template>
          <dt>Werkorder</dt>
          <dd>{{ appointment.number }}<template v-if="appointment.quote_number"> (offerte {{ appointment.quote_number }})</template></dd>
        </dl>
      </UiCard>

      <UiAlert
        v-if="answered && state === 'bevestigd'"
        tone="success"
      >
        Bedankt, u heeft deze afspraak bevestigd. Tot dan!
      </UiAlert>
      <UiAlert
        v-else-if="answered && state === 'ander_moment'"
        tone="info"
      >
        Bedankt, we hebben uw verzoek ontvangen en nemen contact met u op over een ander moment.
      </UiAlert>
      <UiAlert
        v-else-if="appointment.status === 'geannuleerd'"
        tone="warning"
      >
        Deze afspraak is geannuleerd.
      </UiAlert>
      <UiAlert
        v-else-if="!open"
        tone="info"
      >
        U kunt op deze afspraak niet meer reageren via deze pagina.
      </UiAlert>

      <UiCard
        v-if="open"
        title="Past dit moment?"
      >
        <div
          v-if="choice === null"
          class="wo-actions"
        >
          <UiButton
            variant="primary"
            @click="choice = 'bevestigd'"
          >
            Ja, afspraak bevestigen
          </UiButton>
          <UiButton @click="choice = 'ander_moment'">
            Nee, ander moment vragen
          </UiButton>
        </div>
        <form
          v-else
          class="wo-stack"
          @submit.prevent="answer"
        >
          <UiField
            v-slot="{ id: fieldId, describedBy, invalid }"
            label="Uw naam"
            :error="answering.fieldError('name')"
            required
          >
            <UiInput
              :id="fieldId"
              v-model="form.name"
              autocomplete="name"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-if="choice === 'ander_moment'"
            v-slot="{ id: fieldId, describedBy, invalid }"
            label="Welk moment komt u beter uit?"
            :error="answering.fieldError('reason')"
            required
          >
            <UiTextarea
              :id="fieldId"
              v-model="form.reason"
              :rows="4"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiAlert
            v-if="answering.error.value"
            tone="error"
          >
            {{ answering.error.value }}
          </UiAlert>
          <div class="wo-actions">
            <UiButton
              type="submit"
              variant="primary"
              :busy="answering.busy.value"
            >
              {{ choice === 'bevestigd' ? 'Bevestigen' : 'Versturen' }}
            </UiButton>
            <UiButton @click="choice = null">
              Terug
            </UiButton>
          </div>
        </form>
      </UiCard>

      <UiCard
        v-if="contact && (contact.phone || contact.email)"
        title="Vragen?"
      >
        <p class="wo-sub">
          Neem contact op met {{ contact.company_name }}<template v-if="contact.phone">: <a :href="`tel:${contact.phone}`">{{ contact.phone }}</a></template><template v-if="contact.email">
            · <a :href="`mailto:${contact.email}`">{{ contact.email }}</a>
          </template>
        </p>
      </UiCard>
    </template>
  </div>
</template>
