<script setup lang="ts">
import { inject, ref } from 'vue'

import { BUILDER_KEY } from './builder-key'
import LinkDialog from './LinkDialog.vue'

/**
 * The layout buttons for the text someone is typing in on the page. They stand outside the frame of the page and never take the
 * cursor out of the text. Asking an address or a picture does; `asking` tells the editor to keep the text as it is
 * until the cursor is back.
 */
const props = defineProps<{ area: HTMLElement }>()
const emit = defineEmits<{ asking: [open: boolean] }>()

const builder = inject(BUILDER_KEY)
if (builder === undefined) throw new Error('RichBar stands outside the page builder')
const { text } = builder

/** Commands that make a block of the text around the cursor. */
const TAGS = ['h2', 'h3', 'p', 'blockquote']

const asked = ref<'link' | 'image' | null>(null)
const link = ref('')
let range: Range | null = null

const selection = (): Selection | null => props.area.ownerDocument.getSelection()

/** Remembers the selected text before another part of the screen gets the focus. */
function ask(what: 'link' | 'image'): void {
  const chosen = selection()
  range = chosen !== null && chosen.rangeCount > 0 ? chosen.getRangeAt(0).cloneRange() : null
  const node = chosen?.anchorNode ?? null
  const element = node?.nodeType === Node.ELEMENT_NODE ? node as Element : node?.parentElement
  link.value = element?.closest('a')?.getAttribute('href') ?? ''
  emit('asking', true)
  asked.value = what
}

/** Back in the text, with the same selection. */
function back(): void {
  asked.value = null
  props.area.focus()
  if (range !== null) {
    selection()?.removeAllRanges()
    selection()?.addRange(range)
  }
  emit('asking', false)
}

/** The editable area works with execCommand: the only way that keeps the browser's own typing history. */
function run(command: string, value?: string): void {
  // eslint-disable-next-line @typescript-eslint/no-deprecated
  props.area.ownerDocument.execCommand(command, false, value)
}

function format(command: string): void {
  if (command === asked.value) back()
  else if (command === 'link' || command === 'image') ask(command)
  else if (TAGS.includes(command)) run('formatBlock', command)
  else run(command)
}

function addLink(address: string): void {
  back()
  const chosen = selection()
  if (chosen?.isCollapsed === true && link.value === '') {
    // Nothing selected: the address itself becomes the text.
    const element = props.area.ownerDocument.createElement('a')
    element.href = address
    element.textContent = address.replace(/^(?:https?:\/\/|mailto:|tel:)/i, '')
    run('insertHTML', element.outerHTML)
    return
  }
  if (chosen?.isCollapsed === true) {
    const element = (chosen.anchorNode?.parentElement ?? props.area).closest('a')
    if (element !== null) chosen.selectAllChildren(element)
  }
  run('createLink', address)
}

function addImage(address: string): void {
  back()
  run('insertImage', address)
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
        v-for="[command, label] in text.buttons(area)"
        :key="command"
        type="button"
        :aria-expanded="command === 'image' ? asked === 'image' : undefined"
        @mousedown.prevent
        @click="format(command)"
      >
        {{ label }}
      </button>
    </div>
    <component
      :is="text.images"
      v-if="asked === 'image'"
      @choose="addImage"
      @close="back"
    />
    <LinkDialog
      v-if="asked === 'link'"
      :start="link"
      @choose="addLink"
      @close="back"
    />
  </div>
</template>
