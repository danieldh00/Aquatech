<script setup lang="ts">
// The "?" behind a specification with its explanation (Melding: TAK-0632). The browser's own popover opens and closes it, so it
// works without script; uitleg.js puts it next to the "?" and opens it for a mouse that hovers.
defineProps<{ id: string; name: string; text: string }>()
</script>

<template>
  <button type="button" class="spec-help" :popovertarget="id" :aria-label="`Uitleg over ${name}`"><span aria-hidden="true">?</span></button><span :id="id" class="spec-help-text" popover>{{ text }}</span>
</template>
