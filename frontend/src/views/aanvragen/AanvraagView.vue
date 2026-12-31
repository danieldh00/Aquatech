<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchInquiry, inquiryPhotoUrl, inquiryTone, updateInquiry, type InquiryChange, type InquiryDetail } from '@/api/inquiries'
import { momentLabel } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import UiField from '@/components/ui/UiField.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { useRecordLabel, useSubmit } from '@/composables/useSubmit'
import { can, refreshSession } from '@/session'

import AanvraagKlant from './AanvraagKlant.vue'

/**
 * One aanvraag (Melding: TAK-0620): what the visitor wrote, the customer it belongs to, and what staff do with it. Status,
 * handler and customer are saved at once; the internal note has its own button.
 */
const route = useRoute()
const id = String(route.params.id)

const detail = ref<InquiryDetail | null>(null)
const loadError = ref<string | null>(null)
const note = ref('')
/** The note as this screen loaded it: the server refuses to write over a colleague's newer text. */
let loadedNote = ''
const changing = useSubmit()
const savingNote = useSubmit()
const noteSaved = ref(false)

const guard = provideUnsavedGuard()
const noteBlock = useDirtyBlock('Interne notitie', () => note.value)

const inquiry = computed(() => detail.value?.inquiry ?? null)
const statusOptions = computed(() => Object.entries(detail.value?.statuses ?? {}).map(([value, label]) => ({ value, label })))
const peopleOptions = computed(() => {
  const people = detail.value?.people ?? []
  const current = inquiry.value
  const options = [{ value: '', label: 'Niemand' }, ...people.map((person) => ({ value: person.id, label: person.name }))]
  // Somebody who left or lost the right still shows as the one who handled it.
  if (current?.assigned_to && !people.some((person) => person.id === current.assigned_to)) options.push({ value: current.assigned_to, label: current.assignee_name ?? 'Onbekend' })
  return options
})
useRecordLabel(() => inquiry.value?.number)

