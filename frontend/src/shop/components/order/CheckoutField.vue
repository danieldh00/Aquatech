<script setup lang="ts">
// One labelled input of the checkout form (checkoutField in storefront-order-pages.js).
withDefaults(defineProps<{ name: string; label: string; value: string; autocomplete: string; required?: boolean; type?: string }>(), { required: true, type: 'text' })
</script>

<template>
  <label class="form-field"><span>{{ label }}</span><input :name="name" :type="type" :value="value" :autocomplete="autocomplete" :required="required"></label>
</template>
