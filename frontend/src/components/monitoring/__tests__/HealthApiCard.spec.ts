import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import HealthApiCard from '../HealthApiCard.vue'

const TOKEN = 'a'.repeat(64)

describe('HealthApiCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('makes a token, shows it once and offers to copy it', async () => {
    const calls = stubFetch({
      'GET /api/admin/health-token': [200, { set: false, set_at: null }],
      'POST /api/admin/health-token': [201, { token: TOKEN, set: true, set_at: '2026-12-21T06:30:00Z' }],
    })
    const wrapper = mount(HealthApiCard)
    await flushPromises()
    expect(wrapper.text()).toContain('Nog geen token')
    expect(wrapper.text()).toContain('/health/logs')

    await wrapper.findAll('button').find((button) => button.text() === 'Token aanmaken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/admin/health-token')
    expect(wrapper.find('[aria-label="Nieuw token"]').text()).toBe(TOKEN)
    expect(wrapper.text()).toContain('Token vervangen')

    const writeText = vi.fn(() => Promise.resolve())
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    await wrapper.findAll('button').find((button) => button.text() === 'Kopiëren')?.trigger('click')
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith(TOKEN)
    expect(wrapper.text()).toContain('Gekopieerd')
  })

  it('says a token is set and that replacing invalidates it, without showing it', async () => {
    stubFetch({ 'GET /api/admin/health-token': [200, { set: true, set_at: '2026-12-20T10:00:00Z' }] })
    const wrapper = mount(HealthApiCard)
    await flushPromises()
    expect(wrapper.text()).toContain('Token ingesteld')
    expect(wrapper.text()).toContain('Vervangen maakt het huidige token direct ongeldig.')
    expect(wrapper.find('[aria-label="Nieuw token"]').exists()).toBe(false)
  })
})
