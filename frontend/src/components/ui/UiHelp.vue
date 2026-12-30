<script lang="ts">
/** Closes the explanation that is open now: only one is open at a time. */
let closeOther: (() => void) | undefined
</script>

<script setup lang="ts">
import { onBeforeUnmount, ref, useId } from 'vue'

/**
 * The explanation of a field, checkbox or option behind a "?" (Melding: TAK-0592). Shows on hover, click and tap; closes
 * on a click or focus elsewhere, Escape and scrolling. The browser's popover puts it above dialogs and scrolling tables. Put the
 * label of a checkbox in the slot: the button stays outside the label, so a click never changes the field. The slot gives
 * `describedBy` for the aria-describedby of that checkbox, so a screen reader reads the explanation with it.
 */
const { id = useId(), text = '' } = defineProps<{
  /** Without a text only the slot shows. */
  text?: string
  /** Id of the text, for aria-describedby of the field itself. */
  id?: string
}>()

const MARGIN = 8
/** Time to move the mouse from the icon to the text. */
const LEAVE_MS = 150

const button = ref<HTMLElement | null>(null)
const popup = ref<HTMLElement | null>(null)
const open = ref(false)
/** Opened with a click: then it stays when the mouse leaves. */
let pinned = false
let leaving: number | undefined

/** Under the icon, or above it without room below, and always within the screen. */
function place(): void {
  const box = popup.value
  const icon = button.value?.getBoundingClientRect()
  if (!box || !icon) return
  const below = icon.bottom + 4
  const above = icon.top - 4 - box.offsetHeight
  const top = below + box.offsetHeight > window.innerHeight - MARGIN && above >= MARGIN ? above : below
  const left = Math.min(icon.left, document.documentElement.clientWidth - MARGIN - box.offsetWidth)
  // CSSOM, not a style attribute: the CSP allows only stylesheets.
  box.style.top = `${String(Math.round(top))}px`
  box.style.left = `${String(Math.round(Math.max(MARGIN, left)))}px`
}

function show(): void {
  window.clearTimeout(leaving)
  if (open.value) return
  closeOther?.()
  closeOther = hide
  open.value = true
  popup.value?.showPopover()
  place()
  document.addEventListener('pointerdown', onOutside, true)
  // With the keyboard to the next field: the text would lie over it.
  document.addEventListener('focusin', onOutside, true)
  document.addEventListener('scroll', onScroll, true)
  window.addEventListener('keydown', onKey, true)
  window.addEventListener('resize', hide)
}

function hide(): void {
  window.clearTimeout(leaving)
  if (!open.value) return
  open.value = false
  pinned = false
  if (closeOther === hide) closeOther = undefined
  if (popup.value?.isConnected) popup.value.hidePopover()
  document.removeEventListener('pointerdown', onOutside, true)
  document.removeEventListener('focusin', onOutside, true)
  document.removeEventListener('scroll', onScroll, true)
  window.removeEventListener('keydown', onKey, true)
  window.removeEventListener('resize', hide)
}

function toggle(): void {
  if (pinned) {
    hide()
    return
  }
  show()
  pinned = true
}

/** A tap also sends pointer events; only a mouse hovers. */
function enter(event: PointerEvent): void {
  if (event.pointerType === 'mouse') show()
}

function leave(event: PointerEvent): void {
  if (event.pointerType !== 'mouse' || pinned) return
  window.clearTimeout(leaving)
  leaving = window.setTimeout(hide, LEAVE_MS)
}

function inside(target: EventTarget | null): boolean {
  return target instanceof Node && (button.value?.contains(target) === true || popup.value?.contains(target) === true)
}

function onOutside(event: Event): void {
  if (!inside(event.target)) hide()
}

function onScroll(event: Event): void {
  if (event.target !== popup.value) hide()
}

/** Escape closes only the explanation, not the dialog around it. */
function onKey(event: KeyboardEvent): void {
  if (event.key !== 'Escape') return
  event.preventDefault()
  event.stopPropagation()
  hide()
}

onBeforeUnmount(hide)
</script>

<template>
  <span class="ui-help">
    <slot :described-by="text ? id : undefined" />
    <!-- Not a real button: a read-only screen (disabled fieldset) would switch that off. -->
    <template v-if="text">
      <span
        ref="button"
        class="ui-help__button"
        role="button"
        tabindex="0"
        aria-label="Uitleg"
        :aria-expanded="open"
        :aria-describedby="id"
        @click.stop.prevent="toggle"
        @keydown.enter.stop.prevent="toggle"
        @keydown.space.stop.prevent="toggle"
        @pointerenter="enter"
        @pointerleave="leave"
      ><span aria-hidden="true">?</span></span>
      <span
        :id="id"
        ref="popup"
        popover="manual"
        class="ui-help__text"
        data-layout-ignore
        @click.stop.prevent
        @pointerenter="enter"
        @pointerleave="leave"
      >{{ text }}</span>
    </template>
  </span>
</template>

<style scoped>
.ui-help {
  display: inline-flex;
  max-width: 100%;
  min-width: 0;
  align-items: center;
  gap: 2px;
}

/* 24 px to click or tap; the negative margin keeps the row as high as one without an icon. */
.ui-help__button {
  display: inline-flex;
  flex: none;
  width: 24px;
  height: 24px;
  align-items: center;
  justify-content: center;
  margin: -4px 0;
  cursor: help;
}

.ui-help__button span {
  display: grid;
  width: 16px;
  height: 16px;
  box-sizing: border-box;
  place-items: center;
  border: 1px solid currentcolor;
  border-radius: 50%;
  color: var(--color-text-muted);
  font-size: 0.6875rem;
  font-weight: 600;
  line-height: 1;
}

.ui-help__button:hover span,
.ui-help__button[aria-expanded='true'] span {
  color: var(--color-text);
}

.ui-help__text {
  position: fixed;
  width: max-content;
  max-width: min(320px, calc(100vw - 16px));
  max-height: calc(100vh - 16px);
  box-sizing: border-box;
  overflow: auto;
  inset: auto;
  margin: 0;
  padding: 8px 12px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  box-shadow: 0 6px 18px var(--color-shadow);
  color: var(--color-text);
  font-size: 0.8125rem;
  font-weight: 400;
  line-height: 1.45;
  text-align: left;
  text-transform: none;
  letter-spacing: normal;
  white-space: normal;
  cursor: auto;
}
</style>
