<script setup lang="ts">
import { onMounted, ref } from 'vue'

/*
 * Signature field of the mobile app (Melding: TAK-0036): the customer signs with a finger. `empty` tells whether
 * anything was drawn; `toBlob` gives the signature as a PNG on a white background, so it reads like a photo.
 */
const emit = defineEmits<{ change: [empty: boolean] }>()

const canvas = ref<HTMLCanvasElement | null>(null)
let drawing = false
let drawn = false
/** The current stroke drew at least one line (a tap without moving does not). */
let moved = false

/** The canvas in device pixels, so the line is sharp on a phone. */
function setup(): void {
  const element = canvas.value
  if (element === null) return
  const ratio = window.devicePixelRatio || 1
  const box = element.getBoundingClientRect()
  element.width = Math.round(box.width * ratio)
  element.height = Math.round(box.height * ratio)
  const context = element.getContext('2d')
  if (context === null) return
  context.scale(ratio, ratio)
  context.fillStyle = getComputedStyle(element).backgroundColor
  context.fillRect(0, 0, box.width, box.height)
  context.lineWidth = 2.5
  context.lineCap = 'round'
  context.lineJoin = 'round'
  context.strokeStyle = getComputedStyle(element).color
}

/** The point of a pointer event inside the canvas. */
function pointOf(event: PointerEvent): { x: number; y: number } {
  const box = (event.currentTarget as HTMLCanvasElement).getBoundingClientRect()
  return { x: event.clientX - box.left, y: event.clientY - box.top }
}

function start(event: PointerEvent): void {
  const context = canvas.value?.getContext('2d')
  if (!context) return
  drawing = true
  canvas.value?.setPointerCapture(event.pointerId)
  const point = pointOf(event)
  context.beginPath()
  context.moveTo(point.x, point.y)
}

function move(event: PointerEvent): void {
  const context = canvas.value?.getContext('2d')
  if (!drawing || !context) return
  const point = pointOf(event)
  context.lineTo(point.x, point.y)
  context.stroke()
  moved = true
  if (!drawn) {
    drawn = true
    emit('change', false)
  }
}

function end(): void {
  // Every finished stroke that drew something counts as a change, so the screen knows the drawing differs from what it
  // sent before; a tap without moving changes nothing.
  if (drawing && moved) emit('change', false)
  drawing = false
  moved = false
}

/** Wipes the signature. */
function clear(): void {
  drawn = false
  setup()
  emit('change', true)
}

/** The signature as PNG, or null when nothing was drawn. */
function toBlob(): Promise<Blob | null> {
  const element = canvas.value
  if (element === null || !drawn) return Promise.resolve(null)
  return new Promise((resolve) => { element.toBlob(resolve, 'image/png') })
}

defineExpose({ clear, toBlob })

onMounted(setup)
</script>

<template>
  <div class="pwa-signature">
    <canvas
      ref="canvas"
      class="pwa-signature-canvas"
      aria-label="Handtekening: teken met je vinger"
      role="img"
      @pointerdown.prevent="start"
      @pointermove.prevent="move"
      @pointerup="end"
      @pointercancel="end"
      @pointerleave="end"
    />
    <button
      type="button"
      class="pwa-signature-clear"
      @click="clear"
    >
      Wissen
    </button>
  </div>
</template>

<style scoped>
.pwa-signature {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

/* No page scroll while signing: the finger draws instead. */
.pwa-signature-canvas {
  width: 100%;
  height: 160px;
  color: var(--color-text);
  touch-action: none;
  background: var(--color-surface);
  border: 1px dashed var(--color-border);
  border-radius: 8px;
}

.pwa-signature-clear {
  align-self: flex-end;
  min-height: 36px;
  padding: 0 8px;
  font: inherit;
  font-size: 14px;
  color: var(--at-navy);
  background: none;
  border: 0;
}
</style>
