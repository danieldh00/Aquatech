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

  it('adds a code and shows the server message on a refused code', async () => {
    const calls = stubFetch({
      'GET /api/stock/locations': [200, { data: list }],
      'POST /api/stock/locations': [200, { data: [...list, { id: '0193a1c2-7d4e-7f00-8a00-0000000000a3', code: '40C-2', position: 2, in_use: 0 }] }],
    })
    const wrapper = mount(LocatiesView)
    await flushPromises()
    await wrapper.get('input[maxlength="30"]').setValue('40C-2')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/stock/locations')
    expect(wrapper.findAll('.locations__code').map((code) => code.text())).toEqual(['40C-1', '20C-1', '40C-2'])
    expect(wrapper.text()).toContain('Locatie 40C-2 is toegevoegd.')
  })

  it('renames a code, ignores an unchanged name and deletes an unused code', async () => {
    const calls = stubFetch({
      'GET /api/stock/locations': [200, { data: list }],
      [`PUT /api/stock/locations/${String(ids[0])}`]: [200, { data: [{ ...list[0], code: '40C-9' }, list[1]] }],
      [`DELETE /api/stock/locations/${String(ids[1])}`]: [200, { data: [list[0]] }],
    })
    const wrapper = mount(LocatiesView)
    await flushPromises()
    const buttons = () => wrapper.findAll('button')
    await buttons().find((button) => button.text() === 'Hernoemen')?.trigger('click')
    await wrapper.get('input[aria-label="Nieuwe code"]').setValue('40C-1')
    await buttons().find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(calls).not.toContain(`PUT /api/stock/locations/${String(ids[0])}`)

    await buttons().find((button) => button.text() === 'Hernoemen')?.trigger('click')
    await wrapper.get('input[aria-label="Nieuwe code"]').setValue('40C-9')
    await wrapper.get('input[aria-label="Nieuwe code"]').trigger('keydown.enter')
    await flushPromises()
    expect(wrapper.findAll('.locations__code').map((code) => code.text())).toEqual(['40C-9', '20C-1'])

    await buttons().filter((button) => button.text() === 'Verwijderen')[1]?.trigger('click')
    await flushPromises()
    expect(wrapper.findAll('.locations__code')).toHaveLength(1)
    await buttons().find((button) => button.text() === 'Hernoemen')?.trigger('click')
    await buttons().find((button) => button.text() === 'Annuleren')?.trigger('click')
    expect(wrapper.find('input[aria-label="Nieuwe code"]').exists()).toBe(false)
  })

  it('reorders by drag and drop and shows a load error', async () => {
    const calls = stubFetch({
      'GET /api/stock/locations': [200, { data: list }],
      'PUT /api/stock/locations/order': [200, { data: [list[1], list[0]] }],
    })
    const wrapper = mount(LocatiesView)
    await flushPromises()
    const rows = wrapper.findAll('li')
    await rows[0]?.trigger('dragstart')
    await rows[1]?.trigger('drop')
    await flushPromises()
    expect(calls).toContain('PUT /api/stock/locations/order')
    vi.unstubAllGlobals()
    stubFetch({})
    const failed = mount(LocatiesView)
    await flushPromises()
    expect(failed.text()).toContain('De locaties konden niet worden geladen')
  })
})
