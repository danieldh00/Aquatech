import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'

import SizeFormatCard from '../SizeFormatCard.vue'

const id = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const preview = { total: 1, items: [{ id, code: 'WC-5518', group_id: null, changes: [{ field: 'Maat', old: '16 mm 1/2', new: '16 x 1/2' }] }] }

beforeEach(() => signIn())

describe('SizeFormatCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows old and new and converts only after confirmation', async () => {
    const calls = stubFetch({
      'GET /api/articles/size-conversion': [200, preview],
      'POST /api/articles/size-conversion': [200, { converted: 1, skipped: [] }],
    })
    const wrapper = mount(SizeFormatCard)
    expect(calls).toHaveLength(0)
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('16 mm 1/2')
    expect(wrapper.text()).toContain('16 x 1/2')
    const convert = wrapper.findAll('button').find((button) => button.text().includes('omzetten'))
    await convert?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/size-conversion')
    expect(wrapper.text()).toContain('1 artikel omgezet')
  })

  it('says so when every size is already in the fixed notation', async () => {
    stubFetch({ 'GET /api/articles/size-conversion': [200, { items: [], total: 0 }] })
    const wrapper = mount(SizeFormatCard)
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Alle maten staan al in de vaste notatie')
  })
  it('shows an error when the preview fails', async () => {
    stubFetch({ 'GET /api/articles/size-conversion': [500, { message: 'stuk' }] })
    const wrapper = mount(SizeFormatCard)
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })

  it('takes sub-articles along with a main product, reports skipped and truncation', async () => {
    const groupId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
    const subId = '0193a1c2-7d4e-7f00-8a00-0000000000c2'
    const many = {
      total: 5,
      items: [
        { id: groupId, code: 'WC-1', group_id: null, changes: [{ field: 'Naam', old: 'a', new: 'b' }, { field: 'Maat', old: 'c', new: 'd' }] },
        { id: subId, code: 'WC-2', group_id: groupId, changes: [{ field: 'Naam', old: 'e', new: 'f' }] },
      ],
    }
    stubFetch({
      'GET /api/articles/size-conversion': [200, many],
      'POST /api/articles/size-conversion': [200, { converted: 2, skipped: [{ id: subId, code: 'WC-2', reason: 'dubbel' }] }],
    })
    const wrapper = mount(SizeFormatCard)
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('5 artikelen veranderen')
    const boxes = wrapper.findAll('input[type="checkbox"]')
    await boxes[0]?.setValue(false)
    expect(wrapper.text()).toContain('0 artikelen omzetten')
    await boxes[0]?.setValue(true)
    expect(wrapper.text()).toContain('2 artikelen omzetten')
    const convert = wrapper.findAll('button').find((button) => button.text().includes('omzetten'))
    await convert?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('2 artikelen omgezet')
    expect(wrapper.text()).toContain('WC-2: dubbel')
  })

  it('shows an error when applying fails', async () => {
    stubFetch({
      'GET /api/articles/size-conversion': [200, preview],
      'POST /api/articles/size-conversion': [500, { message: 'stuk' }],
    })
    const wrapper = mount(SizeFormatCard)
    await wrapper.find('button').trigger('click')
    await flushPromises()
    const convert = wrapper.findAll('button').find((button) => button.text().includes('omzetten'))
    await convert?.trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })
})
