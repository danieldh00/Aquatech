import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import RecoveryCodes from '../RecoveryCodes.vue'

describe('RecoveryCodes', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('copies all codes, one per line, and emits done', async () => {
    const writeText = vi.fn(() => Promise.resolve())
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    const wrapper = mount(RecoveryCodes, { props: { codes: ['a-1', 'b-2'] } })

    const [copy, done] = wrapper.findAll('button')
    await copy?.trigger('click')
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith('a-1\nb-2')

    await done?.trigger('click')
    expect(wrapper.emitted('done')).toHaveLength(1)
  })

  it('says so when copying is not allowed', async () => {
    vi.stubGlobal('navigator', { clipboard: { writeText: () => Promise.reject(new Error('denied')) } })
    const wrapper = mount(RecoveryCodes, { props: { codes: ['a-1'] } })
    await wrapper.findAll('button')[0]?.trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('Kopiëren lukte niet')
  })
})
