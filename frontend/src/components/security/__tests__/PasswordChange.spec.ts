import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import PasswordChange from '../PasswordChange.vue'

async function fillAndSubmit(wrapper: ReturnType<typeof mount>) {
  await wrapper.get('#current-password').setValue('oud wachtwoord')
  await wrapper.get('#new-password').setValue('een nieuw lang wachtwoord')
  await wrapper.get('#repeat-password').setValue('een nieuw lang wachtwoord')
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('PasswordChange', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('confirms a changed password and clears the fields', async () => {
    stubFetch({ 'PUT /api/auth/user/password': [200, {}] })
    const wrapper = mount(PasswordChange)
    await fillAndSubmit(wrapper)
    expect(wrapper.text()).toContain('Je wachtwoord is gewijzigd.')
    expect((wrapper.get('#current-password').element as HTMLInputElement).value).toBe('')
  })

  it('shows field errors from the server', async () => {
    stubFetch({
      'PUT /api/auth/user/password': [
        422,
        { message: 'Ongeldig.', errors: { current_password: ['Het huidige wachtwoord klopt niet.'], password: ['Te kort.'] } },
      ],
    })
    const wrapper = mount(PasswordChange)
    await fillAndSubmit(wrapper)
    expect(wrapper.text()).toContain('Het huidige wachtwoord klopt niet.')
    expect(wrapper.text()).toContain('Te kort.')
    expect(wrapper.text()).not.toContain('Je wachtwoord is gewijzigd.')
  })
})
