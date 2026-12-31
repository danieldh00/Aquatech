<script setup lang="ts">
import { choosePart, part, PARTS, type Part } from '@/part'

import NavIcon from './NavIcon.vue'

/** The choice between the two parts of the company (Melding: TAK-0621); in the top bar, and in the menu on a narrow screen. */
const options: readonly { key: Part | ''; label: string; icon?: string }[] = [{ key: '', label: 'Beide' }, ...PARTS]
</script>

<template>
  <div
    class="part-switch"
    role="group"
    aria-label="Onderdeel"
  >
    <button
      v-for="option in options"
      :key="option.key"
      type="button"
      :data-part="option.key || 'both'"
      :aria-pressed="part === option.key"
      @click="choosePart(option.key)"
    >
      <NavIcon
        v-if="option.icon"
        :name="option.icon"
      />
      {{ option.label }}
    </button>
  </div>
</template>
