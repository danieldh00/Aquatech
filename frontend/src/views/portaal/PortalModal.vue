<script setup lang="ts">
import { onMounted, useTemplateRef } from 'vue'

/**
 * The window of the old portal (`.modal` + `.modal-card`): a white card on a dimmed page with a cross at the top right.
 * It sits on the native <dialog>, so focus stays inside and Escape closes; a click beside the card closes it too.
 */
const props = defineProps<{ label: string; wide?: boolean }>()
const emit = defineEmits<{ close: [] }>()
const dialog = useTemplateRef<HTMLDialogElement>('dialog')

onMounted(() => {
  const element = dialog.value
  if (!element) return
  // jsdom has no showModal; the attribute alone shows the window there.
  if (typeof element.showModal === 'function') element.showModal()
  else element.setAttribute('open', '')
})

/** A click on the backdrop lands on the dialog element itself. */
function onClick(event: MouseEvent): void {
  if (event.target === dialog.value) emit('close')
}
</script>

<template>
  <dialog
    ref="dialog"
    class="pt-modal"
    :class="{ 'pt-modal--wide': props.wide === true }"
    :aria-label="props.label"
    @cancel.prevent="emit('close')"
    @click="onClick"
  >
    <div class="pt-modal__card">
      <button
        type="button"
        class="pt-modal__close"
        aria-label="Sluiten"
        @click="emit('close')"
      >
        ✕
      </button>
      <slot />
    </div>
  </dialog>
</template>

<style scoped>
.pt-modal {
  width: min(720px, calc(100vw - 32px));
  max-width: none;
  max-height: none;
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--color-text);
  overflow: visible;
}

.pt-modal--wide {
  width: min(900px, calc(100vw - 32px));
}

.pt-modal::backdrop {
  background: rgb(0 0 0 / 35%);
}

.pt-modal__card {
  position: relative;
  max-height: 88vh;
  padding: 20px 24px;
  overflow-y: auto;
  border-radius: 12px;
  background: var(--color-surface);
}

.pt-modal__close {
  position: absolute;
  top: 10px;
  right: 10px;
  min-width: 24px;
  min-height: 24px;
  padding: 2px 8px;
  border: 0;
  background: transparent;
  color: var(--color-text);
  font: inherit;
  cursor: pointer;
}
</style>
