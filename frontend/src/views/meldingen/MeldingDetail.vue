<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  fetchMelding,
  MELDING_STAFF_STATUSES,
  meldingMoment,
  meldingPhotoUrl,
  meldingTone,
  meldingToWorkOrder,
  updateMelding,
  type Melding,
} from '@/api/meldingen'
import { fetchStaff, type StaffMember } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can, moduleOn } from '@/session'

import PortalModal from '../portaal/PortalModal.vue'
import PortalPhotoView from '../portaal/PortalPhotoView.vue'
import UiEditArea from '@/components/ui/UiEditArea.vue'

import '../portaal/portaal.css'
import './meldingen.css'

/**
 * One melding for staff as a window over the list, like the old Meldingen (ADR 0100): what the customer reported with
 * photos and contact details, "Werkorder maken" with the choice of installer, and the answer the customer sees in the
 * portal (a changed answer is mailed), the internal note and the status.
 */
const props = defineProps<{ id: string }>()
const emit = defineEmits<{ close: []; changed: [] }>()
const router = useRouter()

const melding = ref<Melding | null>(null)
const loadError = ref<string | null>(null)
const form = reactive({ status: 'nieuw', reply: '', note: '', assignee: '' })
const staff = ref<StaffMember[]>([])
const enlarged = ref<{ src: string; caption: string } | null>(null)
const saving = useSubmit()
const converting = useSubmit()
const saved = ref(false)
/** "Werkorder maken" leaves this window, so a typed answer or note has to be saved first. */
const unsaved = ref(false)

const statusOptions = computed(() => {
  const current = melding.value
  if (current === null || MELDING_STAFF_STATUSES.some((option) => option.value === current.status)) return MELDING_STAFF_STATUSES
  return [{ value: current.status, label: current.status_label }, ...MELDING_STAFF_STATUSES]
})
const canMakeWorkOrder = computed(() => {
  const current = melding.value
  return current !== null && current.work_order_id === null && current.status !== 'ingetrokken' && current.status !== 'afgewezen' && moduleOn('werkorders') && can('werkorders.bewerken')
})
const canAssign = computed(() => can('planning.bewerken'))

/** Puts the stored values in the form. */
function fill(item: Melding): void {
  melding.value = item
  form.status = item.status
  form.reply = item.reply
  form.note = item.note ?? ''
}

onMounted(async () => {
  try {
    fill(await fetchMelding(props.id))
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Kan de melding niet openen: Melding niet gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    return
  }
  if (canMakeWorkOrder.value && canAssign.value) staff.value = await fetchStaff().catch(() => [])
})

/** Saves status, answer and note; the server mails the customer when the answer changed. */
async function save(): Promise<void> {
  const current = melding.value
  if (current === null) return
  saved.value = false
  // Only what changed here: a colleague may have answered in the meantime.
  const body: { status?: string; reply?: string; note?: string } = {}
  if (form.reply !== current.reply) body.reply = form.reply
  if (form.note !== (current.note ?? '')) body.note = form.note
  if (form.status !== current.status) body.status = form.status
  const done = await saving.run(async () => {
    fill(await updateMelding(current.id, body))
  })
  saved.value = done
  if (done) unsaved.value = false
  if (done) emit('changed')
}

/** Makes the work order and opens it. */
async function makeWorkOrder(): Promise<void> {
  const current = melding.value
  if (current === null) return
  unsaved.value = form.reply !== current.reply || form.note !== (current.note ?? '')
  // Not saved silently: a changed answer is mailed to the customer.
  if (unsaved.value) return
  let workOrderId = ''
  const done = await converting.run(async () => {
    const result = await meldingToWorkOrder(current.id, form.assignee)
    fill(result.request)
    workOrderId = result.work_order_id
  })
  if (done) {
    emit('changed')
    await router.push({ name: 'workorder', params: { id: workOrderId } })
  }
}

/** Opens a photo enlarged. */
function enlarge(photoId: string, index: number): void {
  enlarged.value = { src: meldingPhotoUrl(props.id, photoId, false), caption: `Foto ${String(index + 1)} van de klant` }
}
</script>

