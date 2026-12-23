import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import PortaalView from '../../portaal/PortaalView.vue'
import MeldingenView from '../MeldingenView.vue'
import SeizoensherinneringenView from '../SeizoensherinneringenView.vue'

const ID = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const PHOTO = '0193a1c2-7d4e-7f00-8a00-0000000c0101'
const WORK_ORDER = '0193a1c2-7d4e-7f00-8a00-0000000c0201'
const INVOICE = '0193a1c2-7d4e-7f00-8a00-0000000c0301'

const summary = {
  id: ID, number: 'M-2026-0001', customer_id: null, customer_name: 'Jan Tuin', kind: 'storing', kind_label: 'Storing', urgent: true,
  subject: 'Sproeier lekt', status: 'nieuw', status_label: 'Nieuw', work_order_id: null, created_at: '2026-12-12T09:00:00Z', updated_at: '2026-12-12T09:00:00Z',
}
const detail = {
  ...summary, description: 'De sproeier bij het terras lekt al twee dagen.', address: 'Dorpsstraat 1, Nunspeet', phone: '0612345678', email: '',
  preferred: 'Dinsdag', installation_id: null, reply: '', handled_by_name: '', open: true,
  photos: [{ id: PHOTO, mime: 'image/jpeg', width: 800, height: 600, size_bytes: 1000, created_at: '2026-12-12T09:01:00Z' }],
}
const overview = {
  customer: { name: 'Jan Tuin' },
  contact: { company_name: 'AquaTech Service', address: '', email: '', phone: '', website: '' },
  quotes: [], work_orders: [], plans: [],
  invoices: [{ id: INVOICE, number: 'F2026-0001', status: 'definitief', kind: 'factuur', invoice_date: '2026-12-01', due_date: '2026-12-15', total_cents: 12100 }],
}
const payable = {
  online: true,
  invoices: [{ id: INVOICE, number: 'F2026-0001', invoice_date: '2026-12-01', due_date: '2026-12-15', total_cents: 12100, outstanding_cents: 12100, status: 'definitief', overdue: false, paid_at: null, credited: false, payable: true }],
}

async function router(path: string): Promise<Router> {
  const empty = { render: () => null }
  const instance = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/portaal', name: 'portal', component: empty },
      { path: '/portaal/werkorders/:id', name: 'portal-workorder', component: empty },
      { path: '/portaal/offertes/:id', name: 'portal-quote', component: empty },
      { path: '/portaal/locaties/:key', name: 'portal-location', component: empty },
      { path: '/portaal/meldingen/nieuw', name: 'portal-melding-new', component: empty },
      { path: '/portaal/meldingen/:id', name: 'portal-melding', component: empty },
      { path: '/meldingen', name: 'meldingen', component: empty },
      { path: '/meldingen/seizoensherinneringen', name: 'season-reminders', component: empty },
      { path: '/meldingen/:id', name: 'melding', component: empty },
      { path: '/werkorders/:id', name: 'workorder', component: empty },
      { path: '/klanten/:id', name: 'customer', component: empty },
    ],
  })
  await instance.push(path)
  await instance.isReady()
  return instance
}

function bodyOf(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  return JSON.parse(call?.[1]?.body as string)
}

