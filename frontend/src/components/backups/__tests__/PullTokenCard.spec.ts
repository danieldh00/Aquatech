import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import PullTokenCard from '../PullTokenCard.vue'

describe('PullTokenCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('makes the token for the Proxmox restore test and shows it once', async () => {
    const calls = stubFetch({
      'GET /api/admin/backups/pull-token': [200, { set: false, set_at: null }],
      'POST /api/admin/backups/pull-token': [201, { token: 'b'.repeat(64), set: true, set_at: '2026-12-21T20:30:00Z' }],
    })
    const wrapper = mount(PullTokenCard)
    await flushPromises()
    expect(wrapper.text()).toContain('de Proxmox kan nog geen back-ups ophalen')
    expect(wrapper.text()).toContain('/api/backups')

    await wrapper.findAll('button').find((button) => button.text() === 'Token aanmaken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/admin/backups/pull-token')
    expect(wrapper.find('[aria-label="Nieuw token"]').text()).toBe('b'.repeat(64))
    expect(wrapper.text()).toContain('servertaak 0022')
  })
})