<template>
  <PortalModal
    label="Melding"
    wide
    @close="emit('close')"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="melding === null">
      Laden…
    </p>
    <div
      v-else
      class="pt-dossier"
    >
      <h2>{{ melding.number }}: {{ melding.subject }}</h2>
      <div class="pt-pills">
        <UiPill :tone="meldingTone(melding.status)">
          {{ melding.status_label }}
        </UiPill>
        <UiPill
          v-if="melding.urgent"
          tone="danger"
        >
          Spoed
        </UiPill>
      </div>
      <dl class="pt-kv">
        <dt>Soort</dt><dd>{{ melding.kind_label }}<template v-if="melding.urgent"> (spoed)</template></dd>
        <template v-if="melding.created_at">
          <dt>Gemeld</dt><dd>{{ meldingMoment(melding.created_at) }}</dd>
        </template>
        <dt>Klant</dt>
        <dd>
          <RouterLink
            v-if="melding.customer_id && can('klanten.inzien')"
            :to="{ name: 'customer', params: { id: melding.customer_id } }"
          >
            {{ melding.customer_name }}
          </RouterLink>
          <template v-else>
            {{ melding.customer_name || '–' }}
          </template>
        </dd>
        <template v-if="melding.address">
          <dt>Adres</dt><dd>{{ melding.address }}</dd>
        </template>
        <template v-if="melding.phone">
          <dt>Telefoon</dt><dd><a :href="`tel:${melding.phone.replace(/[^\d+]/g, '')}`">{{ melding.phone }}</a></dd>
        </template>
        <template v-if="melding.email">
          <dt>E-mail</dt><dd><a :href="`mailto:${melding.email}`">{{ melding.email }}</a></dd>
        </template>
        <template v-if="melding.preferred">
          <dt>Voorkeur</dt><dd>{{ melding.preferred }}</dd>
        </template>
        <template v-if="melding.work_order_id">
          <dt>Werkorder</dt>
          <dd>
            <RouterLink :to="{ name: 'workorder', params: { id: melding.work_order_id } }">
              Werkorder openen
            </RouterLink>
          </dd>
        </template>
        <template v-if="melding.handled_by_name">
          <dt>Behandeld door</dt><dd>{{ melding.handled_by_name }}<template v-if="melding.updated_at"> ({{ meldingMoment(melding.updated_at) }})</template></dd>
        </template>
      </dl>

      <h3>Omschrijving van de klant</h3>
      <div class="pt-notes">
        {{ melding.description }}
      </div>

      <template v-if="melding.photos.length > 0">
        <h3>Foto's van de klant</h3>
        <div class="pt-photos">
          <figure
            v-for="(photo, index) in melding.photos"
            :key="photo.id"
          >
            <button
              type="button"
              title="Vergroten"
              @click="enlarge(photo.id, index)"
            >
              <img
                :src="meldingPhotoUrl(melding.id, photo.id, true)"
                :alt="`Foto ${String(index + 1)} bij de melding`"
                loading="lazy"
              >
            </button>
          </figure>
        </div>
      </template>

      <div
        v-if="canMakeWorkOrder"
        class="ml-box flow"
      >
        <h3>Werkorder maken</h3>
        <p class="pt-muted-small">
          Klantgegevens, omschrijving en de foto's gaan mee. De klant ziet de werkorder en de afspraak in zijn portaal.
        </p>
        <UiAlert
          v-if="converting.error.value"
          tone="error"
        >
          {{ converting.error.value }}
        </UiAlert>
        <UiAlert
          v-if="unsaved"
          tone="warning"
        >
          Je reactie of notitie is nog niet opgeslagen. Klik hieronder eerst op Opslaan.
        </UiAlert>
        <div class="ml-actions">
          <label
            v-if="canAssign"
            class="ml-inline"
          >
            Uitvoerder
            <select
              v-model="form.assignee"
              class="input"
            >
              <option value="">Nog niet toewijzen</option>
              <option
                v-for="member in staff"
                :key="member.id"
                :value="member.id"
              >{{ member.name }}</option>
            </select>
          </label>
          <UiButton
            variant="primary"
            :busy="converting.busy.value"
            @click="makeWorkOrder"
          >
            Werkorder maken
          </UiButton>
        </div>
      </div>

      <UiEditArea right="werkorders.bewerken" note>
        <form
          class="ml-stack"
          @submit.prevent="save"
        >
          <h3>Reactie en status</h3>
          <UiAlert
            v-if="saving.error.value"
            tone="error"
          >
            {{ saving.error.value }}
          </UiAlert>
          <UiAlert
            v-else-if="saved"
            tone="success"
          >
            Opgeslagen.
          </UiAlert>
          <label class="ml-field">
            Reactie aan de klant (ziet hij in zijn portaal en per e-mail)
            <textarea
              v-model="form.reply"
              class="input"
              rows="3"
              maxlength="4000"
            />
          </label>
          <label class="ml-field">
            Interne notitie (alleen voor medewerkers)
            <textarea
              v-model="form.note"
              class="input"
              rows="2"
              maxlength="4000"
            />
          </label>
          <div class="ml-actions">
            <label class="ml-inline">
              Status
              <select
                v-model="form.status"
                class="input"
                :disabled="melding.status === 'ingepland' || melding.status === 'ingetrokken'"
              >
                <option
                  v-for="option in statusOptions"
                  :key="option.value"
                  :value="option.value"
                >{{ option.label }}</option>
              </select>
            </label>
            <UiButton
              type="submit"
              variant="primary"
              :busy="saving.busy.value"
            >
              Opslaan
            </UiButton>
          </div>
        </form>
      </UiEditArea>
    </div>
    <PortalPhotoView
      v-if="enlarged"
      :src="enlarged.src"
      :caption="enlarged.caption"
      @close="enlarged = null"
    />
  </PortalModal>
</template>
