<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted } from 'vue'
import { useRouter } from 'vue-router'

import { TASK_RIGHTS } from '@/navigation'
import { can, moduleOn, session } from '@/session'

import NieuwsMelding from './dashboard/NieuwsMelding.vue'
import TakenBlok from './dashboard/TakenBlok.vue'

import './dashboard/dashboard.css'

// Block Vandaag (ADR 0081) in its own chunk: only installers and planners with module Werkorders load it.
const TodayBlock = defineAsyncComponent(() => import('./werkorders/VandaagBlok.vue'))
const showToday = can('werkorders.inzien') && moduleOn('werkorders')

// Block KPI's (ADR 0119) in its own chunk: only administrators with the module dashboard-cijfers load it.
const KpiBlock = defineAsyncComponent(() => import('./dashboard/KpiBlok.vue'))
const showKpis = can('rapportages.inzien') && moduleOn('dashboard-cijfers')
const showTasks = can(TASK_RIGHTS) && moduleOn('dashboard-taken')

const MijnPlannenBlok = defineAsyncComponent(() => import('./dashboard/MijnPlannenBlok.vue'))
const showPlans = can('plannen.inzien') && moduleOn('plannen')

/** The first visit of the overview in a tab goes to the start page of Mijn profiel, once per tab (like the old app). */
const router = useRouter()
onMounted(() => {
  const startPage = session.user?.start_page ?? ''
  if (!/^[a-z0-9-]{1,40}$/.test(startPage)) return
  try {
    if (sessionStorage.getItem('aquatech_start_page_done') !== null) return
    sessionStorage.setItem('aquatech_start_page_done', '1')
  } catch {
    return
  }
  void router.replace({ path: `/${startPage}` })
})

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
