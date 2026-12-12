import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import OtherSessions from '../OtherSessions.vue'

describe('OtherSessions', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('signs out everywhere else and says so', async () => {
    const calls = stubFetch({ 'POST /api/account/sessions/end-others': [200, { ended_sessions: 1 }] })
    const wrapper = mount(OtherSessions)
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/account/sessions/end-others')
    expect(wrapper.text()).toContain('Je bent op alle andere apparaten uitgelogd.')
  })

  it('shows an error instead of a success message', async () => {
    stubFetch({ 'POST /api/account/sessions/end-others': [429, { message: 'Te veel pogingen.' }] })
    const wrapper = mount(OtherSessions)
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Te veel verzoeken.')
    expect(wrapper.text()).not.toContain('Je bent op alle andere apparaten uitgelogd.')
  })
})
