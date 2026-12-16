import { ref, type Ref } from 'vue'

/**
 * Reordering a list by dragging a handle (HTML drag and drop) and with "omhoog"/"omlaag" buttons for keyboard use.
 * `onChange` gets the new order after every move.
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

  function start(index: number, event: DragEvent): void {
    from.value = index
    event.dataTransfer?.setData('text/plain', String(index))
    if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move'
  }

  function enter(index: number, event: DragEvent): void {
    if (from.value === null) return
    event.preventDefault()
    over.value = index
  }

  function drop(index: number, event: DragEvent): void {
    event.preventDefault()
    const source = from.value
    from.value = null
    over.value = null
    if (source !== null) move(source, index)
  }

  function end(): void {
    from.value = null
    over.value = null
  }

  return { from, over, move, start, enter, drop, end }
}
