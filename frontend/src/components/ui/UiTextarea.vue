<script setup lang="ts">
/** Multi-line text with v-model, styled like UiInput. Pair with UiField, which supplies id, describedBy and invalid. */
withDefaults(
  defineProps<{
    id?: string
    describedBy?: string
    invalid?: boolean
    disabled?: boolean
    placeholder?: string
    rows?: number
    maxlength?: number
  }>(),
  { id: undefined, describedBy: undefined, invalid: false, disabled: false, placeholder: undefined, rows: 6, maxlength: undefined },
)

const model = defineModel<string>({ default: '' })
</script>

<template>
  <textarea
    :id="id"
    v-model="model"
    class="ui-textarea"
    :rows="rows"
    :maxlength="maxlength"
    :aria-describedby="describedBy"
    :aria-invalid="invalid ? 'true' : undefined"
    :disabled="disabled"
    :placeholder="placeholder"
  />
</template>

<style scoped>
.ui-textarea {
  width: 100%;
  min-width: 0;
  min-height: var(--target-min);
  padding: 8px 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  line-height: 1.5;
  resize: vertical;
}

.ui-textarea[aria-invalid='true'] {
  border-color: var(--color-danger);
}

.ui-textarea:disabled {
  background: var(--color-column);
  color: var(--color-text-muted);
}
</style>
