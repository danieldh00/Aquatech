<script setup lang="ts">
import { onMounted, useTemplateRef, watch } from 'vue'

/** Modal dialog on the native <dialog>: focus trap and focus return come from the browser. */
const props = defineProps<{ title: string }>()

defineSlots<{ default(): unknown; actions?(): unknown }>()

const open = defineModel<boolean>('open', { default: false })
const dialog = useTemplateRef<HTMLDialogElement>('dialog')

/** Brings the native dialog in line with the `open` model. */
function sync(): void {
  const element = dialog.value
  if (!element) return
  if (open.value && !element.open) element.showModal()
  if (!open.value && element.open) element.close()
}

/** Escape asks to close: the model decides, so a parent can keep the dialog open. */
function onCancel(event: Event): void {
  event.preventDefault()
  open.value = false
}

/** A click on the backdrop lands on the dialog element itself, not on its content. */
function onClick(event: MouseEvent): void {
  if (event.target === dialog.value) open.value = false
}

onMounted(sync)
watch(open, sync)
</script>

<template>
  <dialog
    ref="dialog"
    class="ui-dialog"
    :aria-label="props.title"
    @cancel="onCancel"
    @close="open = false"
    @click="onClick"
  >
    <div class="ui-dialog__body">
      <h2 class="ui-dialog__title">
        {{ title }}
      </h2>
      <slot />
      <div
        v-if="$slots.actions"
        class="ui-dialog__actions"
      >
        <slot name="actions" />
      </div>
    </div>
  </dialog>
</template>

<style scoped>
.ui-dialog {
  width: min(32rem, calc(100vw - 32px));
  padding: 0;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  color: var(--color-text);
}

.ui-dialog::backdrop {
  background: color-mix(in srgb, var(--color-text) 50%, transparent);
}

.ui-dialog__body {
  padding: 20px 24px;
}

.ui-dialog__title {
  margin: 0 0 12px;
  font-size: 1.125rem;
}

.ui-dialog__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 16px;
}
</style>
