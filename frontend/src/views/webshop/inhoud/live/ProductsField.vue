<script setup lang="ts">
import type { OwnField } from '@/page-builder/blocks'

import { asCodes } from '../content-model'
import ProductPicker from './ProductPicker.vue'

/** The articles of a block. */
defineProps<{ field: OwnField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [codes: string[]] }>()
</script>

<template>
  <ProductPicker
    :label="field.label"
    :hint="field.hint"
    :max="field.max ?? 1"
    :model-value="asCodes(modelValue)"
    @update:model-value="emit('update:modelValue', $event)"
  />
</template>
