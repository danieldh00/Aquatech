<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue'

import {
  APPOINTMENT_LABELS,
  appointmentTone,
  fetchAppointmentDraft,
  sendAppointment,
  shareAppointment,
  unshareAppointment,
  type WorkOrder,
} from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useDirtyBlock } from '@/composables/useUnsavedChanges'

/**
 * The appointment with the customer (ADR 0081): a link where the customer confirms the planned moment or asks
 * another one. Staff with the right planning make or withdraw the link and mail it; the answer shows as a pill.
 * A new moment (other date or time) asks the customer again. What is typed on the work order is saved first: the customer
 * gets the moment on the screen, and the answer of the server fills the form again.
 */
const props = defineProps<{
  workOrder: WorkOrder
  canPlan: boolean
  /** Saves the typed changes of the work order; a text when that did not work. */
  saveTyped: () => Promise<string | null>
}>()
const emit = defineEmits<(event: 'updated', workOrder: WorkOrder) => void>()

const action = useSubmit()
const mailing = useSubmit()
const composing = ref(false)
const copied = ref(false)
const notice = ref<string | null>(null)
const mail = reactive({ to: '', subject: '', message: '' })
const typedMail = useDirtyBlock('Bericht aan de klant', () => mail)
typedMail.markClean()

const state = computed(() => props.workOrder.appointment?.state ?? 'geen')
const share = computed(() => props.workOrder.share ?? null)
/** The planned moment the mail was written for. */
const mailMoment = ref('')
const currentMoment = computed(() => [props.workOrder.planned_date, props.workOrder.start_time, props.workOrder.end_time, props.workOrder.days].join('|'))
const response = computed(() => props.workOrder.appointment?.response ?? null)
const planned = computed(() => props.workOrder.planned_date !== null)

const momentFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

function moment(value: string | null | undefined): string {
  if (!value) return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '' : momentFormat.format(date)
}

/** Saves first; false (with the reason at the buttons) when that did not work. */
async function savedFirst(state: typeof action): Promise<boolean> {
  notice.value = null
  state.error.value = await props.saveTyped()
  await nextTick()
  return state.error.value === null
}

async function makeLink(): Promise<void> {
  if (!await savedFirst(action)) return
  await action.run(async () => {
    emit('updated', await shareAppointment(props.workOrder.id))
  })
}

async function withdraw(): Promise<void> {
  if (!await savedFirst(action)) return
  await action.run(async () => {
    emit('updated', await unshareAppointment(props.workOrder.id))
    notice.value = 'De link is ingetrokken; de oude link werkt niet meer.'
  })
}

async function compose(): Promise<void> {
  if (!await savedFirst(mailing)) return
  await mailing.run(async () => {
    const draft = await fetchAppointmentDraft(props.workOrder.id)
    mail.to = draft.to
    mail.subject = draft.subject
    mail.message = draft.text
    typedMail.markClean()
    mailMoment.value = currentMoment.value
    composing.value = true
  })
}

/** Closes the message; what was typed in it is sent or not wanted any more. */
function closeMail(): void {
  composing.value = false
  typedMail.markClean()
}

async function send(): Promise<void> {
  if (!await savedFirst(mailing)) return
  if (mailMoment.value !== currentMoment.value) {
    await compose()
    mailing.error.value ??= 'De planning is gewijzigd. Het bericht is opnieuw gemaakt; controleer het en verstuur het dan.'
    return
  }
  const ok = await mailing.run(async () => {
    emit('updated', await sendAppointment(props.workOrder.id, { to: mail.to, subject: mail.subject, message: mail.message }))
  })
  if (ok) {
    closeMail()
    notice.value = `De afspraak is verstuurd naar ${mail.to}.`
  }
}

async function copy(url: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(url)
    copied.value = true
    window.setTimeout(() => { copied.value = false }, 2000)
  } catch {
    copied.value = false
  }
}
</script>

