<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'

import { ApiError, ApiValidationError } from '@/api/errors'
import { fetchTrackedOrder, sendTracking, trackingToken, type TrackedOrder, type TrackedParcel } from '@/api/supplierTracking'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'

/**
 * The page a supplier opens from the purchase order mail to enter tracking links (Melding: TAK-0650). English, without
 * sign-in. The tracking number is only asked for when the link does not hold it (TAK-0649). It shows only our name and our order number, and never what was sent before.
 */

const MAX = 10

const token = trackingToken(location.hash)
const order = ref<TrackedOrder | null>(null)
const loading = ref(true)
const loadError = ref('')
let rows = 0
interface Row extends TrackedParcel {
  id: number
  /** The server found no number in the link. */
  ask: boolean
}
const row = (): Row => ({ id: ++rows, link: '', number: '', ask: false })
const parcels = ref([row()])
const errors = ref<Record<number, string>>({})
const numberErrors = ref<Record<number, string>>({})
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
  numberErrors.value = {}
  const filled = parcels.value.map((parcel, index) => ({ link: parcel.link.trim(), number: parcel.ask ? parcel.number.trim() : '', index })).filter((parcel) => parcel.link !== '')
  if (filled.length === 0) {
    errors.value = { 0: 'Paste a tracking link.' }
    return
  }
  for (const parcel of filled) if (!/^https:\/\/[^/\s]+\.[^/\s]+/i.test(parcel.link)) errors.value[parcel.index] = 'This is not a valid link. It must start with https://'
  if (Object.keys(errors.value).length > 0) return
  busy.value = true
  try {
    await sendTracking(token, filled.map(({ link, number }) => ({ link, number })))
    sent.value = true
  } catch (problem) {
    if (problem instanceof ApiValidationError) {
      filled.forEach((parcel, position) => {
        const message = problem.fieldErrors[`parcels.${String(position)}.link`]?.[0]
        if (message !== undefined) errors.value[parcel.index] = message
        const wrong = problem.fieldErrors[`parcels.${String(position)}.number`]?.[0]
        const typed = parcels.value[parcel.index]
        if (wrong === undefined || typed === undefined) return
        numberErrors.value[parcel.index] = wrong
        typed.ask = true
      })
      if (Object.keys(errors.value).length + Object.keys(numberErrors.value).length === 0) error.value = 'Please check the links and try again.'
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
      <p class="track__company">
        {{ order.company }}
      </p>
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
        <p>Paste one tracking link per parcel. We use the tracking number to follow the delivery at the carrier.</p>
        <template
          v-for="(parcel, index) in parcels"
          :key="parcel.id"
        >
        <UiField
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
        <UiField
          v-if="parcel.ask"
          v-slot="{ id, describedBy, invalid }"
          :label="`Tracking number of parcel ${index + 1}`"
          status="It is on the page of the carrier and on the label. Examples: JVGL0612345600000001, JJD000390000000000000, 3SABC123456789."
          :error="numberErrors[index]"
        >
          <UiInput
            :id="id"
            v-model="parcel.number"
            maxlength="60"
            autocomplete="off"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        </template>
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
  </div>
</template>

<style scoped>
.track {
  max-width: 600px;
  margin: 0 auto;
}

.track__company {
  margin: 0 0 4px;
  color: var(--color-text-muted);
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
