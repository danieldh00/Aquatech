<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'

import { saveFile } from '@/utils/save-file'

import { answerAppointment, fetchAppointment, tokenFromHash, type CompanyContact, type PublicAppointment } from '@/api/appointment'
import { ApiError } from '@/api/errors'
import UiButton from '@/components/ui/UiButton.vue'
import { useSubmit } from '@/composables/useSubmit'

import './afspraak.css'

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
const otherOpen = ref(false)
const formError = ref<string | null>(null)
const form = reactive({ name: '', reason: '' })
const { busy, error, run } = useSubmit()

const dayFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

function day(value: string): string {
  const date = new Date(`${value}T00:00:00Z`)
  return Number.isNaN(date.getTime()) ? value : dayFormat.format(date)
}

const monthFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', month: 'short' })
const dayNumber = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', day: 'numeric' })
const momentFormat = new Intl.DateTimeFormat('nl-NL', { dateStyle: 'long', timeStyle: 'short' })

/** The planned time as text, like "08:00 – 12:00 uur". */
const timeText = computed(() => {
  const current = appointment.value
  if (current === null) return ''
  return current.start_time ? `${current.start_time}${current.end_time ? ` – ${current.end_time}` : ''} uur` : 'Tijd volgt nog'
})

/** Short month and day of the first planned day for the calendar block. */
const calendar = computed(() => {
  const planned = appointment.value?.planned_date
  if (!planned) return null
  const date = new Date(`${planned}T00:00:00Z`)
  return { month: monthFormat.format(date).replace('.', ''), day: dayNumber.format(date) }
})

/** The banner above the card: what the customer needs to know first. */
const banner = computed<{ text: string; kind: string } | null>(() => {
  const current = appointment.value
  if (current === null) return null
  const response = current.appointment.response
  const moment = response ? momentFormat.format(new Date(response.at)) : ''
  const past = current.planned_date !== null && current.planned_date < current.today
  if (current.status === 'geannuleerd') return { text: 'Deze afspraak is geannuleerd. Neem contact met ons op als u vragen heeft.', kind: 'bad' }
  if (current.status === 'gereed') return { text: 'De werkzaamheden zijn uitgevoerd. Bedankt voor uw vertrouwen!', kind: 'ok' }
  if (current.planned_date === null) return { text: 'Er is nog geen datum gepland. U hoort van ons zodra de afspraak vaststaat.', kind: 'warn' }
  if (state.value === 'bevestigd' && response) return { text: `U heeft deze afspraak bevestigd op ${moment}. Tot dan!`, kind: 'ok' }
  if (state.value === 'ander_moment' && response) return { text: `U heeft op ${moment} om een ander moment gevraagd. Wij nemen contact met u op en sturen u een nieuwe afspraak.`, kind: 'warn' }
  if (past) return { text: 'Deze afspraak ligt in het verleden.', kind: 'warn' }
  if (!open.value) return { text: 'U kunt op deze afspraak niet meer reageren via deze pagina.', kind: 'warn' }
  return { text: `${response && !response.current ? 'De afspraak is gewijzigd. ' : ''}Controleer het moment hieronder en bevestig de afspraak, of vraag een ander moment.${preview ? ' (Voorbeeld: het openen telt niet als bekeken.)' : ''}`, kind: '' }
})

/** Whether the "Zet in mijn agenda" button shows: a planned day that is not over or cancelled. */
const canAddToCalendar = computed(() => {
  const current = appointment.value
  return current !== null && current.planned_date !== null && !['geannuleerd', 'gereed'].includes(current.status) && current.planned_date >= current.today
})

/** Downloads the appointment as an .ics file for the customer's own calendar. */
function downloadIcs(): void {
  const current = appointment.value
  if (current === null || current.planned_date === null) return
  /** Formats a date and HH:MM time as an iCalendar local timestamp. */
  const stamp = (date: string, time: string): string => `${date.replace(/-/g, '')}T${time.replace(':', '')}00`
  /** Escapes a value for use inside an iCalendar text field. */
  const text = (value: string): string => value.replace(/\\/g, '\\\\').replace(/[,;]/g, (character) => `\\${character}`).replace(/\r\n|\r|\n/g, '\\n')
  const last = current.dates[current.dates.length - 1] ?? current.planned_date
  const next = new Date(`${last}T00:00:00Z`)
  next.setUTCDate(next.getUTCDate() + 1)
  const allDay = !current.start_time
  const lines = [
    'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//AquaTech//Afspraak//NL', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
    `UID:${current.number.replace(/[^A-Za-z0-9._-]/g, '')}-${current.planned_date}@aquatech`,
    `DTSTAMP:${new Date().toISOString().replace(/[-:]/g, '').slice(0, 15)}Z`,
    allDay ? `DTSTART;VALUE=DATE:${current.planned_date.replace(/-/g, '')}` : `DTSTART;TZID=Europe/Amsterdam:${stamp(current.planned_date, current.start_time ?? '')}`,
    allDay ? `DTEND;VALUE=DATE:${next.toISOString().slice(0, 10).replace(/-/g, '')}` : `DTEND;TZID=Europe/Amsterdam:${stamp(last, current.end_time ?? current.start_time ?? '')}`,
    `SUMMARY:${text(`${contact.value?.company_name ? `${contact.value.company_name}: ` : ''}${current.title}`)}`,
    current.address ? `LOCATION:${text(current.address.replace(/\r?\n/g, ', '))}` : '',
    'END:VEVENT', 'END:VCALENDAR',
  ].filter(Boolean)
  saveFile(new Blob([lines.join('\r\n')], { type: 'text/calendar' }), `afspraak-${current.number}.ics`)
}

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