describe('Meldingen', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('lists open meldingen for staff with a link and an urgent status', async () => {
    stubFetch({ 'GET /api/service-requests?open=1': [200, { items: [summary], kinds: {}, statuses: {} }] })
    const wrapper = mount(MeldingenView, { attachTo: document.body, global: { plugins: [await router('/meldingen')] } })
    await flushPromises()
    const row = wrapper.get('tbody tr')
    expect(row.get('a').attributes('href')).toBe(`/meldingen#melding=${ID}`)
    expect(row.text()).toContain('Spoed')
    expect(row.text()).toContain('Nieuw')
  })

  it('saves the answer and note, and sends the status only when it changed', async () => {
    stubFetch({ [`GET /api/service-requests/${ID}`]: [200, { ...detail, note: '' }], [`PUT /api/service-requests/${ID}`]: [200, { ...detail, note: 'Intern', reply: 'We komen dinsdag.' }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(MeldingenView, { attachTo: document.body, global: { plugins: [await router(`/meldingen#melding=${ID}`)] } })
    await flushPromises()
    const textareas = wrapper.findAll('textarea')
    await textareas[0]?.setValue('We komen dinsdag.')
    await textareas[1]?.setValue('Intern')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'PUT')).toEqual({ reply: 'We komen dinsdag.', note: 'Intern' })
    expect(wrapper.text()).toContain('Opgeslagen.')
    expect(wrapper.find(`img[src="/api/service-requests/${ID}/photos/${PHOTO}?thumb=1"]`).exists()).toBe(true)
  })

  it('makes a work order and opens it', async () => {
    stubFetch({
      [`GET /api/service-requests/${ID}`]: [200, { ...detail, note: '' }],
      [`POST /api/service-requests/${ID}/workorder`]: [201, { request: { ...detail, note: '', status: 'ingepland', status_label: 'Werkorder gemaakt', work_order_id: WORK_ORDER }, work_order_id: WORK_ORDER, photos_copied: 1 }],
    })
    const instance = await router(`/meldingen#melding=${ID}`)
    const wrapper = mount(MeldingenView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Werkorder maken')?.trigger('click')
    await flushPromises()
    expect(instance.currentRoute.value.fullPath).toBe(`/werkorders/${WORK_ORDER}`)
  })

  it('shows meldingen and a pay button in Mijn portaal and starts the payment', async () => {
    stubFetch({
      'GET /api/portal': [200, overview],
      'GET /api/portal/invoices': [200, payable],
      'GET /api/portal/requests': [200, { items: [summary] }],
      [`POST /api/portal/invoices/${INVOICE}/pay`]: [200, { checkout_url: 'https://www.mollie.com/checkout/test', paid: false }],
    })
    const assign = vi.fn()
    vi.stubGlobal('location', { assign })
    const wrapper = mount(PortaalView, { attachTo: document.body, global: { plugins: [await router('/portaal')] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Sproeier lekt')
    await wrapper.findAll('button').find((button) => button.text() === 'Nu betalen')?.trigger('click')
    await flushPromises()
    expect(assign).toHaveBeenCalledWith('https://www.mollie.com/checkout/test')
  })

  it('checks the payment after the return from the payment page', async () => {
    const calls = stubFetch({
      'GET /api/portal': [200, overview],
      'GET /api/portal/invoices': [200, { online: false, invoices: [] }],
      'GET /api/portal/requests': [200, { items: [] }],
      [`POST /api/portal/invoices/${INVOICE}/check`]: [200, { status: 'betaald' }],
    })
    const instance = await router(`/portaal?betaald=${INVOICE}`)
    const wrapper = mount(PortaalView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    expect(calls).toContain(`POST /api/portal/invoices/${INVOICE}/check`)
    expect(wrapper.text()).toContain('de betaling is ontvangen')
    expect(instance.currentRoute.value.fullPath).toBe('/portaal')
    expect(wrapper.text()).not.toContain('Nu betalen')
  })

  it('sends a new melding from the window and opens it', async () => {
    stubFetch({ 'GET /api/portal': [200, overview], 'GET /api/portal/invoices': [200, { online: false, invoices: [] }], 'GET /api/portal/requests': [200, { items: [] }], 'POST /api/portal/requests': [201, detail], [`GET /api/portal/requests/${ID}`]: [200, detail] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const instance = await router('/portaal#melden')
    const wrapper = mount(PortaalView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    await wrapper.get('form input[maxlength="200"]').setValue('Sproeier lekt')
    await wrapper.get('textarea').setValue('De sproeier bij het terras lekt al twee dagen.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'POST')).toMatchObject({ kind: 'storing', subject: 'Sproeier lekt', urgent: false })
    expect(instance.currentRoute.value.hash).toBe('')
    expect(wrapper.text()).toContain('is verstuurd')
  })

  it('lets the customer withdraw an open melding', async () => {
    stubFetch({
      'GET /api/portal': [200, overview], 'GET /api/portal/invoices': [200, { online: false, invoices: [] }], 'GET /api/portal/requests': [200, { items: [summary] }],
      [`GET /api/portal/requests/${ID}`]: [200, detail],
      [`POST /api/portal/requests/${ID}/withdraw`]: [200, { ...detail, status: 'ingetrokken', status_label: 'Ingetrokken door klant', open: false }],
    })
    const wrapper = mount(PortaalView, { attachTo: document.body, global: { plugins: [await router(`/portaal#melding=${ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Foto toevoegen')
    await wrapper.findAll('button').find((button) => button.text() === 'Melding intrekken')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Ja, intrekken')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Ingetrokken')
    expect(wrapper.text()).not.toContain('Foto toevoegen')
  })

  it('shows the installatiedossier of an address with photos, meldingen and placed material', async () => {
    const KEY = 'l-aaaaaaaaaaaaaaaa'
    stubFetch({
      [`GET /api/portal/locations/${KEY}`]: [200, {
        key: KEY, address: 'Dorpsstraat 1, 8071 AA Nunspeet',
        installations: [{
          id: WORK_ORDER, number: 'WO-2026-0001', status: 'gereed', status_label: 'Gereed', title: 'Aanleg', address: 'Dorpsstraat 1', planned_date: '2026-12-01',
          completed_on: '2026-12-02', quote_id: null, quote_number: '', plan_title: '', report: { notes: 'Alles werkt.', completed_on: '2026-12-02', signed_by: 'Jan' },
          design: { lawn_m2: 120, sprinklers: 8, zones: 2, pressure_bar: 3.5, flow_m3h: 1.8, main_pipe: '32 mm', level: '' },
          zones: [{ name: 'Zone 1', kind: 'gazon', parts: '4 sproeiers' }],
          photos: [{ id: PHOTO, kind: 'na', caption: '', taken_at: null, created_at: null }],
        }],
        plans: [], quotes: [], requests: [summary],
        materials: [{ code: 'KBI.20.12', description: 'Koppeling', unit: 'st', placed_hundredths: 400 }],
      }],
    })
    const wrapper = mount(PortaalView, { attachTo: document.body, global: { plugins: [await router(`/portaal#locatie=${KEY}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Opgeleverd')
    expect(wrapper.text()).toContain('120 m² gazon')
    expect(wrapper.text()).toContain('Sproeier lekt')
    expect(wrapper.text()).toContain('Koppeling')
    expect(wrapper.find(`img[src="/api/portal/workorders/${WORK_ORDER}/photos/${PHOTO}?thumb=1"]`).exists()).toBe(true)
  })
  it('shows a due seizoensherinnering in Mijn portaal and turns the mails off', async () => {
    const season = { reminders: [{ key: 'voorjaar', title: 'Beregening weer opstarten', text: 'Tijd om op te starten.', date: '2026-03-15' }], subscribed: true }
    const calls = stubFetch({
      'GET /api/portal': [200, overview],
      'GET /api/portal/requests': [200, { items: [] }],
      'GET /api/portal/season': [200, season],
      'PUT /api/portal/season': [200, { ...season, subscribed: false }],
    })
    const wrapper = mount(PortaalView, { attachTo: document.body, global: { plugins: [await router('/portaal')] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Beregening weer opstarten')
    expect(wrapper.find('a[href="/portaal?herinnering=voorjaar"]').exists()).toBe(true)
    const box = wrapper.get<HTMLInputElement>('.pt-season-mail input')
    expect(box.element.checked).toBe(true)
    await box.setValue(false)
    await flushPromises()
    expect(calls).toContain('PUT /api/portal/season')
    expect(box.element.checked).toBe(false)
  })

  it('fills a maintenance request from a seizoensherinnering', async () => {
    stubFetch({
      'GET /api/portal': [200, overview], 'GET /api/portal/invoices': [200, { online: false, invoices: [] }], 'GET /api/portal/requests': [200, { items: [] }],
      'GET /api/portal/season': [200, { reminders: [{ key: 'najaar', title: 'Winterklaar maken', text: '', date: '2026-10-01' }], subscribed: true }],
    })
    const wrapper = mount(PortaalView, { attachTo: document.body, global: { plugins: [await router('/portaal?herinnering=najaar')] } })
    await flushPromises()
    expect(wrapper.find<HTMLInputElement>('form input[type="radio"][value="onderhoud"]').element.checked).toBe(true)
    expect(wrapper.get<HTMLInputElement>('form input[maxlength="200"]').element.value).toBe('Winterklaar maken')
  })

  it('edits the seizoensherinneringen and warns while the module is off', async () => {
    const items = [{ key: 'voorjaar', title: 'Opstarten', month: 3, day: 15, text: 'Tekst' }]
    stubFetch({
      'GET /api/admin/season-reminders': [200, { enabled: false, items }],
      'PUT /api/admin/season-reminders': [200, { enabled: false, items: [...items, { key: 'herinnering-2', title: 'Zomer', month: 1, day: 1, text: '' }] }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(SeizoensherinneringenView, { attachTo: document.body, global: { plugins: [await router('/meldingen/seizoensherinneringen')] } })
    await flushPromises()
    expect(wrapper.text()).toContain('module Seizoensherinneringen staat uit')
    await wrapper.findAll('button').find((button) => button.text() === 'Herinnering toevoegen')?.trigger('click')
    await wrapper.findAll('input')[2]?.setValue('Zomer')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'PUT')).toEqual({ items: [
      { key: 'voorjaar', title: 'Opstarten', month: 3, day: 15, text: 'Tekst' },
      { key: 'herinnering-2', title: 'Zomer', month: 1, day: 1, text: '' },
    ] })
    expect(wrapper.text()).toContain('Seizoensherinneringen opgeslagen.')
  })

  it('sends only the changed text and asks to save it before making a work order (Melding: TAK-0394)', async () => {
    const calls = stubFetch({
      [`GET /api/service-requests/${ID}`]: [200, { ...detail, note: 'Oud', reply: 'Antwoord' }],
      [`PUT /api/service-requests/${ID}`]: [200, { ...detail, note: 'Nieuw', reply: 'Antwoord' }],
      [`POST /api/service-requests/${ID}/workorder`]: [201, { request: { ...detail, note: 'Nieuw', work_order_id: WORK_ORDER }, work_order_id: WORK_ORDER, photos_copied: 0 }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(MeldingenView, { attachTo: document.body, global: { plugins: [await router(`/meldingen#melding=${ID}`)] } })
    await flushPromises()
    const make = async () => {
      await wrapper.findAll('button').find((button) => button.text() === 'Werkorder maken')?.trigger('click')
      await flushPromises()
    }
    await wrapper.findAll('textarea')[1]?.setValue('Nieuw')
    await make()
    expect(wrapper.text()).toContain('nog niet opgeslagen')
    expect(calls).not.toContain(`POST /api/service-requests/${ID}/workorder`)

    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'PUT')).toEqual({ note: 'Nieuw' })
    await make()
    expect(calls).toContain(`POST /api/service-requests/${ID}/workorder`)
  })
})
