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
    expect(order.over.value).toBe(1)
    order.end()
    expect(order.from.value).toBeNull()
    expect(order.over.value).toBeNull()
    order.drop(1, new Event('drop') as DragEvent)
    expect(items.value).toEqual(['a', 'b'])
  })
})