/** Sends the answer of the customer ("bevestigd" or "ander_moment") with the name and the wish. */
async function answer(kind: 'bevestigd' | 'ander_moment'): Promise<void> {
  const shown = appointment.value
  if (token === null || shown === null) return
  const name = form.name.trim()
  const reason = form.reason.trim()
  if (name.length < 2) {
    formError.value = 'Vul uw naam in.'
    return
  }
  if (kind === 'ander_moment' && reason.length < 3) {
    formError.value = 'Laat weten welk moment u beter uitkomt.'
    return
  }
  formError.value = null
  const done = await run(async () => {
    try {
      appointment.value = await answerAppointment(token, shown, { answer: kind, name, reason })
    } catch (error) {
      // Moved, cancelled or answered in the meantime: the page shows the appointment as it is now, next to the reason.
      if (error instanceof ApiError && error.status === 409) await load()
      throw error
    }
  })
  if (done) window.scrollTo(0, 0)
}

onMounted(() => {
  void load()
})
</script>

<template>
  <div class="ap-page">
    <p
      v-if="loading || loadError"
      class="ap-message"
    >
      {{ loading ? 'Afspraak laden…' : loadError }}
    </p>

    <template v-else-if="appointment">
      <div
        v-if="banner"
        class="ap-status"
        :class="banner.kind ? `ap-status--${banner.kind}` : ''"
      >
        {{ banner.text }}
      </div>

      <section class="ap-card">
        <h1>{{ appointment.title || 'Werkzaamheden' }}</h1>
        <p class="ap-sub">
          Werkorder {{ appointment.number }}<template v-if="appointment.quote_number"> · bij offerte {{ appointment.quote_number }}</template>
        </p>
        <div
          v-if="appointment.planned_date && calendar"
          class="ap-when"
        >
          <div class="ap-cal">
            <span class="ap-m">{{ calendar.month }}</span><span class="ap-d">{{ calendar.day }}</span>
          </div>
          <div class="ap-txt">
            <b>{{ day(appointment.planned_date) }}</b>
            <span>{{ timeText }}<template v-if="appointment.days > 1"> · {{ appointment.days }} werkdagen, t/m {{ day(appointment.dates[appointment.dates.length - 1] ?? appointment.planned_date) }}</template></span>
          </div>
        </div>
        <table class="ap-facts">
          <tbody>
            <tr v-if="appointment.customer">
              <td>Voor</td>
              <td>{{ appointment.customer }}</td>
            </tr>
            <tr v-if="appointment.address">
              <td>Werkadres</td>
              <td class="ap-lines">
                {{ appointment.address }}
              </td>
            </tr>
            <tr v-if="appointment.days > 1">
              <td>Werkdagen</td>
              <td>
                <ul class="ap-days">
                  <li
                    v-for="date in appointment.dates"
                    :key="date"
                  >
                    {{ day(date) }}
                  </li>
                </ul>
              </td>
            </tr>
          </tbody>
        </table>
        <div
          v-if="canAddToCalendar"
          class="ap-actions"
        >
          <UiButton @click="downloadIcs">
            Zet in mijn agenda
          </UiButton>
        </div>
        <p
          v-if="contact && (contact.phone || contact.email)"
          class="ap-contact"
        >
          Vragen? Neem contact op met {{ contact.company_name || 'ons' }}:
          <a
            v-if="contact.phone"
            :href="`tel:${contact.phone.replace(/[^\d+]/g, '')}`"
          >{{ contact.phone }}</a><template v-if="contact.phone && contact.email"> · </template>
          <a
            v-if="contact.email"
            :href="`mailto:${contact.email}`"
          >{{ contact.email }}</a>
        </p>
      </section>

      <section
        v-if="open"
        class="ap-card ap-form"
      >
        <h2>Past dit moment?</h2>
        <label class="ap-field">Uw naam
          <input
            v-model="form.name"
            type="text"
            maxlength="120"
            autocomplete="name"
            placeholder="Voor- en achternaam"
          >
        </label>
        <div class="ap-row">
          <UiButton
            variant="primary"
            :disabled="busy"
            @click="answer('bevestigd')"
          >
            Afspraak bevestigen
          </UiButton>
          <UiButton @click="otherOpen = !otherOpen">
            Ander moment vragen
          </UiButton>
        </div>
        <div
          v-if="otherOpen"
          class="ap-other"
        >
          <label class="ap-field">Welk moment komt u beter uit?
            <textarea
              v-model="form.reason"
              rows="3"
              maxlength="1000"
              placeholder="Bijvoorbeeld: liever in de week van 10 november, 's ochtends."
            />
          </label>
          <div class="ap-row">
            <UiButton
              :disabled="busy"
              @click="answer('ander_moment')"
            >
              Verzoek versturen
            </UiButton>
          </div>
        </div>
        <p class="ap-err">
          {{ formError ?? error }}
        </p>
      </section>
    </template>
  </div>
</template>
