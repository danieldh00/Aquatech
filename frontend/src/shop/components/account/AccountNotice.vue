<script setup lang="ts">
// The notice at the top of a project list or quote page (noticeHtml() in the old renderers): fixed text per code.
import type { AccountNotice } from '../../model'

defineProps<{ notice: AccountNotice | null }>()
</script>

<template>
  <div v-if="notice" :class="notice.className" :role="notice.className === 'form-error' ? 'alert' : 'status'"><p>{{ notice.text }}</p></div>
</template>
