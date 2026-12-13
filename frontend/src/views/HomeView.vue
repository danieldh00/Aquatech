<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'

import { can, moduleOn, session } from '@/session'

import MijnPlannenBlok from './dashboard/MijnPlannenBlok.vue'
import NieuwsMelding from './dashboard/NieuwsMelding.vue'
import TakenBlok from './dashboard/TakenBlok.vue'

import './dashboard/dashboard.css'

// Block Vandaag (ADR 0081) in its own chunk: only installers and planners with module Werkorders load it.
const TodayBlock = defineAsyncComponent(() => import('./werkorders/VandaagBlok.vue'))
const showToday = can('werkorders') && moduleOn('werkorders')

// Block KPI's (ADR 0119) in its own chunk: only administrators with the module dashboard-cijfers load it.
const KpiBlock = defineAsyncComponent(() => import('./dashboard/KpiBlok.vue'))
const showKpis = can('beheer') && moduleOn('dashboard-cijfers')
const showTasks = (can('beheer') || can('voorraad') || can('planning')) && moduleOn('dashboard-taken')

const showPlans = can('plannen') && moduleOn('plannen')

/** "Goedemorgen, Bea" for those who see their day (like the old app); others get "Overzicht". */
const title = computed(() => {
  if (!showToday) return 'Overzicht'
  const hour = Number(new Date().toLocaleString('nl-NL', { hour: 'numeric', hour12: false, timeZone: 'Europe/Amsterdam' }))
  const part = hour < 12 ? 'Goedemorgen' : hour < 18 ? 'Goedemiddag' : 'Goedenavond'
  const name = (session.user?.name ?? '').split(' ')[0] ?? ''
  return name === '' ? part : `${part}, ${name}`
})
const intro = computed(() => (showToday ? 'Dit staat er gepland. Kies links een onderdeel om mee te werken.' : 'Kies links een onderdeel om mee te werken.'))
</script>

<template>
  <div class="dash">
    <section class="intro">
      <h1>{{ title }}</h1>
      <p>{{ intro }}</p>
    </section>
    <NieuwsMelding />
    <TodayBlock v-if="showToday" />
    <KpiBlock v-if="showKpis" />
    <TakenBlok v-if="showTasks" />
    <MijnPlannenBlok v-if="showPlans" />
  </div>
</template>
