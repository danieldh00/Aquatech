<script setup lang="ts">
// The line chart of the pump curves in one size (Melding: TAK-0637). pompcurve.js reads data-points and moves the guide.
import type { PumpCurveSeries } from '../model'
import { drawPumpCurves } from '../pump-curve'

const props = defineProps<{ series: PumpCurveSeries[]; width: number; height: number; label: string }>()
const { plot, xTicks, yTicks, curves } = drawPumpCurves(props.series, props.width, props.height)
const shown = curves[curves.length - 1]
</script>

<template>
  <svg :viewBox="`0 0 ${String(width)} ${String(height)}`" role="img" :aria-label="label" :data-points="JSON.stringify(shown?.points)"><line v-for="tick in yTicks" :key="`y${tick.text}`" class="pump-curve-grid" :x1="plot.left" :x2="plot.right" :y1="tick.at" :y2="tick.at" /><text v-for="tick in yTicks" :key="`h${tick.text}`" :x="plot.left - 8" :y="tick.at + 4" text-anchor="end">{{ tick.text }}</text><text v-for="tick in xTicks" :key="`x${tick.text}`" :x="tick.at" :y="plot.bottom + 18" text-anchor="middle">{{ tick.text }}</text><line class="pump-curve-axis" :x1="plot.left" :x2="plot.right" :y1="plot.bottom" :y2="plot.bottom" /><text x="0" y="13">Opvoerhoogte (m)</text><text :x="plot.right" :y="height - 6" text-anchor="end">Capaciteit (m³ per uur)</text><path v-for="curve in curves" :key="curve.path" :class="curve.current ? 'pump-curve-line current' : 'pump-curve-line'" :d="curve.path" /><circle v-for="[flow, , x, y] in shown?.points" :key="flow" class="pump-curve-dot" :cx="x" :cy="y" r="5" /><template v-for="curve in curves" :key="curve.path"><path v-if="curve.leader" class="pump-curve-leader" :d="curve.leader" /><text v-if="curve.label" :class="curve.current ? 'pump-curve-name current' : 'pump-curve-name'" :x="curve.name.x" :y="curve.name.y" :text-anchor="curve.name.anchor">{{ curve.label }}</text></template><line class="pump-curve-guide" hidden :y1="plot.top" :y2="plot.bottom" /><circle class="pump-curve-dot pump-curve-mark" hidden r="7" /></svg>
</template>
