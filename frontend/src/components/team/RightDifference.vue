<script setup lang="ts">
import { computed } from 'vue'

/** Label at a right that differs from the role of this person, with the way back (Melding: TAK-0350). */
const props = defineProps<{ name: string; keys: readonly string[]; rights: readonly string[]; role: readonly string[] | null; readonly?: boolean }>()

const emit = defineEmits<{ reset: [] }>()

const extra = computed(() => props.role !== null && props.keys.some((key) => props.rights.includes(key) && props.role?.includes(key) === false))
const limited = computed(() => props.role !== null && props.keys.some((key) => !props.rights.includes(key) && props.role?.includes(key) === true))
</script>

<template>
  <span
    v-if="extra || limited"
    class="rd"
  >
    <span
      v-if="extra"
      class="rd-pill rd-extra"
    >+ extra</span>
    <span
      v-if="limited"
      class="rd-pill rd-limited"
    >− beperkt</span>
    <button
      v-if="!readonly"
      type="button"
      class="rd-back"
      :aria-label="`${name}: terug naar rol`"
      @click="emit('reset')"
    >
      Terug naar rol
    </button>
  </span>
</template>

<style scoped>
.rd {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  align-items: center;
  margin-top: 4px;
}

.rd-pill {
  padding: 1px 8px;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
}

.rd-extra {
  color: var(--at-green-dark);
  background: var(--at-green-soft);
}

.rd-limited {
  color: var(--color-text);
  background: var(--color-border);
}

.rd-back {
  min-height: 24px;
  padding: 0;
  border: 0;
  font: inherit;
  font-size: 0.8125rem;
  color: var(--color-accent);
  text-decoration: underline;
  background: none;
  cursor: pointer;
}
</style>
