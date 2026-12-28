<script setup lang="ts">
import { computed } from 'vue'

import type { CountLocation } from '@/api/stock-counts'

/**
 * Choose the locations of a new count from the ones that have articles, with how many (Melding: TAK-0543). Nothing chosen
 * means every location; '' is the choice "Zonder locatie".
 */
const props = defineProps<{ locations: readonly CountLocation[] | null; error?: string | undefined }>()
const model = defineModel<string[]>({ default: () => [] })

const total = computed(() => (props.locations ?? []).filter((item) => model.value.includes(item.location)).reduce((sum, item) => sum + item.articles, 0))

function toggle(location: string): void {
  model.value = model.value.includes(location) ? model.value.filter((chosen) => chosen !== location) : [...model.value, location]
}

function articles(count: number): string {
  return `${String(count)} ${count === 1 ? 'artikel' : 'artikelen'}`
}
</script>

<template>
  <fieldset class="location-field">
    <legend>Locaties</legend>
    <ul
      v-if="locations !== null && locations.length > 0"
      class="location-pick"
    >
      <li
        v-for="item in locations"
        :key="item.location"
      >
        <label class="choice">
          <input
            type="checkbox"
            :checked="model.includes(item.location)"
            @change="toggle(item.location)"
          >
          <span class="choice__name">{{ item.location === '' ? 'Zonder locatie' : item.location }}</span>
          <span class="choice__count">{{ articles(item.articles) }}</span>
        </label>
      </li>
    </ul>
    <p class="hint">
      {{ model.length === 0 ? 'Niets gekozen = alle locaties.' : `${model.length} gekozen, ${articles(total)}.` }}
    </p>
    <p
      v-if="error"
      class="error"
      role="alert"
    >
      {{ error }}
    </p>
  </fieldset>
</template>

<style scoped>
.location-field {
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.location-field legend {
  margin-bottom: 4px;
  padding: 0;
  font-size: 0.875rem;
  font-weight: 600;
}

.hint {
  margin: 4px 0 0;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.error {
  margin: 4px 0 0;
  color: var(--color-danger);
  font-size: 0.875rem;
}

.location-pick {
  max-height: 14rem;
  margin: 0;
  padding: 4px;
  overflow-y: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  list-style: none;
}

.choice {
  display: flex;
  gap: 8px;
  align-items: center;
  min-height: 32px;
  padding: 2px 6px;
  cursor: pointer;
}

.choice__name {
  flex: 1 1 auto;
  min-width: 0;
  overflow-wrap: anywhere;
}

.choice__count {
  color: var(--color-text-muted);
}
</style>
