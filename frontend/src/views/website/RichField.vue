<script setup lang="ts">
import { onMounted, ref, useTemplateRef, watch } from 'vue'

import { ApiError } from '@/api/errors'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import RichBar from '@/page-builder/RichBar.vue'
import { keepStyles } from '@/page-builder/stored-styles'

import { addSiteImage, imageUrl } from './site-images'

/**
 * A text with layout, with the same buttons as in the page builder. The model only changes when someone changes something, so a text
 * that is not touched is saved exactly as it was. The server cleans every text (Html::clean), before it comes here and when it is saved.
 */
const props = defineProps<{ id: string, label: string, describedBy?: string | undefined }>()
const model = defineModel<string>({ required: true })
const emit = defineEmits<{ fail: [message: string] }>()

const area = useTemplateRef<HTMLElement>('area')
const typing = ref(false)
/** The address of a link or an image is being chosen: the text keeps waiting for the cursor. */
const asking = ref(false)
/** The HTML itself, for what the buttons cannot do. */
const source = ref(false)
const uploading = ref(false)

/** What the text on the screen gave last. */
let own = ''

function draw(): void {
  own = model.value
  if (area.value !== null) area.value.innerHTML = own
}

function read(): void {
  if (area.value === null) return
  own = area.value.textContent.trim() === '' && area.value.querySelector('img') === null ? '' : area.value.innerHTML
  model.value = own
}

function leave(): void {
  if (!asking.value) typing.value = false
}

/** The only way that keeps the browser's own typing history. */
function insert(command: 'insertText' | 'insertImage', value: string): void {
  // eslint-disable-next-line @typescript-eslint/no-deprecated
  document.execCommand(command, false, value)
}

/** Pasting keeps only the text. A photo becomes a file of the website: inside the text every visit would load it again. */
async function paste(event: ClipboardEvent): Promise<void> {
  const photo = [...event.clipboardData?.files ?? []].find((file) => file.type.startsWith('image/'))
  if (photo === undefined) {
    insert('insertText', event.clipboardData?.getData('text/plain') ?? '')
    return
  }
  uploading.value = true
  try {
    const path = await addSiteImage(photo)
    area.value?.focus()
    insert('insertImage', encodeURI(imageUrl(path)))
  } catch (error) {
    emit('fail', error instanceof ApiError ? error.userMessage : 'De foto kon niet worden geüpload.')
  } finally {
    uploading.value = false
  }
}

watch(model, (text) => { if (text !== own) draw() })
watch(source, (on) => { if (!on) draw() }, { flush: 'post' })
watch(area, (element, _old, onCleanup) => {
  if (element === null) return
  draw()
  const styles = keepStyles(element)
  onCleanup(() => { styles.disconnect() })
}, { flush: 'post' })
onMounted(draw)
</script>

<template>
  <div class="rich">
    <div class="rich-bar">
      <RichBar
        v-if="area && typing && !source"
        :area="area"
        @asking="asking = $event"
      />
      <span
        v-else
        class="rich-hint"
      >{{ uploading ? 'Foto uploaden…' : source ? 'Je bewerkt de HTML.' : 'Klik in de tekst voor de knoppen.' }}</span>
      <button
        type="button"
        class="rich-source"
        :aria-pressed="source"
        :aria-label="`${props.label}: HTML`"
        @click="source = !source"
      >
        HTML
      </button>
    </div>
    <UiTextarea
      v-if="source"
      :id="props.id"
      v-model="model"
      :described-by="props.describedBy"
      :rows="12"
    />
    <div
      v-else
      :id="props.id"
      ref="area"
      class="rich-area"
      contenteditable="true"
      role="textbox"
      aria-multiline="true"
      :aria-label="props.label"
      :aria-describedby="props.describedBy"
      data-rich="text"
      @focus="typing = true"
      @blur="leave"
      @input="read"
      @paste.prevent="paste"
      @drop.prevent
    />
  </div>
</template>

<style scoped>
.rich {
  min-width: 0;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
}

.rich-bar {
  position: sticky;
  z-index: 2;
  top: var(--topbar-height);
  display: flex;
  min-height: 44px;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 4px 8px;
  border-bottom: 1px solid var(--color-border);
  border-radius: 6px 6px 0 0;
  background: var(--color-bg);
}

.rich-bar .live-rich {
  flex: 1 1 auto;
  padding: 0;
  border: 0;
  background: none;
}

.rich-hint {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.rich-source {
  flex: none;
  min-height: 32px;
  padding: 0 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: inherit;
  font: inherit;
  font-size: 0.8125rem;
  cursor: pointer;
}

.rich-source[aria-pressed='true'] {
  background: var(--at-navy);
  color: var(--color-inverse-text);
}

.rich-area {
  min-height: 120px;
  max-height: 60vh;
  padding: 10px 14px;
  overflow: auto;
  overflow-wrap: anywhere;
}

.rich-area :deep(img) {
  max-width: 100%;
  height: auto;
}
</style>
