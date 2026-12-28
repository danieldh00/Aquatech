<script setup lang="ts">
import { computed } from 'vue'

import type { GardenArea } from './garden'
import { areaColours } from './planner-app'

/** Small drawing of the garden that follows the sizes while they are typed. */
const props = defineProps<{ areas: GardenArea[]; width: string; length: string }>()

const WIDTH = 333
const HEIGHT = 190
const MARGIN = 26

const view = computed(() => {
  const points = props.areas.flatMap((area) => area.pts)
  const left = Math.min(...points.map((point) => point.x))
  const top = Math.min(...points.map((point) => point.y))
  const right = Math.max(...points.map((point) => point.x))
  const bottom = Math.max(...points.map((point) => point.y))
  const scale = Math.min((WIDTH - 4 * MARGIN) / (right - left), (HEIGHT - 2 * MARGIN) / (bottom - top))
  const x = (value: number): number => WIDTH / 2 + (value - (left + right) / 2) * scale
  const y = (value: number): number => HEIGHT / 2 + (value - (top + bottom) / 2) * scale
  const lawn = props.areas[0]?.pts ?? []
  return {
    shapes: props.areas.map((area) => ({
      name: area.name,
      points: area.pts.map((point) => `${x(point.x).toFixed(1)},${y(point.y).toFixed(1)}`).join(' '),
      ...areaColours(area.type),
    })),
    right: x(right) + MARGIN,
    middle: y(Math.max(...lawn.map((point) => point.y)) / 2),
    bottom: y(bottom) + 18,
  }
})
</script>

<template>
  <svg
    class="guest-preview"
    role="img"
    :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
    :aria-label="`Voorbeeld: gazon van ${width} bij ${length} meter`"
  >
    <polygon
      v-for="shape in view.shapes"
      :key="shape.name"
      :points="shape.points"
      :fill="shape.fill"
      :stroke="shape.stroke"
      stroke-width="2"
    />
    <text
      :x="WIDTH / 2"
      :y="view.bottom"
    >{{ width }} m</text>
    <text
      :x="view.right"
      :y="view.middle"
    >{{ length }} m</text>
  </svg>
</template>
