import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { moveItem } from '@/api/warehouseLocations'

import { stubFetch } from '../../__tests__/fake-api'
import LocatiesView from '../LocatiesView.vue'

const ids = ['0193a1c2-7d4e-7f00-8a00-0000000000a1', '0193a1c2-7d4e-7f00-8a00-0000000000a2']
const list = [
  { id: ids[0], code: '40C-1', position: 0, in_use: 3 },
  { id: ids[1], code: '20C-1', position: 1, in_use: 0 },
]

describe('moveItem', () => {
  it('moves one item and ignores impossible moves', () => {
    expect(moveItem(['a', 'b', 'c'], 0, 2)).toEqual(['b', 'c', 'a'])
    expect(moveItem(['a', 'b'], 1, 5)).toEqual(['a', 'b'])
    expect(moveItem(['a', 'b'], 1, 1)).toEqual(['a', 'b'])
  })
})

describe('LocatiesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists the codes in route order and blocks deleting a code in use', async () => {
    stubFetch({ 'GET /api/stock/locations': [200, { data: list }] })
    const wrapper = mount(LocatiesView)
    await flushPromises()
    expect(wrapper.findAll('.locations__code').map((code) => code.text())).toEqual(['40C-1', '20C-1'])
    const remove = wrapper.findAll('button').filter((button) => button.text() === 'Verwijderen')
    expect(remove[0]?.attributes('disabled')).toBeDefined()
    expect(remove[1]?.attributes('disabled')).toBeUndefined()
  })

  it('saves the new order when a row moves down', async () => {
    const calls = stubFetch({
      'GET /api/stock/locations': [200, { data: list }],
      'PUT /api/stock/locations/order': [200, { data: [list[1], list[0]] }],
    })
    const wrapper = mount(LocatiesView)
    await flushPromises()
    await wrapper.get('button[aria-label="40C-1 omlaag"]').trigger('click')
    await flushPromises()
    expect(calls).toContain('PUT /api/stock/locations/order')
    expect(wrapper.findAll('.locations__code').map((code) => code.text())).toEqual(['20C-1', '40C-1'])
  })
})
