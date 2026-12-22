<script setup lang="ts">
import { computed } from 'vue'

import type { PlanDrawing } from '@/api/plan-drawing'

/** The drawing of an irrigation plan: areas, heads with their sector and number, and points such as the valve box. */
const props = defineProps<{ drawing: PlanDrawing }>()

const AREA_LABELS: Record<string, string> = { lawn: 'Gazon', bed: 'Border', hedge: 'Haag', planter: 'Plantenbak', wet: 'Mag nat worden', dry: 'Blijft droog' }
const ELEMENT_LABELS: Record<string, [string, string]> = { source: ['W', 'Wateraansluiting'], controller: ['B', 'Beregeningscomputer'], valvebox: ['V', 'Ventielkast'], outlet: ['T', 'Tappunt'] }

/** What is drawn, with a margin, in metres. */
const box = computed(() => {
  const points = [...props.drawing.areas.flatMap((area) => area.points), ...props.drawing.heads.map((head) => [head.x, head.y] as const), ...props.drawing.elements.map((element) => [element.x, element.y] as const)]
  const xs = points.map(([x]) => x)
  const ys = points.map(([, y]) => y)
  const left = Math.min(...xs)
  const top = Math.min(...ys)
  const width = Math.max(...xs) - left
  const height = Math.max(...ys) - top
  const size = Math.max(width, height, 1)
  const margin = size * 0.05
  return { viewBox: [left - margin, top - margin, width + 2 * margin, height + 2 * margin].join(' '), unit: size / 100 }
})

const areaTypes = computed(() => [...new Set(props.drawing.areas.map((area) => area.type))].filter((type) => AREA_LABELS[type] !== undefined))
const elementKinds = computed(() => [...new Set(props.drawing.elements.map((element) => element.kind))].filter((kind) => ELEMENT_LABELS[kind] !== undefined))
const summary = computed(() => `Tekening van het beregeningsplan met ${String(props.drawing.areas.length)} vlakken en ${String(props.drawing.heads.length)} sproeiers`)

/** The sprayed sector of a head: from its left edge clockwise; a full circle has no edges. */
function sector(head: PlanDrawing['heads'][number]): string {
  if (head.r <= 0 || head.arc <= 0) return ''
  const at = (degrees: number): string => {
    const angle = (degrees * Math.PI) / 180
    return `${String(head.x + head.r * Math.cos(angle))} ${String(head.y + head.r * Math.sin(angle))}`
  }
  const radius = `A ${String(head.r)} ${String(head.r)} 0`
  if (head.arc >= 360) return `M ${at(0)} ${radius} 0 1 ${at(180)} ${radius} 0 1 ${at(360)} Z`
  return `M ${String(head.x)} ${String(head.y)} L ${at(head.start)} ${radius} ${head.arc > 180 ? '1' : '0'} 1 ${at(head.start + head.arc)} Z`
}
</script>

<template>
  <figure class="plan-drawing">
    <svg
      :viewBox="box.viewBox"
      role="img"
      :aria-label="summary"
      data-layout-ignore
    >
      <polygon
        v-for="(area, index) in drawing.areas"
        :key="`${area.type}-${index}`"
        :points="area.points.map((point) => point.join(',')).join(' ')"
        :class="['plan-drawing__area', `plan-drawing__area--${area.type}`]"
      />
      <path
        v-for="head in drawing.heads"
        :key="`sector-${head.nr}`"
        :d="sector(head)"
        class="plan-drawing__sector"
      />
      <g
        v-for="head in drawing.heads"
        :key="`head-${head.nr}`"
      >
        <circle
          :cx="head.x"
          :cy="head.y"
          :r="box.unit * 0.8"
          class="plan-drawing__head"
        />
        <text
          :x="head.x + box.unit"
          :y="head.y - box.unit"
          :font-size="box.unit * 2.6"
          class="plan-drawing__nr"
        >{{ head.nr }}</text>
      </g>
      <g
        v-for="(element, index) in drawing.elements"
        :key="`${element.kind}-${index}`"
      >
        <circle
          :cx="element.x"
          :cy="element.y"
          :r="box.unit * 2"
          class="plan-drawing__point"
        />
        <text
          :x="element.x"
          :y="element.y + box.unit * 0.9"
          :font-size="box.unit * 2.6"
          text-anchor="middle"
          class="plan-drawing__letter"
        >{{ ELEMENT_LABELS[element.kind]?.[0] ?? '' }}</text>
      </g>
    </svg>
    <figcaption>
      <span
        v-for="type in areaTypes"
        :key="type"
      ><i :class="['plan-drawing__swatch', `plan-drawing__swatch--${type}`]" />{{ AREA_LABELS[type] }}</span>
      <span
        v-for="kind in elementKinds"
        :key="kind"
      ><b>{{ ELEMENT_LABELS[kind]?.[0] }}</b> {{ ELEMENT_LABELS[kind]?.[1] }}</span>
    </figcaption>
  </figure>
</template>

<style scoped>
.plan-drawing {
  margin: 0;
}

.plan-drawing svg {
  display: block;
  width: 100%;
  max-height: 480px;
}

.plan-drawing__area,
.plan-drawing__sector,
.plan-drawing__head,
.plan-drawing__point {
  vector-effect: non-scaling-stroke;
}

.plan-drawing__area {
  fill: var(--color-column);
  stroke: var(--color-text-muted);
}

.plan-drawing__area--lawn {
  fill: color-mix(in srgb, var(--at-green) 25%, var(--color-surface));
}

.plan-drawing__area--bed,
.plan-drawing__area--hedge,
.plan-drawing__area--planter {
  fill: color-mix(in srgb, var(--at-green) 55%, var(--color-surface));
}

.plan-drawing__sector {
  fill: color-mix(in srgb, var(--at-teal) 22%, transparent);
  stroke: var(--at-teal);
}

.plan-drawing__head {
  fill: var(--at-navy);
}

.plan-drawing__nr {
  fill: var(--color-text);
}

.plan-drawing__point {
  fill: var(--color-surface);
  stroke: var(--at-navy);
}

.plan-drawing__letter {
  fill: var(--at-navy);
  font-weight: 700;
}

.plan-drawing figcaption {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  margin-top: 8px;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.plan-drawing__swatch {
  display: inline-block;
  width: 12px;
  height: 12px;
  margin-right: 6px;
  border: 1px solid var(--color-text-muted);
  background: var(--color-column);
}

.plan-drawing__swatch--lawn {
  background: color-mix(in srgb, var(--at-green) 25%, var(--color-surface));
}

.plan-drawing__swatch--bed,
.plan-drawing__swatch--hedge,
.plan-drawing__swatch--planter {
  background: color-mix(in srgb, var(--at-green) 55%, var(--color-surface));
}
</style>
