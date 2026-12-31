<script setup lang="ts">
import { choosePart, part, PARTS, type Part } from '@/part'

import NavIcon from './NavIcon.vue'

/** The choice between the two parts of the company (Melding: TAK-0621); in the top bar, and in the menu on a narrow screen. */
const options: readonly { key: Part | ''; label: string; icon: string }[] = [{ key: '', label: 'Beide', icon: 'module' }, ...PARTS]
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
      :title="option.label"
      :aria-pressed="part === option.key"
      @click="choosePart(option.key)"
    >
      <NavIcon :name="option.icon" />
      <span>{{ option.label }}</span>
    </button>
  </div>
</template>
