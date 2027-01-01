import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import { serve } from '@/__tests__/json-server'

import TwoFactorSetup from '../TwoFactorSetup.vue'

const svg = '<svg xmlns="http://www.w3.org/2000/svg"/>'
const qr = { svg, url: 'otpauth://totp/Dashboard:eigenaar?secret=JBSWY3DPEHPK3PXP' }
const codes = ['aaaa-1111', 'bbbb-2222']

function buttonByText(wrapper: ReturnType<typeof mount>, text: string) {
  const button = wrapper.findAll('button').find((b) => b.text() === text)
  if (!button) throw new Error(`button "${text}" not found`)
  return button
}

describe('TwoFactorSetup', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('sets up 2FA: QR code and manual key, confirm with a code, then shows the recovery codes', async () => {
    const calls = stubFetch({
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: true }],
      'POST /api/auth/user/two-factor-authentication': [200, {}],
      'GET /api/auth/user/two-factor-qr-code': [200, qr],
      'GET /api/auth/user/two-factor-recovery-codes': [200, codes],
      'POST /api/auth/user/confirmed-two-factor-authentication': [200, {}],
    })
    const wrapper = mount(TwoFactorSetup, { props: { enabled: false } })

    await buttonByText(wrapper, 'Tweestapsverificatie instellen').trigger('click')
    await flushPromises()
    const img = wrapper.get('img')
    expect(img.attributes('src')).toBe(`data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`)
    expect(wrapper.text()).toContain('JBSWY3DPEHPK3PXP')

    await wrapper.get('#setup-code').setValue('123 456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/auth/user/confirmed-two-factor-authentication')
    expect(wrapper.text()).toContain('bbbb-2222')

    await buttonByText(wrapper, 'Ik heb ze bewaard').trigger('click')
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('reads the recovery codes before the confirmation: after it the server refuses them', async () => {
    let confirmed = false
    serve({
      'GET /api/auth/user/confirmed-password-status': () => ({ confirmed: true }),
      'POST /api/auth/user/two-factor-authentication': () => ({}),
      'GET /api/auth/user/two-factor-qr-code': () => qr,
      'GET /api/auth/user/two-factor-recovery-codes': () => (confirmed ? new Response('{}', { status: 409 }) : codes),
      'POST /api/auth/user/confirmed-two-factor-authentication': () => { confirmed = true; return {} },
    })
    const wrapper = mount(TwoFactorSetup, { props: { enabled: false } })
    await buttonByText(wrapper, 'Tweestapsverificatie instellen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).not.toContain('aaaa-1111')
    await wrapper.get('#setup-code').setValue('123456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('aaaa-1111')
    expect(wrapper.find('img').exists()).toBe(false)
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('makes new recovery codes with the password and a code from the app', async () => {
    const calls = serve({ 'POST /api/account/two-factor/recovery-codes': () => ({ codes }) })
    const wrapper = mount(TwoFactorSetup, { props: { enabled: true } })
    await wrapper.get('#off-password').setValue('Tuin-Plan-2026!')
    await wrapper.get('#off-code').setValue('123 456')
    await buttonByText(wrapper, 'Nieuwe herstelcodes maken').trigger('click')
    await flushPromises()
    expect(calls.map((call) => call.body)).toEqual([{ password: 'Tuin-Plan-2026!', code: '123456' }])
    expect(wrapper.text()).toContain('aaaa-1111')
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('says why there are no new recovery codes', async () => {
    serve({ 'POST /api/account/two-factor/recovery-codes': () => new Response(JSON.stringify({ message: 'x', errors: { code: ['De code klopt niet.'] } }), { status: 422 }) })
    const wrapper = mount(TwoFactorSetup, { props: { enabled: true } })
    await buttonByText(wrapper, 'Nieuwe herstelcodes maken').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toBe('De code klopt niet.')
    expect(wrapper.find('#off-password').exists()).toBe(true)
  })

  it('shows the server message for a wrong code and stays on the scan step', async () => {
    stubFetch({
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: true }],
      'POST /api/auth/user/two-factor-authentication': [200, {}],
      'GET /api/auth/user/two-factor-qr-code': [200, qr],
      'GET /api/auth/user/two-factor-recovery-codes': [200, codes],
      'POST /api/auth/user/confirmed-two-factor-authentication': [
        422,
        { message: 'De code is ongeldig.', errors: { code: ['De code is ongeldig.'] } },
      ],
    })
    const wrapper = mount(TwoFactorSetup, { props: { enabled: false } })
    await buttonByText(wrapper, 'Tweestapsverificatie instellen').trigger('click')
    await flushPromises()
    await wrapper.get('#setup-code').setValue('000000')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('De code is ongeldig.')
    expect(wrapper.find('img').exists()).toBe(true)
  })

  it('can cancel halfway through the setup', async () => {
    stubFetch({
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: true }],
      'POST /api/auth/user/two-factor-authentication': [200, {}],
      'GET /api/auth/user/two-factor-qr-code': [200, qr],
      'GET /api/auth/user/two-factor-recovery-codes': [200, codes],
    })
    const wrapper = mount(TwoFactorSetup, { props: { enabled: false, required: true } })
    await buttonByText(wrapper, 'Tweestapsverificatie instellen').trigger('click')
    await flushPromises()
    await buttonByText(wrapper, 'Annuleren').trigger('click')
    expect(wrapper.find('img').exists()).toBe(false)
    expect(wrapper.text()).toContain('Tweestapsverificatie is verplicht')
    expect(wrapper.emitted('changed')).toBeUndefined()
  })

  it('when on: shows the remaining recovery codes and turns 2FA off with password + code', async () => {
    const calls = stubFetch({ 'POST /api/account/two-factor/disable': [200, { disabled: true }] })
    const wrapper = mount(TwoFactorSetup, { props: { enabled: true, recoveryLeft: 10 } })
    expect(wrapper.text()).toContain('Nog 10 herstelcodes over.')
    expect(wrapper.text()).toContain('Aan')
    await wrapper.get('#off-password').setValue('Tuin-Plan-2026!')
    await wrapper.get('#off-code').setValue('123456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/account/two-factor/disable')
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('says that the password is wrong when turning it off', async () => {
    stubFetch({ 'POST /api/account/two-factor/disable': [422, { message: 'x', errors: { password: ['Het wachtwoord klopt niet.'] } }] })
    const wrapper = mount(TwoFactorSetup, { props: { enabled: true } })

    await wrapper.get('#off-password').setValue('fout')
    await wrapper.get('#off-code').setValue('123456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('Het wachtwoord klopt niet.')
  })
})
