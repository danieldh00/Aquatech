import { describe, expect, it } from 'vitest'
import { ref } from 'vue'

import { useDragOrder } from '../useDragOrder'

describe('useDragOrder', () => {
  it('moves an item and reports the new order', () => {
    const items = ref(['a', 'b', 'c'])
    const changes: string[][] = []
    const order = useDragOrder(items, (next) => changes.push(next))
    order.move(0, 2)
    expect(items.value).toEqual(['b', 'c', 'a'])
    expect(changes).toEqual([['b', 'c', 'a']])
  })

  it('clamps at the ends and does nothing for the same place', () => {
    const items = ref(['a', 'b'])
    const changes: string[][] = []
    const order = useDragOrder(items, (next) => changes.push(next))
    order.move(0, -1)
    order.move(1, 5)
    expect(items.value).toEqual(['a', 'b'])
    expect(changes).toEqual([])
  })

  it('ignores a move from a place that does not exist and a drop without a drag', () => {
    const items = ref(['a', 'b'])
    const changes: string[][] = []
    const order = useDragOrder(items, (next) => changes.push(next))
    order.move(5, 0)
    order.drop(1, new Event('drop') as DragEvent)
    expect(items.value).toEqual(['a', 'b'])
    expect(changes).toEqual([])
  })

  it('drops a dragged row on another row', () => {
    const items = ref(['a', 'b', 'c'])
    const order = useDragOrder(items, () => undefined)
    order.start(2, new Event('dragstart') as DragEvent)
    order.drop(0, new Event('drop') as DragEvent)
    expect(items.value).toEqual(['c', 'a', 'b'])
    expect(order.from.value).toBeNull()
  })

  it('marks the row under the pointer only while dragging and ends cleanly', () => {
    const items = ref(['a', 'b'])
    const order = useDragOrder(items, () => undefined)
    order.enter(1, new Event('dragover') as DragEvent)
    expect(order.over.value).toBeNull()
    const transfer = { setData: () => undefined, effectAllowed: 'none' }
    order.start(0, { dataTransfer: transfer } as unknown as DragEvent)
    expect(transfer.effectAllowed).toBe('move')
    order.enter(1, new Event('dragover') as DragEvent)
    // `over` is the insertion slot: a row dragged down without a pointer position lands after the row (slot 2).
    expect(order.over.value).toBe(2)
    order.end()
    expect(order.from.value).toBeNull()
    expect(order.over.value).toBeNull()
    order.drop(1, new Event('drop') as DragEvent)
    expect(items.value).toEqual(['a', 'b'])
  })

  /** A dragover/drop over a row of 20 px high at the top of the page (`index` rows down), pointer at `y` within it. */
  function overRow(index: number, y: number): DragEvent {
    const row = document.createElement('tr')
    row.getBoundingClientRect = () => ({ top: index * 20, height: 20, bottom: index * 20 + 20, left: 0, right: 100, width: 100, x: 0, y: index * 20, toJSON: () => ({}) })
    return { currentTarget: row, clientY: index * 20 + y, preventDefault: () => undefined } as unknown as DragEvent
  }

  it('swaps two rows by dragging either one past the other (TAK-0143)', () => {
    const items = ref(['a', 'b'])
    const order = useDragOrder(items, () => undefined)
    // Row 2 over the upper half of row 1: the line shows above row 1, the drop puts it first.
    order.start(1, new Event('dragstart') as DragEvent)
    order.enter(0, overRow(0, 4))
    expect(order.over.value).toBe(0)
    expect(order.markOf(0)).toBe('drop-before')
    order.drop(0, overRow(0, 4))
    expect(items.value).toEqual(['b', 'a'])

    // And back: row 1 below the lower half of row 2, the line shows below the last row.
    order.start(0, new Event('dragstart') as DragEvent)
    order.enter(1, overRow(1, 16))
    expect(order.markOf(1)).toBe('drop-after')
    order.drop(1, overRow(1, 16))
    expect(items.value).toEqual(['a', 'b'])
  })

  it('drops on the header as the first place and shows no line next to the dragged row itself', () => {
    const items = ref(['a', 'b'])
    const order = useDragOrder(items, () => undefined)
    order.start(1, new Event('dragstart') as DragEvent)
    order.enter(1, overRow(1, 4))
    expect(order.over.value).toBeNull()
    order.enterSlot(0, overRow(0, 0))
    expect(order.over.value).toBe(0)
    order.dropSlot(0, overRow(0, 0))
    expect(items.value).toEqual(['b', 'a'])
  })

  it('moves to the very first and the very last place of a longer list', () => {
    const items = ref(['a', 'b', 'c', 'd'])
    const order = useDragOrder(items, () => undefined)
    order.start(2, new Event('dragstart') as DragEvent)
    order.drop(0, overRow(0, 2))
    expect(items.value).toEqual(['c', 'a', 'b', 'd'])
    order.start(0, new Event('dragstart') as DragEvent)
    order.drop(3, overRow(3, 18))
    expect(items.value).toEqual(['a', 'b', 'd', 'c'])
    // The upper half of the last row is the place before it.
    order.start(0, new Event('dragstart') as DragEvent)
    order.drop(3, overRow(3, 2))
    expect(items.value).toEqual(['b', 'd', 'a', 'c'])
  })
})
