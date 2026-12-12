import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import PasswordConfirm from '../PasswordConfirm.vue'

describe('PasswordConfirm', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('emits confirmed after a correct password', async () => {
    stubFetch({ 'POST /api/auth/user/confirm-password': [201] })
    const wrapper = mount(PasswordConfirm)
    await wrapper.get('#confirm-password').setValue('geheim')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('confirmed')).toHaveLength(1)
  })

  it('shows the error for a wrong password and can be cancelled', async () => {
    stubFetch({
      'POST /api/auth/user/confirm-password': [422, { message: 'Onjuist.', errors: { password: ['Het wachtwoord klopt niet.'] } }],
    })
    const wrapper = mount(PasswordConfirm)
    await wrapper.get('#confirm-password').setValue('fout')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Het wachtwoord klopt niet.')
    expect(wrapper.emitted('confirmed')).toBeUndefined()

    const cancel = wrapper.findAll('button').find((b) => b.attributes('type') === 'button')
    await cancel?.trigger('click')
    expect(wrapper.emitted('cancel')).toHaveLength(1)
  })
})
