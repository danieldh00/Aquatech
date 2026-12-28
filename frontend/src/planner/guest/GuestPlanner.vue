<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, shallowRef, useTemplateRef, watch } from 'vue'

import { askConfirm } from '@/components/ui/ask-confirm'

import { gardenAreas, loadForm, saveForm, tapFlow } from './garden'
import PlanStep from './PlanStep.vue'
import { plannerApp, type GuestPlan } from './planner-app'
import SizeStep from './SizeStep.vue'
import StartStep from './StartStep.vue'
import WaterStep from './WaterStep.vue'

/**
 * The planner for a visitor on a phone, step by step (Melding: TAK-0550). The planner core and the drawing screen stay the
 * ones of the planner itself: "Zelf aanpassen" only hides these steps.
 */
type Screen = 'begin' | 'maten' | 'kraan' | 'plan' | 'tekenen'

const TITLES: Record<Screen, string> = { begin: 'Beregening ontwerpen', maten: 'Je tuin', kraan: 'Je water', plan: 'Je plan', tekenen: 'Mijn tuin' }
const PROGRESS: Partial<Record<Screen, number>> = { begin: 1, maten: 2, kraan: 3 }

const app = plannerApp()
const form = ref(loadForm())
const plan = shallowRef<GuestPlan | null>(null)
const screen = ref<Screen>('begin')
const error = ref('')
const root = useTemplateRef<HTMLElement>('root')
/** Does the garden come from the sizes? Otherwise from a picture or the drawing screen. */
let fromSizes = false
/** The plan as the steps made it; differs once the visitor changed something in the drawing. */
let made = ''
/** Did the visitor draw or change this garden himself? Then it is never replaced without a question. */
let own = false
/** How many steps of this visit are in the history of the browser. */
let depth = 0

watch(form, saveForm, { deep: true })

const hasAreas = (): boolean => app.state.areas.length > 0
const changed = (): boolean => app.snapshot() !== made

/** Shows a screen; a plan that is not there yet leads to the step that makes it. */
function show(next: Screen): void {
  const target = next === 'plan' && !hasAreas() ? 'begin' : next
  if (target === 'plan') plan.value = app.guestPlan()
  if (target !== 'begin') error.value = ''
  screen.value = target
  document.body.classList.toggle('guest-steps', target !== 'tekenen')
  void nextTick(() => {
    if (target === 'tekenen') {
      app.editor.resize()
      app.editor.fit()
    } else root.value?.querySelector('h1')?.focus()
  })
}

function go(next: Screen): void {
  depth += 1
  history.pushState({ guestScreen: next, guestDepth: depth }, '')
  show(next)
}

/** One screen back: through the history when this visit has one, so the button of the phone does the same. */
function back(): void {
  if (depth > 0) {
    history.back()
    return
  }
  if (screen.value === 'begin') window.location.assign('/')
  else show(screen.value === 'tekenen' && hasAreas() ? 'plan' : 'begin')
}

function onHistory(event: PopStateEvent): void {
  const state = event.state as { guestScreen?: Screen; guestDepth?: number } | null
  depth = state?.guestDepth ?? 0
  show(state?.guestScreen ?? 'begin')
}

/** Starting again throws away a plan the visitor worked on: ask first. */
async function mayReplace(): Promise<boolean> {
  return !hasAreas() || (!own && !changed()) || askConfirm({
    title: 'Opnieuw beginnen?',
    text: 'Je maakt een nieuw plan. De tuin die je nu hebt, vervalt.',
    confirm: 'Opnieuw beginnen',
    danger: true,
  })
}

/** Shows that the planner is working before the calculation holds up the page. */
async function calculate(work: () => void): Promise<void> {
  app.busy('Sproeiers en leidingen plaatsen…')
  await app.publicCatalog
  await new Promise((resolve) => { setTimeout(resolve, 30) })
  try {
    work()
    made = app.snapshot()
  } finally {
    app.busy(null)
  }
}

function choose(choice: 'maten' | 'tekenen'): void {
  if (choice === 'maten') {
    go('maten')
    return
  }
  app.showStep(1)
  go('tekenen')
}

async function photo(file: File): Promise<void> {
  if (!(await mayReplace())) return
  error.value = ''
  app.designGarden([], tapFlow(form.value) ?? app.state.settings.flow)
  await app.publicCatalog
  await app.loadBackground(file, { concept: true })
  made = app.snapshot()
  own = false
  if (!app.state.areas.some((area) => area.type === 'lawn')) {
    error.value = 'We herkennen geen gazon op deze afbeelding. Vul de maten in of teken je tuin zelf.'
    return
  }
  fromSizes = false
  go('kraan')
}

async function sized(): Promise<void> {
  if (!(await mayReplace())) return
  fromSizes = true
  go('kraan')
}

async function finish(): Promise<void> {
  const flow = tapFlow(form.value)
  if (flow === null) return
  const areas = fromSizes ? gardenAreas(form.value) : null
  const edited = areas === null && changed()
  const keepHeads = edited && app.state.sprinklers.length > 0
  await calculate(() => {
    if (areas) app.designGarden(areas, flow)
    else app.setWater(flow, keepHeads)
  })
  // Sprinklers that were kept stay the work of the visitor, also at the next calculation.
  if (keepHeads) made = ''
  own = areas === null && (own || edited)
  // A next look at the tap must not throw away what the visitor changes in the drawing.
  fromSizes = false
  go('plan')
}

function adjust(): void {
  app.showStep(1)
  go('tekenen')
}

onMounted(() => {
  app.guest = {
    refresh: () => { if (screen.value === 'plan') plan.value = app.guestPlan() },
    restart: () => { if (screen.value !== 'begin') go('begin') },
    back,
    finish: () => { fromSizes = false; go('kraan') },
  }
  window.addEventListener('popstate', onHistory)
  const first = hasAreas() ? (app.state.sprinklers.length > 0 ? 'plan' : 'tekenen') : 'begin'
  history.replaceState({ guestScreen: first, guestDepth: 0 }, '')
  // The planner drew its panel before these steps were there: show it again with the buttons for a visitor.
  if (first === 'tekenen') app.showStep(1)
  show(first)
})
onBeforeUnmount(() => { window.removeEventListener('popstate', onHistory) })
</script>

<template>
  <div
    ref="root"
    class="guest-step"
  >
    <header class="guest-top">
      <button
        class="guest-back-button"
        type="button"
        :aria-label="screen === 'begin' ? 'Terug naar de webshop' : 'Terug'"
        @click="back"
      >
        <svg
          width="24"
          height="24"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
        ><path d="M15 5l-7 7 7 7" /></svg>
      </button>
      <strong>{{ TITLES[screen] }}</strong>
    </header>
    <div
      v-if="PROGRESS[screen]"
      class="guest-progress"
      role="img"
      :aria-label="`Stap ${PROGRESS[screen]} van 3`"
    >
      <span
        v-for="step in 3"
        :key="step"
        :class="{ 'is-done': step <= (PROGRESS[screen] ?? 0) }"
      />
    </div>
    <StartStep
      v-if="screen === 'begin'"
      :error="error"
      @choose="choose"
      @photo="photo"
    />
    <SizeStep
      v-else-if="screen === 'maten'"
      v-model="form"
      @next="sized"
    />
    <WaterStep
      v-else-if="screen === 'kraan'"
      v-model="form"
      @next="finish"
    />
    <PlanStep
      v-else-if="screen === 'plan' && plan"
      :plan="plan"
      :average-tap="!form.tapKnown"
      @adjust="adjust"
      @quote="app.openSubmit()"
    />
  </div>
</template>
