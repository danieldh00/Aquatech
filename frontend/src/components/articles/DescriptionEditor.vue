<script setup lang="ts">
import { computed, ref } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'
import { parseDescription } from '@/utils/description-format'

import ArticleTextarea from './ArticleTextarea.vue'

/**
 * The webshop text of an article: a text field with buttons for bold, heading and bullet list, and a preview under it
 * (TAK-0003). The marks stay plain text in the field ("## ", "**…**", "* "), so old texts keep working.
 */

defineProps<{ id?: string; describedBy?: string; invalid?: boolean }>()
const model = defineModel<string>({ default: '' })
const root = ref<HTMLElement | null>(null)

const blocks = computed(() => parseDescription(model.value))

/** The textarea inside the field component. */
function area(): HTMLTextAreaElement | null {
  return root.value?.querySelector('textarea') ?? null
}

/** Puts `before` and `after` around the selection (bold). */
function wrap(before: string, after: string): void {
  const element = area()
  const start = element?.selectionStart ?? model.value.length
  const end = element?.selectionEnd ?? model.value.length
  model.value = `${model.value.slice(0, start)}${before}${model.value.slice(start, end)}${after}${model.value.slice(end)}`
}

/** Puts a mark at the start of every line of the selection (heading, list item). */
function prefix(mark: string): void {
  const element = area()
  const start = element?.selectionStart ?? model.value.length
  const end = element?.selectionEnd ?? model.value.length
  const from = model.value.lastIndexOf('\n', start - 1) + 1
  const chosen = model.value.slice(from, end).split('\n').map((line) => (line.startsWith(mark) ? line : `${mark}${line}`)).join('\n')
  model.value = `${model.value.slice(0, from)}${chosen}${model.value.slice(end)}`
}
</script>

<template>
  <div
    ref="root"
    class="description-editor"
  >
    <div
      class="toolbar"
      role="toolbar"
      aria-label="Opmaak"
    >
      <UiButton
        variant="secondary"
        type="button"
        @click="wrap('**', '**')"
      >
        Vet
      </UiButton>
      <UiButton
        variant="secondary"
        type="button"
        @click="prefix('## ')"
      >
        Kop
      </UiButton>
      <UiButton
        variant="secondary"
        type="button"
        @click="prefix('* ')"
      >
        Opsomming
      </UiButton>
    </div>
    <ArticleTextarea
      :id="id"
      v-model="model"
      :described-by="describedBy"
      :invalid="invalid"
      :rows="8"
    />
    <div
      v-if="blocks.length > 0"
      class="preview"
      aria-label="Voorbeeld van de webshoptekst"
    >
      <template
        v-for="(block, index) in blocks"
        :key="index"
      >
        <h3 v-if="block.kind === 'heading'">
          <template
            v-for="(span, spanIndex) in block.spans"
            :key="spanIndex"
          >
            <strong v-if="span.bold">{{ span.text }}</strong><template v-else>{{ span.text }}</template>
          </template>
        </h3>
        <p v-else-if="block.kind === 'paragraph'">
          <template
            v-for="(line, lineIndex) in block.lines"
            :key="lineIndex"
          >
            <br v-if="lineIndex > 0">
            <template
              v-for="(span, spanIndex) in line"
              :key="spanIndex"
            >
              <strong v-if="span.bold">{{ span.text }}</strong><template v-else>{{ span.text }}</template>
            </template>
          </template>
        </p>
        <ul v-else>
          <li
            v-for="(item, itemIndex) in block.items"
            :key="itemIndex"
          >
            <template
              v-for="(span, spanIndex) in item"
              :key="spanIndex"
            >
              <strong v-if="span.bold">{{ span.text }}</strong><template v-else>{{ span.text }}</template>
            </template>
          </li>
        </ul>
      </template>
    </div>
    <p class="hint">
      Een lege regel begint een nieuwe alinea. Een regel die met *, - of • begint is een lijstpunt. Met ## maak je een tussenkop.
    </p>
  </div>
</template>

<style scoped>
.description-editor {
  display: grid;
  gap: 8px;
}

.toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.preview {
  padding: 8px 12px;
  border: 1px dashed var(--color-border-strong);
  border-radius: var(--radius-sm);
}

.preview h3 {
  margin: 0 0 4px;
  font-size: 1rem;
}

.preview p,
.preview ul {
  margin: 0 0 8px;
}

.hint {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.85rem;
}
</style>