onMounted(async () => {
  try {
    detail.value = await fetchInquiry(id)
    takeNote(detail.value.inquiry.note)
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Deze aanvraag bestaat niet (meer).' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

function takeNote(text: string): void {
  note.value = text
  loadedNote = text
  noteBlock.markClean()
}

/** Puts the stored note on the screen, unless somebody typed on while it was being saved: then only the base moves on. */
function noteStored(sent: string, stored: string): void {
  if (note.value === sent) takeNote(stored)
  else loadedNote = stored
}

/** Saves one choice at once. A note that somebody is typing here stays as it is. */
async function change(input: InquiryChange): Promise<void> {
  const current = detail.value
  if (current === null) return
  const done = await changing.run(async () => {
    current.inquiry = await updateInquiry(id, input)
    if (!noteBlock.dirty.value) takeNote(current.inquiry.note)
  })
  // The number in the menu follows.
  if (done && input.status !== undefined) void refreshSession()
}

async function saveNote(): Promise<void> {
  const current = detail.value
  if (current === null) return
  noteSaved.value = false
  const sent = note.value
  noteSaved.value = await savingNote.run(async () => {
    current.inquiry = await updateInquiry(id, { note: sent, note_loaded: loadedNote })
    noteStored(sent, current.inquiry.note)
  })
}
</script>

<template>
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    {{ loadError }}
  </UiAlert>
  <p
    v-else-if="inquiry === null"
    aria-busy="true"
  >
    Aanvraag laden…
  </p>
  <template v-else>
    <div>
      <UiPageHeader :title="inquiry.kind_label" />
      <p class="facts">
        <UiPill>{{ inquiry.site_label }}</UiPill>
        <span>{{ inquiry.number }}</span>
        <UiPill :tone="inquiryTone(inquiry.status)">
          {{ inquiry.status_label }}
        </UiPill>
      </p>
    </div>
    <UiAlert
      v-if="changing.error.value"
      tone="error"
    >
      {{ changing.error.value }}
    </UiAlert>

    <div class="layout">
      <div class="stack">
        <UiCard title="Bericht">
          <div class="message">
            <p class="message-head">
              <strong>{{ inquiry.name }}</strong>
              <span>{{ momentLabel(inquiry.created_at) }}</span>
            </p>
            <p class="message-text">
              {{ inquiry.message }}
            </p>
          </div>
          <p
            v-if="inquiry.reference"
            class="muted"
          >
            Bestelnummer volgens de klant: {{ inquiry.reference }}
          </p>
          <p v-if="inquiry.photo === 'image/heic'">
            <a
              :href="inquiryPhotoUrl(inquiry.id)"
              download
            >Foto downloaden</a> (van een iPhone, een browser kan die niet tonen)
          </p>
          <a
            v-else-if="inquiry.photo"
            class="photo"
            :href="inquiryPhotoUrl(inquiry.id)"
            target="_blank"
            rel="noopener"
          >
            <img
              :src="inquiryPhotoUrl(inquiry.id)"
              :alt="`Foto bij ${inquiry.number}, openen in een nieuw tabblad`"
            >
          </a>
        </UiCard>

        <UiEditArea right="klanten.bewerken">
          <UiCard
            title="Interne notitie"
            help="Alleen voor collega's. De klant ziet dit niet."
          >
            <form
              class="stack"
              @submit.prevent="saveNote"
            >
              <UiAlert
                v-if="savingNote.error.value"
                tone="error"
              >
                {{ savingNote.error.value }}
              </UiAlert>
              <UiAlert
                v-else-if="noteSaved"
                tone="success"
              >
                Opgeslagen.
              </UiAlert>
              <UiField
                v-slot="{ id: fieldId, describedBy, invalid }"
                label="Notitie"
                :error="savingNote.fieldError('note')"
              >
                <UiTextarea
                  :id="fieldId"
                  v-model="note"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :rows="4"
                  :maxlength="4000"
                  @input="noteSaved = false"
                />
              </UiField>
              <div>
                <UiButton
                  type="submit"
                  variant="primary"
                  :busy="savingNote.busy.value"
                >
                  Opslaan
                </UiButton>
              </div>
            </form>
          </UiCard>
        </UiEditArea>
      </div>

      <div class="stack">
        <UiEditArea
          right="klanten.bewerken"
          note
        >
          <UiCard title="Afhandelen">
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
          <p><strong>{{ inquiry.name }}</strong></p>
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
            class="muted"
          >
            Je rol mag geen contactgegevens zien.
          </p>
        </UiCard>
        <UiCard title="Klant">
          <p v-if="inquiry.customer_id">
            <RouterLink :to="{ name: 'customer', params: { id: inquiry.customer_id } }">
              {{ inquiry.customer_name }}
            </RouterLink>
          </p>
          <p
            v-else
            class="muted"
          >
            Nog niet aan een klant gekoppeld.
          </p>
          <AanvraagKlant
            v-if="can('klanten.bewerken')"
            :linked="inquiry.customer_id !== null"
            :busy="changing.busy.value"
            @choose="change({ customer_id: $event })"
          />
        </UiCard>
      </div>
    </div>
  </template>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>

<style scoped>
.facts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin: -12px 0 0;
  color: var(--color-text-muted);
}

.layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 340px;
  gap: 16px;
  align-items: start;
}

.message {
  padding: 12px 14px;
  border-radius: var(--radius-md);
  background: var(--color-neutral-soft);
}

.message-head {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  justify-content: space-between;
  margin: 0 0 6px;
}

.message-text {
  margin: 0;
  overflow-wrap: anywhere;
  white-space: pre-line;
}

.photo {
  display: inline-block;
  margin-top: 12px;
}

.photo img {
  display: block;
  max-width: 100%;
  max-height: 360px;
  border-radius: var(--radius-md);
}

.muted {
  color: var(--color-text-muted);
}

@media (max-width: 1100px) {
  .layout {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
