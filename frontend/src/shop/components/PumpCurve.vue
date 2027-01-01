<script setup lang="ts">
// The section Pompcurve of a product (Melding: TAK-0637): the chart with the shown pump in blue and the other pumps of its flow
// group in grey, and the points of the shown pump as a table.
import type { PumpCurveSeries } from '../model'
import { dutchNumber, flowGroup } from '../pump-curve'
import PumpCurveChart from './PumpCurveChart.vue'

const props = defineProps<{ series: PumpCurveSeries[] }>()
const curves = flowGroup(props.series)
const points = curves.find(({ current }) => current)?.points ?? []
const label = 'Grafiek met de opvoerhoogte van de gekozen pomp bij elke capaciteit. De punten staan in de tabel hieronder.'
</script>

<template>
  <h2>Pompcurve</h2>
<p>Dit is de opgave van de fabrikant.<template v-if="curves.length > 1"> Blauw is de gekozen pomp, grijs zijn de andere pompen met hetzelfde debiet.</template></p>
<div class="pump-curve"><PumpCurveChart class="pump-curve-large" :series="curves" :width="720" :height="380" :label="label" /><PumpCurveChart class="pump-curve-small" :series="curves" :width="340" :height="300" :label="label" /><p class="pump-curve-tip" role="status" hidden></p></div>
<table class="pump-curve-points"><thead><tr><th scope="col">Capaciteit (m³ per uur)</th><th scope="col">Opvoerhoogte (m)</th></tr></thead><tbody><tr v-for="[flow, head] in points" :key="flow"><td>{{ dutchNumber(flow, 1) }}</td><td>{{ dutchNumber(head) }}</td></tr></tbody></table>
</template>
