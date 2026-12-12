<script setup lang="ts">
/** Multi-line text with v-model, looking like UiInput. Pair with UiField, which supplies id, describedBy and invalid. */
withDefaults(
  defineProps<{ id?: string; describedBy?: string; invalid?: boolean; rows?: number }>(),
  { id: undefined, describedBy: undefined, invalid: false, rows: 4 },
)

const model = defineModel<string>({ default: '' })
</script>

<template>
  <textarea
    :id="id"
    v-model="model"
    class="article-textarea"
    :rows="rows"
    :aria-describedby="describedBy"
    :aria-invalid="invalid ? 'true' : undefined"
  />
</template>

<style scoped>
.article-textarea {
  width: 100%;
  min-width: 0;
  padding: 8px 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  resize: vertical;
}

.article-textarea[aria-invalid='true'] {
  border-color: var(--color-danger);
}
</style>
