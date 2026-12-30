<script setup lang="ts">
import { inject, ref, watch } from 'vue'

import { COLLAPSIBLE_CARDS, READ_ONLY } from './collapsible-cards'
import UiHelp from './UiHelp.vue'

/**
 * Card with an optional title (h2) and an actions slot next to it. Below a screen that provides COLLAPSIBLE_CARDS a
 * titled card starts closed (unless `startOpen`) and the title opens and closes it; the content stays mounted, so a form keeps its state.
 */
const props = defineProps<{
  title?: string
  startOpen?: boolean
  /** Explanation of the whole card, behind a "?" next to the title. */
  help?: string
}>()

const collapsing = inject(COLLAPSIBLE_CARDS, null)
const collapsible = collapsing !== null && collapsing.enabled && props.title !== undefined && props.title !== ''
const open = ref(!collapsible || props.startOpen)
// A disabled area switches off a real button, so there the title is a span that acts as one.
const readOnly = inject(READ_ONLY, ref(false))
const bodyId = `ui-card-${Math.random().toString(36).slice(2, 10)}`

watch(() => collapsing?.openAllToken, () => {
  open.value = true
})

defineSlots<{
  default(): unknown
  actions?(): unknown
}>()
</script>

<template>
  <section class="ui-card">
    <header
      v-if="title || $slots.actions"
      class="ui-card__head"
      :class="{ 'ui-card__head--closed': !open }"
    >
      <div
        v-if="title"
        class="ui-card__heading"
      >
        <h2
          class="ui-card__title"
        >
          <component
            :is="readOnly ? 'span' : 'button'"
            v-if="collapsible"
            :type="readOnly ? undefined : 'button'"
            :role="readOnly ? 'button' : undefined"
            :tabindex="readOnly ? 0 : undefined"
            class="ui-card__toggle"
            :aria-expanded="open"
            :aria-controls="bodyId"
            @click="open = !open"
            @keydown.enter="readOnly && (open = !open)"
            @keydown.space="readOnly && ($event.preventDefault(), open = !open)"
          >
            <span
              class="ui-card__chevron"
              aria-hidden="true"
            >{{ open ? '▾' : '▸' }}</span>
            {{ title }}
          </component>
          <template v-else>
            {{ title }}
          </template>
        </h2>
        <UiHelp
          v-if="help"
          :text="help"
        />
      </div>
      <div
        v-if="$slots.actions"
        class="ui-card__actions"
      >
        <slot name="actions" />
      </div>
    </header>
    <div
      v-show="open"
      :id="bodyId"
      class="ui-card__body"
    >
      <slot />
    </div>
  </section>
</template>

<style scoped>
.ui-card {
  min-width: 0;
  padding: 14px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.ui-card__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
  margin-bottom: 12px;
}

.ui-card__head--closed {
  margin-bottom: 0;
}

.ui-card__heading {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 2px;
}

.ui-card__title {
  margin: 0;
  font-size: 15px;
}

.ui-card__toggle {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 32px;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.ui-card__chevron {
  width: 1em;
}

/* Forms, alerts, tables and pagers inside a card get one rhythm instead of touching each other. */
.ui-card__body {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.ui-card__body > :deep(*) {
  margin-block: 0;
}

/* A button placed straight in a card keeps its own width instead of stretching. */
.ui-card__body > :deep(.ui-button) {
  align-self: flex-start;
}

.ui-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
