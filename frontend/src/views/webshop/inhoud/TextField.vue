<script setup lang="ts">
import { useId } from 'vue'

import UiHelp from '@/components/ui/UiHelp.vue'

/** A labelled text field or text box of the content editor, with an optional explanation behind a "?". */
withDefaults(defineProps<{ label: string, modelValue: string, long?: boolean, max?: number, hint?: string, placeholder?: string }>(), { long: false, max: 160, hint: '', placeholder: '' })

const id = useId()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

function update(event: Event): void {
  emit('update:modelValue', (event.target as HTMLInputElement | HTMLTextAreaElement).value)
}
</script>

<template>
  <div class="sc-field">
    <UiHelp
      :id="`${id}-hint`"
      :text="hint"
    >
      <label :for="id">{{ label }}</label>
    </UiHelp>
    <textarea
      v-if="long"
      :id="id"
      :value="modelValue"
      :aria-describedby="hint ? `${id}-hint` : undefined"
      :maxlength="max"
      rows="2"
      @input="update"
    />
    <input
      v-else
      :id="id"
      :value="modelValue"
      :aria-describedby="hint ? `${id}-hint` : undefined"
      :maxlength="max"
      :placeholder="placeholder || undefined"
      autocomplete="off"
      @input="update"
    >
  </div>
</template>
