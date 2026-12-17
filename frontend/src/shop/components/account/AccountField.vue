<script setup lang="ts">
// An input field with label on the account pages (field() in storefront-account-pages.js).
withDefaults(defineProps<{ name: string; label: string; type?: string; value?: string; autocomplete: string; hint?: string; required?: boolean }>(), {
  type: 'text',
  value: '',
  hint: '',
  required: true,
})
</script>

<template>
  <label class="form-field"><span>{{ label }}</span><input :name="name" :type="type" :value="value" :autocomplete="autocomplete" :required="required"><small v-if="hint">{{ hint }}</small></label>
</template>
