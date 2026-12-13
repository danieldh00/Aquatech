<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { bodyForEditor, bodyForServer } from './content-model'

/**
 * The text block of the page editor: an editable area as in the old screen. It is filled once with the stored HTML
 * (sanitized by the server; own pictures get a Beheer address) and reports every change; the server sanitizes again on
 * saving. Pasting keeps only plain text, so no layout from other programs comes along.
 */
const props = defineProps<{ modelValue: string }>()

const emit = defineEmits<{ 'update:modelValue': [value: string], focused: [element: HTMLElement] }>()

const area = ref<HTMLElement | null>(null)

onMounted(() => {
  if (area.value) area.value.innerHTML = bodyForEditor(props.modelValue)
})

function changed(): void {
  if (area.value) emit('update:modelValue', bodyForServer(area.value.innerHTML))
}

function paste(event: ClipboardEvent): void {
  event.preventDefault()
  // execCommand is the only way to paste into an editable area with undo; the old screen did the same.
  // eslint-disable-next-line @typescript-eslint/no-deprecated
  document.execCommand('insertText', false, event.clipboardData?.getData('text/plain') ?? '')
}

function focus(): void {
  if (area.value) emit('focused', area.value)
}

defineExpose({ changed })
</script>

<template>
  <div
    ref="area"
    class="sc-editor"
    contenteditable="true"
    role="textbox"
    aria-multiline="true"
    aria-label="Tekst"
    @input="changed"
    @paste="paste"
    @focusin="focus"
  />
</template>
