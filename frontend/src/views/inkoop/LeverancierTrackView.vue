<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'

import { ApiError, ApiValidationError } from '@/api/errors'
import { fetchTrackedOrder, sendTracking, trackingToken, type TrackedOrder } from '@/api/supplierTracking'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

/**
 * The page a supplier opens from the purchase order mail to enter tracking links (Melding: TAK-0650). English, without
 * sign-in. It shows only our name and our order number, and never what was sent before.
 */

const MAX = 10

const token = trackingToken(location.hash)
const order = ref<TrackedOrder | null>(null)
const loading = ref(true)
const loadError = ref('')
let rows = 0
const row = (): { id: number; link: string } => ({ id: ++rows, link: '' })
const parcels = ref([row()])
const errors = ref<Record<number, string>>({})
const error = ref('')
const busy = ref(false)
const sent = ref(false)

const INVALID = 'This link does not work any more. Please ask us for a new one.'

function textOf(problem: unknown): string {
  const status = problem instanceof ApiError ? problem.status : 0
  if (status === 404) return INVALID
  if (status === 409) return 'This order already has the maximum number of parcels. Please contact us.'
  return status === 429 ? 'Too many attempts. Please wait a minute and try again.' : 'Something went wrong. Please check your connection and try again.'
}

onMounted(async () => {
  document.title = 'Tracking'
  try {
    if (token === null) loadError.value = INVALID
    else order.value = await fetchTrackedOrder(token)
  } catch (problem) {
    loadError.value = textOf(problem)
  } finally {
    loading.value = false
  }
})

async function add(): Promise<void> {
  parcels.value.push(row())
  await nextTick()
  document.querySelectorAll<HTMLInputElement>('.track input').item(parcels.value.length - 1).focus()
}

async function send(): Promise<void> {
  if (busy.value || token === null) return
  error.value = ''
  errors.value = {}
  const filled = parcels.value.map((parcel, index) => ({ link: parcel.link.trim(), index })).filter((parcel) => parcel.link !== '')
  if (filled.length === 0) {
    errors.value = { 0: 'Paste a tracking link.' }
    return
  }
  for (const parcel of filled) if (!/^https:\/\/[^/\s]+\.[^/\s]+/i.test(parcel.link)) errors.value[parcel.index] = 'This is not a valid link. It must start with https://'
  if (Object.keys(errors.value).length > 0) return
  busy.value = true
  try {
    await sendTracking(token, filled.map((parcel) => parcel.link))
    sent.value = true
  } catch (problem) {
    if (problem instanceof ApiValidationError) {
      filled.forEach((parcel, position) => {
        const message = problem.fieldErrors[`links.${String(position)}`]?.[0]
        if (message !== undefined) errors.value[parcel.index] = message
      })
      if (Object.keys(errors.value).length === 0) error.value = 'Please check the links and try again.'
    } else {
      error.value = textOf(problem)
    }
  } finally {
    busy.value = false
  }
}

function again(): void {
  parcels.value = [row()]
  sent.value = false
}
</script>

<template>
  <div
    class="track"
    lang="en"
  >
    <header
      v-if="order"
      class="track__bar"
    >
      {{ order.company }}
    </header>
    <main class="track__main">
      <p
        v-if="loading"
        role="status"
      >
        Loading…
      </p>
      <UiCard v-else-if="order === null">
        <h1>Tracking</h1>
        <UiAlert tone="error">
          {{ loadError }}
        </UiAlert>
      </UiCard>
      <UiCard v-else>
        <h1>Tracking for purchase order {{ order.number }}</h1>
        <template v-if="sent">
          <UiAlert tone="success">
            Thank you. We received your tracking.
          </UiAlert>
          <p>You can use the link in our email again when another parcel leaves later.</p>
          <UiButton @click="again">
            Add another parcel
          </UiButton>
        </template>
        <form
          v-else
          novalidate
          @submit.prevent="send"
        >
          <p>Paste one tracking link per parcel.</p>
          <UiField
            v-for="(parcel, index) in parcels"
            :key="parcel.id"
            v-slot="{ id, describedBy, invalid }"
            :label="`Parcel ${index + 1}`"
            :error="errors[index]"
          >
            <UiInput
              :id="id"
              v-model="parcel.link"
              type="url"
              inputmode="url"
              maxlength="500"
              placeholder="https://"
              autocomplete="off"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiButton
            v-if="parcels.length < MAX"
            @click="add"
          >
            + Add another parcel
          </UiButton>
          <UiAlert
            v-if="error"
            tone="error"
          >
            {{ error }}
          </UiAlert>
          <UiButton
            type="submit"
            variant="primary"
            :busy="busy"
          >
            Send tracking
          </UiButton>
        </form>
      </UiCard>
    </main>
  </div>
</template>

<style scoped>
.track__bar {
  padding: 16px 20px;
  background: var(--at-navy);
  color: #fff;
  font-weight: 600;
}

.track__main {
  max-width: 600px;
  margin: 0 auto;
  padding: 24px 16px;
}

.track h1 {
  margin: 0 0 12px;
  font-size: 1.3rem;
  overflow-wrap: anywhere;
}

.track form {
  display: grid;
  gap: 16px;
  justify-items: start;
}

.track form > :deep(.ui-field),
.track form > :deep(.ui-alert) {
  width: 100%;
}

.track form p {
  margin: 0;
}
</style>
