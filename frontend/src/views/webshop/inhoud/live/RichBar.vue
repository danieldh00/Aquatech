<script setup lang="ts">
import { ref } from 'vue'

import { contentImageUrl, type ContentImage } from '@/api/webshop-content'
import { askText } from '@/components/ui/ask-confirm'

import ImagePicker from '../ImagePicker.vue'

/**
 * The layout buttons for the text someone is typing in on the page. They stand outside the frame of the page and never take the
 * cursor out of the text. Asking an address or a picture does; `asking` tells the editor to keep the text as it is
 * until the cursor is back.
 */
const props = defineProps<{ area: HTMLElement, images: ContentImage[] }>()
const emit = defineEmits<{ asking: [open: boolean], images: [images: ContentImage[]], error: [message: string] }>()

const BUTTONS: [command: string, label: string][] = [
  ['h2', 'Kop'], ['h3', 'Subkop'], ['p', 'Tekst'], ['bold', 'Vet'], ['italic', 'Cursief'], ['insertUnorderedList', 'Lijst'], ['insertOrderedList', 'Genummerd'],
  ['blockquote', 'Citaat'], ['link', 'Link'], ['unlink', 'Link weg'], ['image', 'Afbeelding'], ['removeFormat', 'Opmaak wissen'],
]
const TAGS = ['h2', 'h3', 'p', 'blockquote']

const choosing = ref(false)
let range: Range | null = null

/** Remembers the selected text before another part of the screen gets the focus. */
function leave(): void {
  const selection = props.area.ownerDocument.getSelection()
  range = selection !== null && selection.rangeCount > 0 ? selection.getRangeAt(0).cloneRange() : null
  emit('asking', true)
}

/** Back in the text, with the same selection. */
function back(): void {
  props.area.focus()
  const selection = props.area.ownerDocument.getSelection()
  if (range !== null) {
    selection?.removeAllRanges()
    selection?.addRange(range)
  }
  emit('asking', false)
}

/** The editable area works with execCommand: the only way that keeps the browser's own typing history. */
function run(command: string, value?: string): void {
  // eslint-disable-next-line @typescript-eslint/no-deprecated
  props.area.ownerDocument.execCommand(command, false, value)
}

async function format(command: string): Promise<void> {
  if (command === 'link') await insertLink()
  else if (command === 'image') toggleImages()
  else if (TAGS.includes(command)) run('formatBlock', command)
  else run(command)
}

async function insertLink(): Promise<void> {
  leave()
  const address = (await askText({
    title: 'Link toevoegen',
    text: 'Gebruik een adres dat begint met https://, mailto: of tel:',
    label: 'Adres van de link',
    value: 'https://',
    inputmode: 'url',
    confirm: 'Link toevoegen',
  }))?.trim()
  back()
  if (address === undefined || address === '') return
  if (/^(https?:\/\/|mailto:|tel:)/i.test(address)) run('createLink', address)
  else emit('error', 'Gebruik een adres dat begint met https://, mailto: of tel:')
}

function toggleImages(): void {
  choosing.value = !choosing.value
  if (choosing.value) leave()
  else back()
}

function insertImage(id: string): void {
  choosing.value = false
  back()
  run('insertImage', contentImageUrl(id))
}

function uploaded(reference: string): void {
  if (reference.startsWith('media:')) insertImage(reference.slice(6))
}
</script>

<template>
  <div class="live-rich">
    <div
      role="toolbar"
      aria-label="Opmaak van de tekst"
      class="live-rich-buttons"
      data-layout-scroll-x
    >
      <button
        v-for="[command, label] in BUTTONS"
        :key="command"
        type="button"
        :aria-expanded="command === 'image' ? choosing : undefined"
        @mousedown.prevent
        @click="format(command)"
      >
        {{ label }}
      </button>
    </div>
    <div
      v-if="choosing"
      class="sc-image-pick"
    >
      <button
        v-for="image in images"
        :key="image.id"
        type="button"
        class="sc-pick"
        :title="image.name"
        @mousedown.prevent
        @click="insertImage(image.id)"
      >
        <img
          :src="contentImageUrl(image.id)"
          :alt="image.name"
        >
      </button>
      <ImagePicker
        model-value=""
        :images="[]"
        :assets="[]"
        upload-only
        @images="emit('images', $event)"
        @update:model-value="uploaded"
        @error="emit('error', $event)"
      />
    </div>
  </div>
</template>
