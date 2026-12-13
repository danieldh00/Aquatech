<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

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
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can, moduleOn } from '@/session'

import './meldingen.css'

/**
 * One melding for staff (ADR 0100): what the customer reported, with photos and contact details; the status, the
 * answer the customer sees in the portal (a changed answer is mailed) and an internal note. "Werkorder maken" makes a
 * work order without a quote and copies the photos, visible to the customer.
 */
const route = useRoute()
const router = useRouter()
const id = computed(() => String(route.params.id))
const melding = ref<Melding | null>(null)
const loadError = ref<string | null>(null)
const form = reactive({ status: 'nieuw', reply: '', note: '' })
const saving = useSubmit()
const converting = useSubmit()
const saved = ref(false)

const statusOptions = computed(() => {
  const current = melding.value
  if (current === null || MELDING_STAFF_STATUSES.some((option) => option.value === current.status)) return MELDING_STAFF_STATUSES
  return [{ value: current.status, label: current.status_label }, ...MELDING_STAFF_STATUSES]
})
const canMakeWorkOrder = computed(() => {
  const current = melding.value
  return current !== null && current.work_order_id === null && current.status !== 'ingetrokken' && moduleOn('werkorders') && can('werkorders')
})

/** Puts the stored values in the form. */
function fill(item: Melding): void {
  melding.value = item
  form.status = item.status
  form.reply = item.reply
  form.note = item.note ?? ''
}

onMounted(async () => {
  try {
    fill(await fetchMelding(id.value))
  } catch (error) {
    loadError.value = error instanceof ApiError && error.status === 404 ? 'Deze melding is niet gevonden.' : error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

/** Saves status, answer and note; the server mails the customer when the answer changed. */
async function save(): Promise<void> {
  const current = melding.value
  if (current === null) return
  saved.value = false
  const body: { status?: string; reply: string; note: string } = { reply: form.reply, note: form.note }
  if (form.status !== current.status) body.status = form.status
  const done = await saving.run(async () => {
    fill(await updateMelding(current.id, body))
  })
  saved.value = done
}

/** Makes the work order and opens it. */
async function makeWorkOrder(): Promise<void> {
  const current = melding.value
  if (current === null) return
  let workOrderId = ''
  const done = await converting.run(async () => {
    const result = await meldingToWorkOrder(current.id)
    fill(result.request)
    workOrderId = result.work_order_id
  })
  if (done) await router.push({ name: 'workorder', params: { id: workOrderId } })
}
</script>

<template>
  <p class="ml-back">
    <RouterLink :to="{ name: 'meldingen' }">
      Terug naar Meldingen
    </RouterLink>
  </p>

  <UiPageHeader
    :title="melding ? `${melding.number} · ${melding.subject}` : 'Melding'"
    :subtitle="melding ? `${melding.kind_label} van ${melding.customer_name || 'onbekende klant'}${melding.created_at ? ` · ${meldingMoment(melding.created_at)}` : ''}` : undefined"
  >
    <template
      v-if="canMakeWorkOrder"
      #actions
    >
      <UiButton
        variant="primary"
        :busy="converting.busy.value"
        @click="makeWorkOrder"
      >
        Werkorder maken
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="ml-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p v-else-if="melding === null">
      Laden…
    </p>
    <template v-else>
      <UiAlert
        v-if="converting.error.value"
        tone="error"
      >
        {{ converting.error.value }}
      </UiAlert>
      <div class="ml-grid">
        <UiCard title="Melding">
          <div class="ml-actions">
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
          <p class="ml-text">
            {{ melding.description }}
          </p>
          <dl class="ml-facts">
            <template v-if="melding.address">
              <dt>Adres</dt>
              <dd>{{ melding.address }}</dd>
            </template>
            <template v-if="melding.phone">
              <dt>Telefoon</dt>
              <dd><a :href="`tel:${melding.phone}`">{{ melding.phone }}</a></dd>
            </template>
            <template v-if="melding.email">
              <dt>E-mail</dt>
              <dd><a :href="`mailto:${melding.email}`">{{ melding.email }}</a></dd>
            </template>
            <template v-if="melding.preferred">
              <dt>Voorkeur moment</dt>
              <dd>{{ melding.preferred }}</dd>
            </template>
            <template v-if="melding.customer_id && can('klanten')">
              <dt>Klant</dt>
              <dd>
                <RouterLink :to="{ name: 'customer', params: { id: melding.customer_id } }">
                  {{ melding.customer_name }}
                </RouterLink>
              </dd>
            </template>
            <template v-if="melding.work_order_id">
              <dt>Werkorder</dt>
              <dd>
                <RouterLink :to="{ name: 'workorder', params: { id: melding.work_order_id } }">
                  Werkorder openen
                </RouterLink>
              </dd>
            </template>
          </dl>
        </UiCard>

        <UiCard title="Afhandeling">
          <form
            class="ml-stack"
            @submit.prevent="save"
          >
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
            <UiFormGrid :columns="2">
              <UiField
                v-slot="{ id: fieldId, describedBy, invalid }"
                label="Status"
                :error="saving.fieldError('status')"
              >
                <UiSelect
                  :id="fieldId"
                  v-model="form.status"
                  :options="statusOptions"
                  :described-by="describedBy"
                  :invalid="invalid"
                  :disabled="melding.status === 'ingepland' || melding.status === 'ingetrokken'"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId, describedBy, invalid }"
                class="full"
                label="Antwoord aan de klant"
                hint="De klant ziet dit in Mijn portaal en krijgt een mail als het antwoord verandert."
                :error="saving.fieldError('reply')"
              >
                <UiTextarea
                  :id="fieldId"
                  v-model="form.reply"
                  :rows="4"
                  :maxlength="4000"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
              <UiField
                v-slot="{ id: fieldId, describedBy, invalid }"
                class="full"
                label="Interne notitie"
                hint="Alleen voor medewerkers."
                :error="saving.fieldError('note')"
              >
                <UiTextarea
                  :id="fieldId"
                  v-model="form.note"
                  :rows="3"
                  :maxlength="4000"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
            </UiFormGrid>
            <div class="ml-actions">
              <UiButton
                type="submit"
                variant="primary"
                :busy="saving.busy.value"
              >
                Opslaan
              </UiButton>
              <span
                v-if="melding.handled_by_name"
                class="ml-sub"
              >Laatst behandeld door {{ melding.handled_by_name }}</span>
            </div>
          </form>
        </UiCard>
      </div>

      <UiCard title="Foto's">
        <ul
          v-if="melding.photos.length > 0"
          class="ml-photos"
        >
          <li
            v-for="(photo, index) in melding.photos"
            :key="photo.id"
          >
            <a
              class="photo-link"
              :href="meldingPhotoUrl(melding.id, photo.id, false)"
              target="_blank"
              rel="noopener"
            >
              <img
                :src="meldingPhotoUrl(melding.id, photo.id, true)"
                :alt="`Foto ${index + 1} bij de melding`"
                loading="lazy"
              >
            </a>
          </li>
        </ul>
        <p
          v-else
          class="ml-sub"
        >
          De klant heeft geen foto's toegevoegd.
        </p>
      </UiCard>
    </template>
  </div>
</template>
