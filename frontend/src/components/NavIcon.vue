<script setup lang="ts">
import { computed } from 'vue'

import { NAV_ICONS } from './nav-icons'

/** Icon of a sidebar entry, drawn like in the old app; an unknown name shows the module icon. */
const props = defineProps<{ name?: string }>()

const paths = computed(() => NAV_ICONS[props.name ?? 'module'] ?? NAV_ICONS.module ?? '')
</script>

<template>
  <!-- The paths are static strings from nav-icons.ts, never user input. -->
  <!-- eslint-disable-next-line vue/no-v-html -->
  <svg class="ico" viewBox="0 0 24 24" aria-hidden="true" data-layout-ignore v-html="paths" />
</template>
