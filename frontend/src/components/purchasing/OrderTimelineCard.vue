<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { DATE_FIELDS, DATE_LABELS, fetchTimeline, type Milestone, type Timeline } from '@/api/order-timeline'
import { formatDate } from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import OrderPhotosCard from '@/views/orderpick/OrderPhotosCard.vue'

import PurchaseLogbookList from './PurchaseLogbookList.vue'

/**
 * Dates, status and logbook of a purchase order on the pc (Melding: TAK-0036): what the mobile app recorded (status
 * buttons Bevestigd/Gereed/Verzonden, new dates of the supplier, conversations) and the photos of the packing slip,
 * the CMR and damage. Read only: changes are made in the mobile app.
 */
const props = defineProps<{ orderId: string }>()

const MILESTONE_LABELS: Record<Milestone, string> = { bevestigd: 'Bevestigd', gereed: 'Gereed', verzonden: 'Verzonden' }

const timeline = ref<Timeline | null>(null)
const failure = ref('')

async function load(): Promise<void> {
  try {
    timeline.value = await fetchTimeline(props.orderId)
    failure.value = ''
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

onMounted(load)
watch(() => props.orderId, load)
</script>

<template>
  <UiCard title="Datums en logboek">
    <UiAlert
      v-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <div
      v-else-if="timeline"
      class="timeline"
    >
      <div class="timeline-head">
        <dl class="dates">
          <div
            v-for="dateField in DATE_FIELDS"
            :key="dateField"
          >
            <dt>{{ DATE_LABELS[dateField] }}</dt>
            <dd>{{ formatDate(timeline.dates[dateField]) }}</dd>
          </div>
        </dl>
        <UiPill
          v-if="timeline.milestone"
          tone="info"
        >
          {{ MILESTONE_LABELS[timeline.milestone] }}
        </UiPill>
      </div>
      <OrderPhotosCard
        :order-id="orderId"
        base="order"
        :can-add="false"
      />
      <section aria-label="Logboek">
        <h3 class="timeline-title">
          Logboek
        </h3>
        <PurchaseLogbookList
          :events="timeline.events"
          :order-id="orderId"
        />
      </section>
    </div>
  </UiCard>
</template>

<style scoped>
.timeline {
  display: grid;
  gap: 16px;
}

.timeline-head {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: flex-start;
  justify-content: space-between;
}

.dates {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  flex: 1;
  gap: 8px 16px;
  margin: 0;
}

.dates dt {
  font-size: 13px;
  color: var(--color-text-muted);
}

.dates dd {
  margin: 0;
  font-weight: 600;
}

.timeline-title {
  margin: 0 0 8px;
  font-size: 16px;
}
</style>
