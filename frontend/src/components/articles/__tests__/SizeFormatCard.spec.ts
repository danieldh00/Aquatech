import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import SizeFormatCard from '../SizeFormatCard.vue'

const id = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const preview = { total: 1, items: [{ id, code: 'WC-5518', group_id: null, changes: [{ field: 'Maat', old: '16 mm 1/2', new: '16 x 1/2' }] }] }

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
})
