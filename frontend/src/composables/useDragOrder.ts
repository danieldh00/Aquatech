import { ref, type Ref } from 'vue'

/**
 * Reordering a list by dragging a handle (HTML drag and drop) and with "omhoog"/"omlaag" buttons for keyboard use.
 * `onChange` gets the new order after every move.
 *
 * While dragging, `over` is the insertion slot: 0 = before the first row, `length` = after the last one. Over a row the
 * pointer picks the slot: the upper half of the row means before it, the lower half after it (TAK-0143: with two rows
 * "above row 1" and "below row 2" are the only moves, so the edges must work). The header of the list is a drop zone for
 * slot 0 (`enterSlot`/`dropSlot`). `markOf` gives the class for the placeholder line of a row.
 */
export function useDragOrder<T>(items: Ref<T[]>, onChange: (order: T[]) => void) {
  const from = ref<number | null>(null)
  const over = ref<number | null>(null)

  /** Moves the item at `index` to `target` (clamped) and reports the new order. */
  function move(index: number, target: number): void {
    const to = Math.max(0, Math.min(items.value.length - 1, target))
    if (to === index) return
    const next = [...items.value]
    const [item] = next.splice(index, 1)
    if (item === undefined) return
    next.splice(to, 0, item)
    items.value = next
    onChange(next)
  }

  /**
   * The slot for the pointer over row `index`: before the row in its upper half, after it in the lower half. Without a
   * position (keyboard or a synthetic event) the row itself is the target, as before: a row dragged down lands after it.
   */
  function slotOf(index: number, event: DragEvent): number {
    const row = event.currentTarget instanceof Element ? event.currentTarget.getBoundingClientRect() : null
    if (row === null || row.height === 0 || typeof event.clientY !== 'number') {
      return from.value !== null && index > from.value ? index + 1 : index
    }
    return event.clientY > row.top + row.height / 2 ? index + 1 : index
  }

  /** Moves the dragged item into a slot; the two slots next to the item itself change nothing. */
  function place(slot: number): void {
    const source = from.value
    from.value = null
    over.value = null
    if (source === null) return
    move(source, slot > source ? slot - 1 : slot)
  }

  function start(index: number, event: DragEvent): void {
    from.value = index
    event.dataTransfer?.setData('text/plain', String(index))
    if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'
  }

  /** Dragging over a slot directly (the header = slot 0). */
  function enterSlot(slot: number, event: DragEvent): void {
    if (from.value === null) return
    event.preventDefault()
    if (event.dataTransfer) event.dataTransfer.dropEffect = 'move'
    over.value = slot === from.value || slot === from.value + 1 ? null : slot
  }

  function enter(index: number, event: DragEvent): void {
    if (from.value === null) return
    enterSlot(slotOf(index, event), event)
  }

  function dropSlot(slot: number, event: DragEvent): void {
    event.preventDefault()
    place(slot)
  }

  function drop(index: number, event: DragEvent): void {
    event.preventDefault()
    if (from.value === null) {
      over.value = null
      return
    }
    place(slotOf(index, event))
  }

  function end(): void {
    from.value = null
    over.value = null
  }

  /** The placeholder line on row `index`: above it for its own slot, below the last row for the end slot. */
  function markOf(index: number): string {
    if (over.value === null) return ''
    if (over.value === index) return 'drop-before'
    return index === items.value.length - 1 && over.value === items.value.length ? 'drop-after' : ''
  }

  return { from, over, move, start, enter, enterSlot, drop, dropSlot, end, markOf }
}
