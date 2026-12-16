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

  it('drops a dragged row on another row', () => {
    const items = ref(['a', 'b', 'c'])
    const order = useDragOrder(items, () => undefined)
    order.start(2, new Event('dragstart') as DragEvent)
    order.drop(0, new Event('drop') as DragEvent)
    expect(items.value).toEqual(['c', 'a', 'b'])
    expect(order.from.value).toBeNull()
  })
})
