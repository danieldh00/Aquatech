<script setup lang="ts">
import { RouterLink } from 'vue-router'

/*
 * A row of the mobile app (Melding: TAK-0036) that opens a screen when there is one (`to`), and is plain text when the
 * user may not open it (right or part off).
 */
defineProps<{ to: string | null }>()
</script>

<template>
  <RouterLink
    v-if="to !== null"
    :to="to"
  >
    <slot />
  </RouterLink>
  <div v-else>
    <slot />
  </div>
</template>
