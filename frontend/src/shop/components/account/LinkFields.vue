<script setup lang="ts">
// The hidden fields of a link from the mail (webshop API), or the empty token field that account-link.js fills from #t=.
import type { LinkField } from '../../model'

defineProps<{ link: LinkField[] | null }>()
</script>

<template>
  <template v-if="link"><input v-for="field in link" :key="field.name" type="hidden" :name="field.name" :value="field.value"></template>
  <input v-else type="hidden" name="token" value="">
</template>
