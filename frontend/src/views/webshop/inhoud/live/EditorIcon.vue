<script setup lang="ts">
import { ICONS, type IconName } from './icons'

/** A line icon of the page editor; the button around it carries the name. */
defineProps<{ name: IconName }>()
</script>

<template>
  <svg
    class="edit-icon"
    :class="{ bold: name === 'grip' }"
    viewBox="0 0 24 24"
    aria-hidden="true"
  ><path
    v-for="path in ICONS[name]"
    :key="path"
    :d="path"
  /></svg>
</template>
