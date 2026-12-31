<script setup lang="ts">
import { computed } from 'vue'

/** One row of bars. A bar without a value was not counted; the table on the screen has all numbers. */
const props = defineProps<{ label: string; bars: readonly { name: string; value: number | null }[]; tone: 'green' | 'navy' }>()

const WIDTH = 720
const HEIGHT = 150

const highest = computed(() => Math.max(0, ...props.bars.map((bar) => bar.value ?? 0)))
const shapes = computed(() => {
  const slot = WIDTH / Math.max(1, props.bars.length)
  return props.bars.map((bar, index) => {
    const height = ((bar.value ?? 0) / Math.max(1, highest.value)) * HEIGHT
    const width = Math.max(1, Math.min(36, slot - 3))
    return {
      name: bar.name,
      title: `${bar.name}: ${bar.value === null ? 'niet geteld' : bar.value.toLocaleString('nl-NL')}`,
      x: index * slot + (slot - width) / 2,
      y: HEIGHT - height,
      width,
      height,
    }
  })
})
</script>

<template>
  <svg
    :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
    role="img"
    :aria-label="label"
  >
    <g
      v-for="bar in shapes"
      :key="bar.name"
    >
      <title>{{ bar.title }}</title>
      <rect
        :class="tone"
        :x="bar.x"
        :y="bar.y"
        :width="bar.width"
        :height="bar.height"
        rx="2"
      />
    </g>
  </svg>
  <p class="scale">
    <span>{{ bars[0]?.name }}</span>
    <span>Hoogste: {{ highest.toLocaleString('nl-NL') }}</span>
    <span>{{ bars[bars.length - 1]?.name }}</span>
  </p>
</template>

<style scoped>
svg {
  display: block;
  width: 100%;
  height: auto;
  border-bottom: 1px solid var(--color-border);
}

.green {
  fill: var(--at-green);
}

.navy {
  fill: var(--at-navy);
}

.scale {
  display: flex;
  justify-content: space-between;
  margin: 6px 0 0;
  color: var(--color-text-muted);
  font-size: 0.85rem;
}
</style>
