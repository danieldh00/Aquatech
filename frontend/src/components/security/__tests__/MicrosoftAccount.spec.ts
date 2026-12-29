import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import MicrosoftAccount from '../MicrosoftAccount.vue'

const path = '/api/account/microsoft'
const none = { available: true, account: null, linked_at: null }
const linked = { available: true, account: 'bea@example.com', linked_at: '2026-12-29T10:00:00+00:00' }

async function mountWith(routes: Routes, address = '/') {
  const calls = stubFetch(routes)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<p />' } }] })
  await router.push(address)
  const wrapper = mount(MicrosoftAccount, { global: { plugins: [router] } })
  await flushPromises()
  return { calls, wrapper }
}

describe('MicrosoftAccount', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('stays away when the organisation does not use it, or the server gives no answer', async () => {
    expect((await mountWith({ [`GET ${path}`]: [200, { ...none, available: false }] })).wrapper.text()).toBe('')
    expect((await mountWith({})).wrapper.text()).toBe('')
  })

  it('asks for the password and a code before it leaves for Microsoft', async () => {
    const assign = vi.fn()
    vi.stubGlobal('location', { assign })
    const { calls, wrapper } = await mountWith({
      [`GET ${path}`]: [200, none],
      [`POST ${path}`]: [200, { url: 'https://login.microsoftonline.com/t/oauth2/v2.0/authorize' }],
    })
    await wrapper.get('button').trigger('click')
    const [password, code] = wrapper.findAll('input')
    await password?.setValue('een lang wachtwoord')
    await code?.setValue('123 456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent(`POST ${path}`)).toEqual({ password: 'een lang wachtwoord', code: '123456' })
    expect(assign).toHaveBeenCalledWith('https://login.microsoftonline.com/t/oauth2/v2.0/authorize')
  })

  it('leaves for no other address than Microsoft', async () => {
    const assign = vi.fn()
    vi.stubGlobal('location', { assign })
    const { wrapper } = await mountWith({ [`GET ${path}`]: [200, none], [`POST ${path}`]: [200, { url: 'https://example.com/' }] })
    await wrapper.get('button').trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(assign).not.toHaveBeenCalled()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })

  it('shows a wrong code at its field', async () => {
    const { wrapper } = await mountWith({ [`GET ${path}`]: [200, none], [`POST ${path}`]: [422, { message: 'x', errors: { code: ['De code klopt niet.'] } }] })
    await wrapper.get('button').trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('De code klopt niet.')
  })

  it('shows the linked account and unlinks it', async () => {
    const scroll = vi.fn()
    Element.prototype.scrollIntoView = scroll
    const routes: Routes = { [`GET ${path}`]: [200, linked], [`DELETE ${path}`]: [200, { unlinked: true }] }
    const { calls, wrapper } = await mountWith(routes, '/?microsoft=gekoppeld')
    expect(wrapper.text()).toContain('Je Microsoft-account is gekoppeld.')
    expect(wrapper.text()).toContain('bea@example.com sinds 29 december 2026.')
    expect(scroll).toHaveBeenCalledOnce()

    routes[`GET ${path}`] = [200, none]
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE ${path}`)
    expect(wrapper.text()).toContain('is ontkoppeld')
    expect(wrapper.get('button').text()).toBe('Microsoft-account koppelen')
  })

  it('still shows and unlinks an account when the organisation switched it off', async () => {
    const { wrapper } = await mountWith({ [`GET ${path}`]: [200, { ...linked, available: false }] })
    expect(wrapper.text()).toContain('staat nu uit')
    expect(wrapper.get('button').text()).toBe('Ontkoppelen')
  })
})
