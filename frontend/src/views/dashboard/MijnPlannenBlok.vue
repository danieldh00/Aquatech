<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchPlans, type PlanRow } from '@/api/plans'
import NavIcon from '@/components/NavIcon.vue'
import { session } from '@/session'

import { recentPlanOf, type RecentPlan } from './recent-plan'

import './dashboard.css'

/* Blocks "Verder werken" (last draft of the planner in this browser) and "Mijn plannen" (own plans on the server, six at most), like the old dashboard. */
const PLANNER = '/app/beregening/'
const recent = ref<RecentPlan | null>(null)
const plans = ref<PlanRow[]>([])

const dateFormat = new Intl.DateTimeFormat('nl-NL', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })

/** "customer · address · gewijzigd 22 okt 2026 10:15" under the title of a plan. */
function planDescription(plan: PlanRow): string {
  const parts = [plan.customer, plan.address].filter((part) => part !== '')
  if (plan.updatedAt !== null) parts.push(`gewijzigd ${dateFormat.format(new Date(plan.updatedAt))}`)
  return parts.join(' · ')
}

onMounted(async () => {
  if (session.user !== null) recent.value = recentPlanOf(localStorage, `${session.user.id}@`)
  try {
    plans.value = (await fetchPlans({ all: false })).items.slice(0, 6)
  } catch {
    plans.value = []
  }
})
</script>

<template>
  <section
    v-if="recent !== null"
    class="recent"
  >
    <h2>Verder werken</h2>
    <a
      class="tile recent-tile"
      :href="PLANNER"
    >
      <span class="tile-icon"><NavIcon name="sprinkler" /></span>
      <span class="tile-text">
        <span class="tile-title">{{ recent.name }}</span>
        <span class="tile-desc">{{ recent.description }}</span>
      </span>
    </a>
  </section>
  <section
    v-if="plans.length > 0"
    class="myplans"
  >
    <h2>
      Mijn plannen <RouterLink
        class="h2-link"
        to="/plannen"
      >
        Alle plannen →
      </RouterLink>
    </h2>
    <div class="tiles">
      <a
        v-for="plan in plans"
        :key="plan.id"
        class="tile"
        :href="`${PLANNER}?plan=${encodeURIComponent(plan.id)}`"
      >
        <span class="tile-icon"><NavIcon name="sprinkler" /></span>
        <span class="tile-text">
          <span class="tile-title">{{ plan.title }}</span>
          <span class="tile-desc">{{ planDescription(plan) }}</span>
        </span>
      </a>
    </div>
  </section>
</template>
