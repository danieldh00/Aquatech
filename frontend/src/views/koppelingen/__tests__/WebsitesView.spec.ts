import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import WebsitesView from '../WebsitesView.vue'

const boxes = [
  { site: 'aquatechshop', label: 'Aquatechshop', mailbox: 'aanvraag@aquatechshop.nl', read_at: '2026-12-31T10:00:00Z', error: null },
  { site: 'aquatechservice', label: 'Aquatechservice', mailbox: 'aanvraag@aquatechservice.nl', read_at: null, error: 'Microsoft weigerde het postvak lezen (HTTP 403).' },
]
const tokens = {
  'GET /api/admin/inquiry-tokens/aquatechservice': [200, { set: false, set_at: null }],
  'GET /api/admin/inquiry-tokens/aquatechshop': [200, { set: true, set_at: '2026-12-31T10:00:00Z' }],
} satisfies Parameters<typeof stubFetch>[0]

describe('WebsitesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('makes a token for one site and shows where its aanvragen go', async () => {
    const calls = stubFetch({
      ...tokens,
      'GET /api/admin/inquiry-mail': [200, { allowed: false, configured: false, secret_until: null, boxes }],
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

  it('shows both mailboxes and what goes wrong, and offers the setup only on the real Hub', async () => {
    stubFetch({ ...tokens, 'GET /api/admin/inquiry-mail': [200, { allowed: true, configured: true, secret_until: '2099-01-01', boxes }] })
    const wrapper = mount(WebsitesView)
    await flushPromises()
    expect(wrapper.text()).toContain('aanvraag@aquatechshop.nl')
    expect(wrapper.text()).toContain('HTTP 403')
    expect(wrapper.text()).toContain('Automatisch inrichten met Microsoft')

    stubFetch({ ...tokens, 'GET /api/admin/inquiry-mail': [200, { allowed: false, configured: false, secret_until: null, boxes }] })
    const test = mount(WebsitesView)
    await flushPromises()
    expect(test.text()).toContain('Dit is een testomgeving')
    expect(test.text()).not.toContain('Automatisch inrichten met Microsoft')
  })
})
