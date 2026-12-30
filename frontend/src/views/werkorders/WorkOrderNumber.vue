<script setup lang="ts">
import { computed, inject, onBeforeUnmount, ref, useId, watch } from 'vue'

import { FOLD_PART } from '@/components/ui/fold-parts'
import UiInput from '@/components/ui/UiInput.vue'
import { centsToInput, numberToInput } from '@/utils/money'
import { inputToHundredths } from '@/utils/number-input'

import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/**
 * A number in the plan of a work order: hundredths in the data, Dutch text in the field. The field keeps what was typed,
 * and a text that cannot be read shows a message and stops saving instead of leaving the old number in place unseen.
 */
defineOptions({ inheritAttrs: false })
const props = defineProps<{ modelValue: number | null; money?: boolean; nullable?: boolean; describedBy?: string }>()
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>()

const { unreadableFields } = useWorkOrderEditorContext()
const part = inject(FOLD_PART, '')
const key = useId()
const errorId = `${key}-error`

const format = (value: number | null): string => (props.money ? centsToInput(value) : numberToInput(value))

/** What the text stands for; undefined when it cannot be read. */
function read(value: string): number | null | undefined {
  const number = inputToHundredths(value.replace('€', ''))
  if (number === null) return props.nullable ? null : 0
  return number !== undefined && number >= 0 ? number : undefined
}

const text = ref(format(props.modelValue))
const invalid = computed(() => read(text.value) === undefined)
const descriptions = computed(() => [props.describedBy, invalid.value ? errorId : ''].filter(Boolean).join(' ') || undefined)

// A number that changes from outside (after saving, or another work order) replaces the text. Some cards
// pass 0 as empty, so those two count as the same number; otherwise the "0" of "0,5" would disappear while typing.
watch(() => props.modelValue, (value) => {
  const shown = read(text.value)
  if (shown === undefined || (shown ?? 0) !== (value ?? 0)) text.value = format(value)
})

watch(invalid, (wrong) => {
  if (wrong) unreadableFields.set(key, part)
  else unreadableFields.delete(key)
})
onBeforeUnmount(() => unreadableFields.delete(key))

function type(value: string): void {
  text.value = value
  const number = read(value)
  if (number !== undefined && number !== props.modelValue) emit('update:modelValue', number)
}
</script>

<template>
  <div :class="$attrs.class">
    <UiInput
      v-bind="{ ...$attrs, class: undefined }"
      :model-value="text"
      inputmode="decimal"
      :described-by="descriptions"
      :invalid="invalid"
      @update:model-value="type"
    />
    <span
      v-if="invalid"
      :id="errorId"
      class="wo-number__error"
      role="alert"
    >Geen geldig getal</span>
  </div>
</template>

<style scoped>
.wo-number__error {
  color: var(--color-danger);
  font-size: 0.8125rem;
}
</style>