<template>
  <section class="wo-appt-box flow">
    <h4 class="wo-appt-title">
      Afspraak met de klant
      <UiPill :tone="appointmentTone(state)">
        {{ APPOINTMENT_LABELS[state] ?? state }}
      </UiPill>
    </h4>
    <p
      v-if="response"
      class="wo-sub"
    >
      {{ response.answer === 'bevestigd' ? 'Bevestigd' : 'Ander moment gevraagd' }} door <b>{{ response.name }}</b> op {{ moment(response.at) }}<template v-if="!response.current"> (voor een eerder moment)</template>
    </p>
    <p
      v-if="response && response.answer === 'ander_moment' && response.reason"
      class="wo-appointment-reason"
    >
      “{{ response.reason }}”
    </p>

    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="action.error.value"
      tone="error"
    >
      {{ action.error.value }}
    </UiAlert>

    <template v-if="canPlan">
      <p
        v-if="!planned"
        class="wo-sub"
      >
        Plan eerst een datum in; daarna kan de klant de afspraak via een link bevestigen.
      </p>
      <template v-else-if="share && share.active">
        <div
          v-if="share.url"
          class="wo-link"
        >
          <UiInput
            :model-value="share.url"
            aria-label="Link naar de afspraak"
            readonly
          />
          <UiButton @click="copy(share.url)">
            {{ copied ? 'Gekopieerd' : 'Kopiëren' }}
          </UiButton>
          <a
            class="tap-link"
            :href="share.url.replace('#', '?voorbeeld=1#')"
            target="_blank"
            rel="noopener"
            title="Openen zoals de klant hem ziet"
          >Openen</a>
        </div>
        <p
          v-else
          class="wo-sub"
        >
          De link komt uit de oude app en werkt voor de klant; maak een nieuwe als je hem opnieuw wilt delen.
        </p>
        <p class="wo-sub">
          <template v-if="share.shared_at">
            Link gemaakt {{ moment(share.shared_at) }}
          </template>
          <template v-if="share.sent_at">
            · verstuurd<template v-if="share.sent_to"> naar <b>{{ share.sent_to }}</b></template> op {{ moment(share.sent_at) }}
          </template>
          · {{ share.viewed_at ? `geopend ${moment(share.viewed_at)}` : 'nog niet geopend' }}
        </p>
      </template>

      <div
        v-if="planned && !composing"
        class="wo-actions"
      >
        <UiButton
          variant="primary"
          :busy="mailing.busy.value"
          @click="compose"
        >
          {{ share?.sent_at || response ? 'Opnieuw naar de klant' : 'Afspraak naar de klant' }}
        </UiButton>
        <UiButton
          v-if="!share?.active"
          :busy="action.busy.value"
          @click="makeLink"
        >
          Link maken
        </UiButton>
        <UiButton
          v-else
          variant="danger"
          :busy="action.busy.value"
          @click="withdraw"
        >
          Link intrekken
        </UiButton>
      </div>
      <UiAlert
        v-if="mailing.error.value && !composing"
        tone="error"
      >
        {{ mailing.error.value }}
      </UiAlert>

      <form
        v-if="composing"
        class="wo-stack"
        @submit.prevent="send"
      >
        <UiField
          v-slot="{ id: fieldId, describedBy, invalid }"
          label="Aan"
          hint="Meer adressen scheiden met een komma"
          :error="mailing.fieldError('to')"
          required
        >
          <UiInput
            :id="fieldId"
            v-model="mail.to"
            inputmode="email"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id: fieldId, describedBy, invalid }"
          label="Onderwerp"
          :error="mailing.fieldError('subject')"
        >
          <UiInput
            :id="fieldId"
            v-model="mail.subject"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id: fieldId, describedBy, invalid }"
          label="Bericht"
          hint="De knop naar de afspraakpagina komt onder het bericht."
          :error="mailing.fieldError('message')"
        >
          <UiTextarea
            :id="fieldId"
            v-model="mail.message"
            :rows="8"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiAlert
          v-if="mailing.error.value"
          tone="error"
        >
          {{ mailing.error.value }}
        </UiAlert>
        <div class="wo-actions">
          <UiButton
            type="submit"
            variant="primary"
            :busy="mailing.busy.value"
          >
            Versturen
          </UiButton>
          <UiButton @click="closeMail">
            Annuleren
          </UiButton>
        </div>
      </form>
    </template>
  </section>
</template>
