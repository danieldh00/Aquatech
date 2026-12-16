import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import MailOpmaakView from '../MailOpmaakView.vue'

const layout = {
  logoMode: 'document',
  logo: '',
  logoPosition: 'left',
  logoHeight: 40,
  headerStyle: 'band',
  headerColor: '',
  buttonColor: '',
  accentColor: '',
  showCompanyInFooter: true,
  footerText: '',
}
const templates = { data: [] }
const overview = { data: layout, defaults: layout, effective: { headerColor: '#172f5e', buttonColor: '#19924f', accentColor: '#2cb0c0', hasLogo: true } }

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(MailOpmaakView, { attachTo: document.body, global: { stubs: { RouterLink: true } } })
  await flushPromises()
  return { wrapper, fetchSpy }
}

describe('MailOpmaakView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the layout cards', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/mail-layout': [200, overview], 'GET /api/admin/mail-templates': [200, templates] })
    expect(wrapper.text()).toContain('Voorbeeld')
    expect(wrapper.find('#mail-layout-form').exists()).toBe(true)
  })

  it('saves the whole layout and confirms', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/mail-layout': [200, overview], 'GET /api/admin/mail-templates': [200, templates],
      'PUT /api/admin/mail-layout': [200, overview],
    })
    await wrapper.get('input[name="showCompanyInFooter"]').setValue(false)
    await wrapper.get('#mail-layout-form').trigger('submit')
    await flushPromises()
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(call?.[1]?.body as string)).toEqual({ ...layout, showCompanyInFooter: false })
    expect(wrapper.text()).toContain('De mailopmaak is opgeslagen.')
  })

  it('shows a field error from the server', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-layout': [200, overview], 'GET /api/admin/mail-templates': [200, templates],
      'PUT /api/admin/mail-layout': [422, { message: 'Ongeldig', errors: { headerColor: ['Te licht voor witte tekst.'] } }],
    })
    await wrapper.get('#mail-layout-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Te licht voor witte tekst.')
  })

  it('opens the layout preview in a frame that sends a same-origin referrer', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-layout': [200, overview], 'GET /api/admin/mail-templates': [200, templates],
      'POST /api/admin/mail-layout/preview': [200, { subject: 'x', url: '/api/admin/mail-layout/preview/abc' }],
      'GET /api/admin/mail-layout/preview/abc': [200, {}],
    })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorbeeld tonen')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('iframe').attributes('referrerpolicy')).toBe('same-origin')
  })

  it('shows a Dutch message instead of raw JSON when the layout preview answers 401', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-layout': [200, overview], 'GET /api/admin/mail-templates': [200, templates],
      'POST /api/admin/mail-layout/preview': [200, { subject: 'x', url: '/api/admin/mail-layout/preview/abc' }],
      'GET /api/admin/mail-layout/preview/abc': [401, { message: 'Unauthenticated.' }],
    })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorbeeld tonen')?.trigger('click')
    await flushPromises()
    expect(wrapper.find('iframe').exists()).toBe(false)
    expect(wrapper.text()).toContain('Je bent niet meer ingelogd.')
  })

  it('closes the layout preview with the cross', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-layout': [200, overview], 'GET /api/admin/mail-templates': [200, templates],
      'POST /api/admin/mail-layout/preview': [200, { subject: 'x', url: '/api/admin/mail-layout/preview/abc' }],
      'GET /api/admin/mail-layout/preview/abc': [200, {}],
    })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorbeeld tonen')?.trigger('click')
    await flushPromises()
    await wrapper.get('button[aria-label="Voorbeeld sluiten"]').trigger('click')
    expect(wrapper.find('iframe').exists()).toBe(false)
  })
})
