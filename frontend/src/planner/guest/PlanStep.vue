<script setup lang="ts">
import { onMounted, useTemplateRef, watch } from 'vue'

import { plannerApp, type GuestPlan } from './planner-app'

/** Last step: the drawing, the price and the two ways to go on. */
const props = defineProps<{ plan: GuestPlan; averageTap: boolean }>()
const emit = defineEmits<{ adjust: []; quote: [] }>()

const drawing = useTemplateRef<HTMLCanvasElement>('drawing')
const draw = (): void => { if (drawing.value) plannerApp().editor.drawOn(drawing.value) }
onMounted(draw)
watch(() => props.plan, draw, { flush: 'post' })

const number = (value: number, digits = 0): string => value.toLocaleString('nl-NL', { maximumFractionDigits: digits })
const euro = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' })
</script>

<template>
  <div class="guest-step">
    <div class="guest-main">
      <canvas
        ref="drawing"
        class="guest-drawing"
        role="img"
        aria-label="Tekening van je tuin met sproeiers en leidingen"
      />
      <h1
        class="guest-price"
        tabindex="-1"
      >
        {{ plan.price === null ? 'Je plan is klaar' : euro.format(plan.price) }}
      </h1>
      <p
        v-if="plan.price !== null"
        class="guest-small"
      >
        incl. btw, {{ plan.partial ? 'een deel van het materiaal heeft nog geen prijs' : 'alle materiaal' }}, exclusief bezorgkosten
      </p>
      <dl class="guest-rows">
        <div><dt>Sproeiers</dt><dd>{{ plan.heads }}</dd></div>
        <div><dt>Leiding</dt><dd>{{ number(plan.pipeM) }} m</dd></div>
        <div><dt>Zones</dt><dd>{{ plan.zones }}</dd></div>
        <div><dt>Sproeitijd per beurt</dt><dd>{{ number(plan.minutes) }} min</dd></div>
      </dl>
      <p class="guest-small">
        Gerekend met {{ number(plan.flow, 2) }} m³ water per uur{{ averageTap ? ' (gemiddelde kraan)' : '' }} en een aangenomen waterdruk van {{ number(plan.pressure, 1) }} bar.
      </p>
      <button
        class="guest-button"
        type="button"
        @click="emit('adjust')"
      >
        Zelf aanpassen
      </button>
      <details v-if="plan.rows.length > 0">
        <summary>Hele materiaallijst ({{ plan.rows.length }})</summary>
        <dl class="guest-rows">
          <div
            v-for="row in plan.rows"
            :key="row.code"
          >
            <dt>{{ row.name }}</dt><dd>{{ number(row.qty, 1) }} {{ row.unit }}</dd>
          </div>
        </dl>
      </details>
      <details v-if="plan.warnings.length > 0">
        <summary>Aandachtspunten ({{ plan.warnings.length }})</summary>
        <ul>
          <li
            v-for="warning in plan.warnings"
            :key="warning"
          >
            {{ warning }}
          </li>
        </ul>
      </details>
    </div>
    <div
      v-if="plan.order.length > 0 || plan.quote"
      class="guest-foot"
    >
      <form
        v-if="plan.order.length > 0"
        method="post"
        action="../../winkelwagen/planner/"
      >
        <template
          v-for="line in plan.order"
          :key="line.code"
        >
          <input
            type="hidden"
            :name="`q:${line.code}`"
            :value="line.qty"
          >
          <input
            type="hidden"
            :name="`u:${line.code}`"
            :value="line.unit"
          >
        </template>
        <button
          class="guest-button guest-button--primary"
          type="submit"
        >
          Materiaal bestellen
        </button>
      </form>
      <button
        v-if="plan.quote"
        class="guest-button"
        type="button"
        @click="emit('quote')"
      >
        Offerte voor aanleg aanvragen
      </button>
    </div>
  </div>
</template>
