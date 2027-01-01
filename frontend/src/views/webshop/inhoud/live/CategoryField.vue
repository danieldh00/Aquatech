<script setup lang="ts">
import { computed, inject } from 'vue'

import { asText, type OwnField } from '@/page-builder/blocks'

import { SHOP_KEY } from './shop-key'

/** A category or a main group of the shop. */
const props = defineProps<{ field: OwnField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [slug: string] }>()

const shop = inject(SHOP_KEY)
if (shop === undefined) throw new Error('CategoryField stands outside the page builder of the shop')
const { view, categories } = shop

const isGroup = computed(() => props.field.kind === 'group')
const choices = computed(() => (isGroup.value ? Object.entries(view.value.groups).map(([slug, label]) => ({ slug, label })) : categories.value))
</script>

<template>
  <label class="sc-field">
    {{ field.label }}
    <select
      :value="asText(modelValue)"
      @change="emit('update:modelValue', ($event.target as HTMLSelectElement).value)"
    >
      <option value="">{{ isGroup ? 'Geen' : 'Kies een categorie…' }}</option>
      <option
        v-for="choice in choices"
        :key="choice.slug"
        :value="choice.slug"
      >{{ choice.label }}</option>
    </select>
  </label>
</template>
