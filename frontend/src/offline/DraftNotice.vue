<script setup lang="ts">
import { computed } from 'vue'

import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'

/** "Concept van 10:42 hersteld", with a button to start over (Melding: TAK-0542). Shows nothing without a draft. */
const props = defineProps<{ at: string | null }>()
defineEmits<{ clear: [] }>()

const moment = computed(() => {
  if (props.at === null) return ''
  const at = new Date(props.at)
  const time = at.toLocaleTimeString('nl-NL', { hour: '2-digit', minute: '2-digit' })
  return at.toDateString() === new Date().toDateString() ? time : `${at.toLocaleDateString('nl-NL', { day: 'numeric', month: 'long' })} ${time}`
})
</script>

<template>
  <UiAlert v-if="at !== null">
    <div class="draft">
      <span>Concept van {{ moment }} hersteld.</span>
      <UiButton @click="$emit('clear')">
        Wissen
      </UiButton>
    </div>
  </UiAlert>
</template>

<style scoped>
.draft {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}
</style>
