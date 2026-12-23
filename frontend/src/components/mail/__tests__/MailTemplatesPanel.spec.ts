import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import MailTemplatesPanel from '../MailTemplatesPanel.vue'

const row = {
  key: 'account_reset',
  base: 'account_reset',
  variant: null as string | null,
  followsHandel: false,
  group: 'Webshop: account',
  name: 'Nieuw wachtwoord kiezen',
  subject: 'Nieuw wachtwoord kiezen',
  body: 'Beste {klant},\n\n{link}',
  defaultSubject: 'Nieuw wachtwoord kiezen',
  defaultBody: 'Beste {klant},\n\n{link}',
  custom: false,
  required: ['link'],
  fields: [{ name: 'klant', explanation: 'De naam van de klant' }, { name: 'link', explanation: 'De link' }],
}

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(MailTemplatesPanel, { attachTo: document.body, global: { stubs: { RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' } } } })
  await flushPromises()
  return { wrapper, fetchSpy }
}

describe('MailTemplatesPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('lists every template collapsed', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/mail-templates': [200, { data: [row] }] })
    expect(wrapper.text()).toContain('Webshop: account')
    const details = wrapper.get('details')
    expect(details.attributes('open')).toBeUndefined()
    expect(details.text()).toContain('Nieuw wachtwoord kiezen')
  })

  it('links to the screens of mails with their own setting', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/mail-templates': [200, { data: [row] }] })
    const hrefs = wrapper.findAll('a').map((link) => link.attributes('href'))
    expect(hrefs).toContain('/offertes/instellingen')
    expect(hrefs).toContain('/facturen/instellingen')
  })

  it('saves a changed text and marks it as custom', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/mail-templates': [200, { data: [row] }],
      'PUT /api/admin/mail-templates/account_reset': [200, { data: [{ ...row, subject: 'Kies een wachtwoord', custom: true }] }],
    })
    await wrapper.get('input').setValue('Kies een wachtwoord')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(call?.[1]?.body as string)).toEqual({ subject: 'Kies een wachtwoord', body: row.body })
    expect(wrapper.text()).toContain('Aangepast')
    expect(wrapper.text()).toContain('De tekst is opgeslagen.')
  })

  it('shows a preview in a sandboxed frame', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-templates': [200, { data: [row] }],
      'POST /api/admin/mail-templates/account_reset/preview': [200, { subject: 'Nieuw wachtwoord kiezen', url: '/api/admin/mail-layout/preview/abc' }],
      'GET /api/admin/mail-layout/preview/abc': [200, {}],
    })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorbeeld tonen')
    await button?.trigger('click')
    await flushPromises()
    expect(wrapper.get('iframe').attributes('sandbox')).toBe('')
    // The API only treats the frame request as the signed-in SPA when it carries a same-origin Referer.
    expect(wrapper.get('iframe').attributes('referrerpolicy')).toBe('same-origin')
    expect(wrapper.get('iframe').attributes('src')).toBe('/api/admin/mail-layout/preview/abc')
  })

  it('explains every field under the text', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/mail-templates': [200, { data: [row] }] })
    const legend = wrapper.get('dl.legend').text()
    expect(legend).toContain('{klant}')
    expect(legend).toContain('De naam van de klant')
  })

  it('shows a readable Dutch error instead of raw JSON when the preview page fails', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-templates': [200, { data: [row] }],
      'POST /api/admin/mail-templates/account_reset/preview': [200, { subject: 'Nieuw wachtwoord kiezen', url: '/api/admin/mail-layout/preview/abc' }],
      'GET /api/admin/mail-layout/preview/abc': [500, { message: 'Server Error' }],
    })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorbeeld tonen')
    await button?.trigger('click')
    await flushPromises()
    expect(wrapper.find('iframe').exists()).toBe(false)
    expect(wrapper.text()).toContain('Het voorbeeld kon niet worden getoond.')
  })

  it('says the user is signed out when the preview page answers 401', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-templates': [200, { data: [row] }],
      'POST /api/admin/mail-templates/account_reset/preview': [200, { subject: 'Nieuw wachtwoord kiezen', url: '/api/admin/mail-layout/preview/abc' }],
      'GET /api/admin/mail-layout/preview/abc': [401, { message: 'Unauthenticated.' }],
    })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorbeeld tonen')
    await button?.trigger('click')
    await flushPromises()
    expect(wrapper.find('iframe').exists()).toBe(false)
    expect(wrapper.text()).toContain('Je bent niet meer ingelogd.')
    expect(wrapper.text()).not.toContain('Unauthenticated')
  })

  it('closes the preview with the cross and collapses the text again', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-templates': [200, { data: [row] }],
      'POST /api/admin/mail-templates/account_reset/preview': [200, { subject: 'Nieuw wachtwoord kiezen', url: '/api/admin/mail-layout/preview/abc' }],
      'GET /api/admin/mail-layout/preview/abc': [200, {}],
    })
    const details = wrapper.get('details')
    ;(details.element as HTMLDetailsElement).open = true
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorbeeld tonen')?.trigger('click')
    await flushPromises()
    expect(wrapper.find('iframe').exists()).toBe(true)
    await wrapper.get('button[aria-label="Voorbeeld sluiten"]').trigger('click')
    expect(wrapper.find('iframe').exists()).toBe(false)
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Inklappen')?.trigger('click')
    expect((details.element as HTMLDetailsElement).open).toBe(false)
  })

  it('shows the versions of a mail behind a switch and keeps typed text (TAK-0406)', async () => {
    const trade = { ...row, key: 'quote_accepted', base: 'quote_accepted', variant: 'Handel', name: 'Bevestiging na akkoord', required: [] }
    const installation = { ...trade, key: 'quote_accepted_installatie', variant: 'Installatie', followsHandel: true }
    const { wrapper } = await mountWith({
      'GET /api/admin/mail-templates': [200, { data: [trade, installation] }],
      'PUT /api/admin/mail-templates/quote_accepted': [200, { data: [{ ...trade, subject: 'Nieuw', custom: true }, { ...installation, subject: 'Nieuw', defaultSubject: 'Nieuw' }] }],
    })
    expect(wrapper.findAll('details')).toHaveLength(1)
    const [first, second] = wrapper.findAll('form')
    await second?.get('textarea').setValue('Eigen tekst')
    await first?.get('input').setValue('Nieuw')
    await first?.trigger('submit')
    await flushPromises()
    // Installatie follows the new subject of Handel, the typed text stays.
    expect(second?.get('input').element.value).toBe('Nieuw')
    expect(second?.get('textarea').element.value).toBe('Eigen tekst')
    expect(second?.text()).toContain('de tekst van Handel geldt')
    await wrapper.findAll('button').find((button) => button.text() === 'Installatie')?.trigger('click')
    expect(first?.attributes('style')).toContain('display: none')
  })
})
