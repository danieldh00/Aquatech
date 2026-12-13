<script setup lang="ts">
import { RouterLink } from 'vue-router'

import type { NavItem } from '@/navigation'

/** One entry of the sidebar: a link inside the app, or a plain link (full page load) for a page outside it, like the planner. */
defineProps<{ item: NavItem }>()
</script>

<template>
  <RouterLink
    v-if="item.to !== undefined"
    :to="item.to"
  >
    <slot />
  </RouterLink>
  <a
    v-else
    :href="item.href"
  >
    <slot />
  </a>
</template>
