import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import WebsitesView from '../WebsitesView.vue'

describe('WebsitesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('makes a token for one site and shows where its aanvragen go', async () => {
    const calls = stubFetch({
      'GET /api/admin/inquiry-tokens/aquatechservice': [200, { set: false, set_at: null }],
      'GET /api/admin/inquiry-tokens/aquatechshop': [200, { set: true, set_at: '2026-12-31T10:00:00Z' }],
      'POST /api/admin/inquiry-tokens/aquatechservice': [201, { token: 'b'.repeat(64), set: true, set_at: '2026-12-31T11:00:00Z' }],
    })
    const wrapper = mount(WebsitesView)
    await flushPromises()
    expect(wrapper.text()).toContain('/api/site-inquiries/aquatechservice')

    await wrapper.findAll('button').find((button) => button.text() === 'Token aanmaken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/admin/inquiry-tokens/aquatechservice')
    expect(wrapper.findAll('[aria-label="Nieuw token"]').map((token) => token.text())).toEqual(['b'.repeat(64)])
  })
})
