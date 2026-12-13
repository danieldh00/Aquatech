<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'
import { RouterLink } from 'vue-router'

/** Head of an orderpick detail screen as in the old app: a "← Terug" button, the number or place as title, a muted note. */
defineProps<{ title: string; backTo: RouteLocationRaw; backLabel?: string; note?: string }>()
</script>

<template>
  <div class="op-head">
    <RouterLink
      class="op-head-back"
      :to="backTo"
    >
      {{ backLabel ?? '← Terug' }}
    </RouterLink>
    <h1>{{ title }}</h1>
    <span
      v-if="note"
      class="op-sub"
    >{{ note }}</span>
  </div>
</template>
