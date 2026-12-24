<script setup lang="ts">
import { computed, inject, provide, useId } from 'vue'

import { FOLD_PART, FOLD_PARTS } from './fold-parts'
import UiCard from './UiCard.vue'
import UiEditArea from './UiEditArea.vue'
import UiPill from './UiPill.vue'

/**
 * A part of a long screen (Melding: TAK-0472). Below a UiFoldGroup it is one line with a summary that opens on a click; anywhere
 * else it is a plain UiCard. The content stays mounted while closed, so typed input is kept, and the line says so.
 */
const props = defineProps<{
  /** Key in the open parts of the screen, and the id of the element. */
  part: string
  title: string
  summary?: string
  /** Holds input that is not saved yet. */
  changed?: boolean
  /** Holds an error the user has to look at. */
  error?: boolean
  /** Without this right the content is read-only; the line itself can always be opened. */
  right?: string
}>()

defineSlots<{
  default(): unknown
  actions?(): unknown
}>()

const parts = inject(FOLD_PARTS, null)
provide(FOLD_PART, props.part)
const open = computed(() => parts?.has(props.part) === true)
const bodyId = useId()

function toggle(): void {
  if (!parts?.delete(props.part)) parts?.add(props.part)
}
</script>

<template>
  <UiCard
    v-if="parts === null"
    :id="part"
    :title="title"
  >
    <template
      v-if="$slots.actions"
      #actions
    >
      <slot name="actions" />
    </template>
    <slot />
  </UiCard>
  <section
    v-else
    :id="part"
    class="ui-fold"
  >
    <h3 class="ui-fold__head">
      <button
        type="button"
        class="ui-fold__toggle"
        :aria-expanded="open"
        :aria-controls="bodyId"
        @click="toggle"
      >
        <span class="ui-fold__text">
          <span class="ui-fold__title">{{ title }}</span>
          <span
            v-if="summary"
            class="ui-fold__summary"
          >{{ summary }}</span>
        </span>
        <UiPill
          v-if="error"
          tone="danger"
        >
          Controleer
        </UiPill>
        <UiPill
          v-else-if="changed"
          tone="warning"
        >
          Niet opgeslagen
        </UiPill>
        <svg
          class="ui-fold__chevron"
          viewBox="0 0 18 18"
          aria-hidden="true"
        >
          <path d="M4 7l5 5 5-5" />
        </svg>
      </button>
    </h3>
    <div
      v-show="open"
      :id="bodyId"
      class="ui-fold__body"
    >
      <div
        v-if="$slots.actions"
        class="ui-fold__actions"
      >
        <slot name="actions" />
      </div>
      <UiEditArea
        v-if="right"
        :right="right"
      >
        <slot />
      </UiEditArea>
      <slot v-else />
    </div>
  </section>
</template>

<style scoped>
.ui-fold {
  min-width: 0;
  border-top: 1px solid var(--color-border);
}

.ui-fold__head {
  margin: 0;
  font-size: inherit;
  font-weight: inherit;
}

.ui-fold__toggle {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 52px;
  padding: 8px 16px;
  border: 0;
  border-radius: var(--radius-sm);
  background: none;
  color: var(--color-text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.ui-fold__toggle:hover {
  background: var(--color-popup-hover);
}

/* The title in a fixed column with the summary next to it; without room the summary goes below. */
.ui-fold__text {
  display: flex;
  flex: 1;
  flex-wrap: wrap;
  gap: 2px 16px;
  min-width: 0;
}

.ui-fold__title {
  flex: 0 0 220px;
  color: var(--at-navy);
  font-weight: 600;
}

.ui-fold__summary {
  flex: 1 1 200px;
  min-width: 0;
  color: var(--color-text-muted);
  font-size: 14px;
  overflow-wrap: anywhere;
}

.ui-fold__chevron {
  flex: none;
  width: 18px;
  height: 18px;
  fill: none;
  stroke: var(--at-navy);
  stroke-width: 2;
}

.ui-fold__toggle[aria-expanded='true'] .ui-fold__chevron {
  transform: rotate(180deg);
}

/* The same rhythm as the body of a UiCard, also through a UiEditArea, which has no box of its own. */
.ui-fold__body {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 4px 16px 16px;
}

.ui-fold__body > :deep(*),
.ui-fold__body > :deep(.edit-area > *) {
  margin-block: 0;
}

.ui-fold__body > :deep(.ui-button),
.ui-fold__body > :deep(.edit-area > .ui-button) {
  align-self: flex-start;
}

.ui-fold__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
</style>
