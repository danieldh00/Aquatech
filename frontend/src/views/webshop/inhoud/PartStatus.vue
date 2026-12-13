<script setup lang="ts">
import { computed } from 'vue'

import { partStatus } from './content-model'

/** The status line above a part: Live or Concept, when it was published and whether there are unpublished changes. */
const props = defineProps<{ hasDraft: boolean, publishedAt: string | null, isDefault: boolean, isNew?: boolean }>()

const status = computed(() => partStatus({ has_draft: props.hasDraft, published_at: props.publishedAt, is_default: props.isDefault, isNew: props.isNew }))
</script>

<template>
  <p class="sc-status">
    <span
      class="sc-badge"
      :class="status.live ? 'live' : 'draft'"
    >{{ status.live ? 'Live' : 'Concept' }}</span>
    {{ status.text }}<template v-if="hasDraft">
      · <b>er zijn wijzigingen die nog niet live staan</b>
    </template>
  </p>
</template>
