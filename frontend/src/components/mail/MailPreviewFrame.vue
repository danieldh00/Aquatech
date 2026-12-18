<script setup lang="ts">
/**
 * The mail preview of Beheer > Mail-opmaak in a sandboxed frame with a close button (×) top right. The frame sends a
 * same-origin Referer, because the API only accepts the signed-in SPA with one (see docs/features/mail-layout.md).
 */

defineProps<{ url: string; title: string }>()
const emit = defineEmits<{ close: [] }>()
</script>

<template>
  <div class="frame">
    <button
      type="button"
      class="close"
      aria-label="Voorbeeld sluiten"
      title="Voorbeeld sluiten"
      @click="emit('close')"
    >
      ×
    </button>
    <iframe
      class="preview"
      :title="title"
      sandbox=""
      referrerpolicy="same-origin"
      :src="url"
    />
  </div>
</template>

<style scoped>
.frame {
  position: relative;
}

.preview {
  display: block;
  width: 100%;
  height: 560px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  background: var(--color-column);
}

.close {
  position: absolute;
  top: 8px;
  right: 8px;
  display: grid;
  place-items: center;
  width: var(--target-min);
  height: var(--target-min);
  border: 1px solid var(--color-border);
  border-radius: 999px;
  background: var(--color-surface, #fff);
  font: inherit;
  font-size: 1.5rem;
  line-height: 1;
  cursor: pointer;
}
</style>
