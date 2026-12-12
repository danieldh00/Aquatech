<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchMyDay, workOrderDate, type MyDay } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'

import './workorders.css'

/**
 * Block Vandaag on the start screen (ADR 0081): the work orders of the signed-in installer for today, with time,
 * address, contact, the work instructions and the number of photos, and the next one when today is empty.
 */
const day = ref<MyDay | null>(null)
const loadError = ref<string | null>(null)

onMounted(async () => {
  try {
    day.value = await fetchMyDay()
  } catch {
    loadError.value = 'Je werk van vandaag kon niet worden geladen.'
  }
})
</script>

<template>
  <UiCard title="Vandaag">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <p
      v-else-if="day === null"
      class="wo-sub"
    >
      Laden…
    </p>
    <template v-else>
      <ul
        v-if="day.items.length > 0"
        class="wo-steps"
      >
        <li
          v-for="item in day.items"
          :key="item.id"
          class="wo-today"
        >
          <RouterLink
            :to="{ name: 'workorder', params: { id: item.id } }"
            class="wo-name"
          >
            <template v-if="item.start_time">{{ item.start_time }} · </template>{{ item.number }} · {{ item.title || 'Zonder omschrijving' }}
          </RouterLink>
          <span class="wo-sub">
            <template v-if="item.total_days > 1">Dag {{ item.day_number }} van {{ item.total_days }} · </template>{{ [item.customer_name, item.address].filter(Boolean).join(' · ') }}
          </span>
          <span
            v-if="item.contact || item.phone"
            class="wo-sub"
          >
            {{ item.contact }}<template v-if="item.phone">
              <template v-if="item.contact"> · </template><a :href="`tel:${item.phone}`">{{ item.phone }}</a>
            </template>
          </span>
          <span
            v-if="item.instructions"
            class="wo-sub"
          >{{ item.instructions }}</span>
          <span
            v-if="item.photos > 0"
            class="wo-sub"
          >{{ item.photos }} foto's</span>
        </li>
      </ul>
      <p
        v-else
        class="wo-sub"
      >
        Vandaag staat er niets voor je gepland.<template v-if="day.next">
          Volgende:
          <RouterLink :to="{ name: 'workorder', params: { id: day.next.id } }">
            {{ day.next.number }} op {{ workOrderDate(day.next.planned_date) }}
          </RouterLink>.
        </template>
      </p>
    </template>
  </UiCard>
</template>
