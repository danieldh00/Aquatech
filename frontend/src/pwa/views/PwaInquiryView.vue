<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchInquiry, inquiryTone, updateInquiry, type Inquiry, type InquiryChange, type InquiryDetail } from '@/api/inquiries'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can, moduleOn } from '@/session'
import AanvraagGesprek from '@/views/aanvragen/AanvraagGesprek.vue'

import { usePwaActions, useAppReturn, type PwaAction } from '../in-pwa'
import PwaMaybeLink from '../PwaMaybeLink.vue'
import { screenAllowed } from '../pwa-screens'
import { updateSession } from '../session-end'

/*
 * One aanvraag in the mobile app (Melding: TAK-0665): the conversation with the reply of the pc screen itself, who handles
 * it and the status. The note is for reading; linking a customer and what was learned stay on the pc.
 */
const props = defineProps<{ id: string }>()

const allowed = computed(() => screenAllowed('/aanvragen', can, moduleOn))
const detail = ref<InquiryDetail | null>(null)
const failure = ref('')
const changing = useSubmit()
const conversation = useTemplateRef('conversation')

const inquiry = computed(() => detail.value?.inquiry ?? null)
const customerOpens = computed(() => inquiry.value?.customer_id != null && screenAllowed('/klanten', can, moduleOn))
const statusOptions = computed(() => Object.entries(detail.value?.statuses ?? {}).map(([value, label]) => ({ value, label })))
const peopleOptions = computed(() => {
  const people = detail.value?.people ?? []
  const current = inquiry.value
  const options = [{ value: '', label: 'Niemand' }, ...people.map((person) => ({ value: person.id, label: person.name }))]
  // Somebody who left or lost the right still shows as the one who handled it.
  if (current?.assigned_to && !people.some((person) => person.id === current.assigned_to)) options.push({ value: current.assigned_to, label: current.assignee_name ?? 'Onbekend' })
  return options
})

async function load(): Promise<void> {
  if (!allowed.value) return
  const asked = props.id
  try {
    const found = await fetchInquiry(asked)
    // A notification may have opened another aanvraag meanwhile.
    if (asked !== props.id) return
    detail.value = found
    failure.value = ''
  } catch (error) {
    if (asked !== props.id) return
    failure.value = error instanceof ApiError && error.status === 404 ? 'Deze aanvraag bestaat niet (meer).' : error instanceof ApiError ? error.userMessage : 'De aanvraag kon niet worden geladen.'
  }
}

/** A reply went out, or something was chosen: the number on the start screen follows a new status. */
function changed(next: Inquiry): void {
  const current = detail.value
  if (current?.inquiry.id !== next.id) return
  const moved = current.inquiry.status !== next.status
  current.inquiry = next
  if (moved) void updateSession()
}

async function change(input: InquiryChange): Promise<void> {
  await changing.run(async () => {
    changed(await updateInquiry(props.id, input))
  })
}

usePwaActions(() => {
  const found = inquiry.value
  if (found === null) return []
  const actions: PwaAction[] = []
  if (found.phone) actions.push({ label: 'Bellen', run: () => { window.location.href = `tel:${found.phone.replace(/[^\d+]/g, '')}` } })
  if (can('klanten.bewerken') && detail.value?.reply_blocked === null) actions.push({ label: 'Antwoorden', primary: true, run: () => { conversation.value?.startReply() } })
  return actions
})

watch(() => props.id, () => {
  detail.value = null
  void load()
}, { immediate: true })
useAppReturn(load)
</script>

<template>
  <div class="pwa-page">
    <UiAlert
      v-if="!allowed"
      tone="warning"
    >
      Je rol heeft geen toegang tot aanvragen in de mobiele app.
    </UiAlert>
    <UiAlert
      v-else-if="failure && inquiry === null"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <p
      v-else-if="inquiry === null"
      aria-busy="true"
    >
      Laden…
    </p>
    <template v-else>
      <div>
        <h1 class="pwa-title">
          {{ inquiry.kind_label }}
        </h1>
        <p class="facts pwa-muted">
          <span>{{ inquiry.number }} · {{ inquiry.site_label }}</span>
          <UiPill :tone="inquiryTone(inquiry.status)">
            {{ inquiry.status_label }}
          </UiPill>
        </p>
      </div>
      <UiCard
        v-if="inquiry.note"
        title="Interne notitie"
      >
        <p class="note">
          {{ inquiry.note }}
        </p>
      </UiCard>
      <AanvraagGesprek
        :key="inquiry.id"
        ref="conversation"
        :inquiry="inquiry"
        :blocked="detail?.reply_blocked ?? null"
        @changed="changed"
      />
      <UiEditArea
        right="klanten.bewerken"
        note
      >
        <UiCard title="Afhandelen">
          <UiAlert
            v-if="changing.error.value"
            tone="error"
          >
            {{ changing.error.value }}
          </UiAlert>
          <UiField
            v-slot="{ id: fieldId }"
            label="Status"
          >
            <UiSelect
              :id="fieldId"
              :model-value="inquiry.status"
              :options="statusOptions"
              :disabled="changing.busy.value"
              @update:model-value="change({ status: $event })"
            />
          </UiField>
          <UiField
            v-slot="{ id: fieldId }"
            label="Behandelaar"
          >
            <UiSelect
              :id="fieldId"
              :model-value="inquiry.assigned_to ?? ''"
              :options="peopleOptions"
              :disabled="changing.busy.value"
              @update:model-value="change({ assigned_to: $event === '' ? null : $event })"
            />
          </UiField>
        </UiCard>
      </UiEditArea>
      <UiCard title="Contact">
        <PwaMaybeLink
          class="contact"
          :to="customerOpens ? `/klanten/${inquiry.customer_id ?? ''}` : null"
        >
          <strong>{{ inquiry.customer_name ?? inquiry.name }}</strong>
        </PwaMaybeLink>
        <p v-if="inquiry.email">
          <a :href="`mailto:${inquiry.email}?subject=${encodeURIComponent(`Je aanvraag ${inquiry.number}`)}`">{{ inquiry.email }}</a>
        </p>
        <p v-if="inquiry.phone">
          <a :href="`tel:${inquiry.phone.replace(/[^\d+]/g, '')}`">{{ inquiry.phone }}</a>
        </p>
        <p v-if="inquiry.address">
          {{ inquiry.address }}
        </p>
        <p
          v-if="!can('gegevens.klantcontact')"
          class="pwa-muted"
        >
          Je rol mag geen contactgegevens zien.
        </p>
      </UiCard>
    </template>
  </div>
</template>

<style scoped>
.pwa-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

/* Below 16px an iPhone zooms in on a field. */
.pwa-page :deep(:is(.ui-textarea, .ui-select)) {
  font-size: 16px;
}

.facts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin-top: 4px;
}

.note {
  margin: 0;
  overflow-wrap: anywhere;
  white-space: pre-line;
}

.contact {
  display: block;
  overflow-wrap: anywhere;
}

a {
  display: inline-block;
  min-height: 24px;
  color: var(--color-accent);
  overflow-wrap: anywhere;
}
</style>
