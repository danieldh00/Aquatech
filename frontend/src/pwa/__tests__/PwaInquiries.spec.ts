import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Component } from 'vue'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { ALL_RIGHTS } from '@/__tests__/all-rights'
import { owner, routeFetcher, signIn, type Routes } from '@/__tests__/fake-api'

import { pwaActions } from '../in-pwa'
import { pwaRoutes } from '../router'
import PwaTabBar from '../PwaTabBar.vue'
import PwaInquiriesView from '../views/PwaInquiriesView.vue'
import PwaInquiryView from '../views/PwaInquiryView.vue'
import PwaSiteFiguresView from '../views/PwaSiteFiguresView.vue'
import PwaStartView from '../views/PwaStartView.vue'

/** Aanvragen and Websitecijfers in the mobile app (Melding: TAK-0665). */
const id = '0193a1c2-7d4e-7f00-8a00-0000000f0001'
const other = '0193a1c2-7d4e-7f00-8a00-0000000f0002'
const summary = {
  id, number: 'SH-1001', site: 'aquatechshop', site_label: 'Aquatechshop', kind: 'product', kind_label: 'Vraag over een product', name: 'Petra Visser', excerpt: 'Past deze sproeier?', status: 'nieuw', status_label: 'Nieuw',
  assigned_to: null as string | null, assignee_name: null as string | null, customer_id: null as string | null, customer_name: null as string | null, created_at: '2026-12-30T10:12:00Z',
}
const inquiry = { ...summary, email: 'petra@example.com', phone: '06 1234 5678', address: '', reference: '', origin: '', photo: 'image/jpeg', message: 'Past deze sproeier?', note: 'Bel na 17 uur', closed_at: null, lesson: null, messages: [] as object[] }
const statuses = { nieuw: 'Nieuw', in_behandeling: 'In behandeling', wacht_op_klant: 'Wacht op klant', afgehandeld: 'Afgehandeld' }
const detail = { inquiry, people: [{ id: other, name: 'Daan' }], statuses, reply_blocked: null as string | null }
const own = { id: other, direction: 'uit', name: 'Daan', email: '', subject: 'Re: vraag', body: 'Ja, die past.', status: 'wacht', error: null, automatic: false, can_retry: false, sent_at: '2026-12-31T09:00:00Z', files: [] }
const list = (rest: string) => `GET /api/inquiries?${rest}`
const page = (items: object[], total = items.length) => [200, { items, total, kinds: {}, statuses }] as [number, unknown]
const open = `GET /api/inquiries/${id}`
const reply = `POST /api/inquiries/${id}/replies`

let sent: { route: string; key: string | null; body: unknown }[] = []
let mounted: VueWrapper[] = []

function stub(routes: Routes): string[] {
  const calls: string[] = []
  const answer = routeFetcher(routes, calls)
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (typeof init?.body === 'string') sent.push({ route: `${init.method ?? ''} ${typeof input === 'string' ? input : ''}`, key: new Headers(init.headers).get('Idempotency-Key'), body: JSON.parse(init.body) })
    return answer(input, init)
  })
  return calls
}

async function show(view: Component, path: string, props: Record<string, unknown> = {}): Promise<{ wrapper: VueWrapper; router: Router }> {
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push(path)
  const wrapper = mount(view, { props, attachTo: document.body, global: { plugins: [router] } })
  mounted.push(wrapper)
  await flushPromises()
  return { wrapper, router }
}

function button(wrapper: VueWrapper, text: string) {
  const found = wrapper.findAll('button').find((item) => item.text() === text)
  if (!found) throw new Error(`No button ${text}`)
  return found
}

describe('aanvragen in the mobile app', () => {
  beforeEach(async () => {
    document.body.classList.add('pwa')
    Element.prototype.scrollIntoView = vi.fn()
    sent = []
    mounted = []
    await signIn()
  })
  afterEach(() => {
    for (const wrapper of mounted) wrapper.unmount()
    document.body.classList.remove('pwa')
    localStorage.clear()
    vi.unstubAllGlobals()
  })

  it('lists what is open on both sites, and one site or the next page on request', async () => {
    const shop = { ...summary, id: other, number: 'AS-1001', site: 'aquatechservice', site_label: 'Aquatechservice', name: 'Jan Tuin' }
    const calls = stub({
      [list('status=open&page=1&per_page=25')]: page([summary], 2),
      // A new one came in meanwhile, so a row comes twice.
      [list('status=open&page=2&per_page=25')]: page([summary, shop], 2),
      [list('site=aquatechservice&status=open&page=1&per_page=25')]: page([shop]),
    })
    const { wrapper } = await show(PwaInquiriesView, '/aanvragen')
    expect(wrapper.findAll('.pwa-item').map((item) => item.attributes('href'))).toEqual([`/aanvragen/${id}`])
    expect(wrapper.get('.pwa-item').text()).toContain('SH-1001')

    await button(wrapper, 'Meer tonen (1 van 2)').trigger('click')
    await flushPromises()
    expect(wrapper.findAll('.pwa-item').map((item) => item.attributes('href'))).toEqual([`/aanvragen/${id}`, `/aanvragen/${other}`])

    await wrapper.get('#pwa-aanvragen-site').setValue('aquatechservice')
    await flushPromises()
    expect(wrapper.findAll('.pwa-item').map((item) => item.attributes('href'))).toEqual([`/aanvragen/${other}`])
    expect(calls).toHaveLength(3)
  })

  it('loads again when the app comes back to the foreground', async () => {
    const calls = stub({ [list('status=open&page=1&per_page=25')]: page([]) })
    const { wrapper } = await show(PwaInquiriesView, '/aanvragen')
    expect(wrapper.text()).toContain('Er staat niets open.')
    document.dispatchEvent(new Event('visibilitychange'))
    await flushPromises()
    expect(calls).toHaveLength(2)
  })

  it('asks for one site from the address', async () => {
    const calls = stub({ [list('site=aquatechservice&status=alles&page=1&per_page=25')]: page([summary]) })
    await show(PwaInquiriesView, '/aanvragen?site=aquatechservice&status=alles')
    expect(calls).toEqual([list('site=aquatechservice&status=alles&page=1&per_page=25')])
  })

  it('answers the customer; a retry after a lost answer carries the same key', async () => {
    const routes: Routes = { [open]: [200, detail], [reply]: [500, { message: 'x' }] }
    stub(routes)
    const { wrapper } = await show(PwaInquiryView, `/aanvragen/${id}`, { id })
    expect(wrapper.get('.photo').attributes()).toMatchObject({ download: '' })
    expect(wrapper.get('.photo').attributes('target')).toBeUndefined()
    expect(wrapper.text()).toContain('Bel na 17 uur')
    expect(pwaActions.value.map((action) => action.label)).toEqual(['Bellen', 'Antwoorden'])
    pwaActions.value[1]?.run?.()
    expect(document.activeElement?.tagName).toBe('TEXTAREA')
    const field = wrapper.get('textarea').element
    expect(field.selectionStart).toBe(field.value.indexOf('\n\n') + 2)

    await wrapper.get('textarea').setValue('Beste,\n\nHalf antw\n\nMet vriendelijke groet,')
    pwaActions.value[1]?.run?.()
    expect(field.selectionStart).toBe('Beste,\n\nHalf antw'.length)
    await wrapper.get('textarea').setValue('Ja, die past.')
    pwaActions.value[1]?.run?.()
    expect(field.selectionStart).toBe('Ja, die past.'.length)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    routes[reply] = [201, { inquiry: { ...inquiry, status: 'wacht_op_klant', status_label: 'Wacht op klant', messages: [own] } }]
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    const replies = sent.filter((request) => request.route === reply)
    expect(replies.map((request) => request.body)).toEqual([{ message: 'Ja, die past.', status: 'wacht_op_klant' }, { message: 'Ja, die past.', status: 'wacht_op_klant' }])
    expect(replies[0]?.key).toBeTruthy()
    expect(replies[1]?.key).toBe(replies[0]?.key)
    expect(wrapper.get('.message.own').text()).toContain('Ja, die past.')
    // Sent, so nothing is kept on the phone.
    expect(Object.keys(localStorage).filter((key) => key.includes(`aanvraag:${id}`))).toEqual([])
  })

  it('keeps a half-written reply when the phone closes the app', async () => {
    stub({ [open]: [200, detail] })
    const first = await show(PwaInquiryView, `/aanvragen/${id}`, { id })
    await first.wrapper.get('textarea').setValue('Half antw')
    first.wrapper.unmount()
    mounted = []
    const { wrapper } = await show(PwaInquiryView, `/aanvragen/${id}`, { id })
    expect(wrapper.get('textarea').element.value).toBe('Half antw')
    await button(wrapper, 'Wissen').trigger('click')
    expect(wrapper.get('textarea').element.value).toContain('Beste Petra')
  })

  it('never mails a reply twice after the app was closed on it', async () => {
    const routes: Routes = { [open]: [200, detail], [reply]: [500, { message: 'x' }] }
    stub(routes)
    const first = await show(PwaInquiryView, `/aanvragen/${id}`, { id })
    await first.wrapper.get('textarea').setValue('Ja, die past.')
    await first.wrapper.get('form').trigger('submit')
    await flushPromises()
    first.wrapper.unmount()
    mounted = []

    // Opened again: the same reply goes out with the same key, and the screen is left before the answer is in.
    routes[reply] = [201, { inquiry: { ...inquiry, messages: [own] } }]
    const second = await show(PwaInquiryView, `/aanvragen/${id}`, { id })
    await second.wrapper.get('form').trigger('submit')
    second.wrapper.unmount()
    mounted = []
    await flushPromises()
    const keys = sent.filter((request) => request.route === reply).map((request) => request.key)
    expect(keys).toHaveLength(2)
    expect(keys[1]).toBe(keys[0])
    expect(Object.keys(localStorage).filter((key) => key.includes(`aanvraag:${id}`))).toEqual([])
  })

  it('opens another aanvraag from a notification with its own content', async () => {
    stub({ [open]: [200, detail], [`GET /api/inquiries/${other}`]: [200, { ...detail, inquiry: { ...inquiry, id: other, number: 'AS-1002', note: '' } }] })
    const { wrapper } = await show(PwaInquiryView, `/aanvragen/${id}`, { id })
    await wrapper.setProps({ id: other })
    await flushPromises()
    expect(wrapper.text()).toContain('AS-1002')
    expect(wrapper.text()).not.toContain('Bel na 17 uur')
  })

  it('saves a status at once and only shows it to somebody who may not handle it', async () => {
    const routes: Routes = { [open]: [200, detail], [`PUT /api/inquiries/${id}`]: [200, { inquiry: { ...inquiry, status: 'afgehandeld', status_label: 'Afgehandeld' } }], 'GET /api/me': [200, owner] }
    const calls = stub(routes)
    const { wrapper } = await show(PwaInquiryView, `/aanvragen/${id}`, { id })
    await wrapper.findAll('select')[0]?.setValue('afgehandeld')
    await flushPromises()
    expect(sent).toMatchObject([{ body: { status: 'afgehandeld' } }])
    expect(calls).toContain('GET /api/me')

    await signIn(['mobiel.app', 'mobiel.klanten', 'klanten.inzien'])
    stub({ [open]: [200, detail] })
    const reader = await show(PwaInquiryView, `/aanvragen/${id}`, { id })
    expect(reader.wrapper.find('textarea').exists()).toBe(false)
    expect(pwaActions.value.map((action) => action.label)).not.toContain('Antwoorden')
  })

  it('says so when it is gone, and asks nothing without the right', async () => {
    stub({})
    expect((await show(PwaInquiryView, `/aanvragen/${id}`, { id })).wrapper.text()).toBe('Deze aanvraag bestaat niet (meer).')
    await signIn(['mobiel.app', 'klanten.inzien', 'rapportages.inzien'])
    const calls = stub({})
    expect((await show(PwaInquiryView, `/aanvragen/${id}`, { id })).wrapper.text()).toContain('geen toegang tot aanvragen')
    expect((await show(PwaInquiriesView, '/aanvragen')).wrapper.text()).toContain('geen toegang tot aanvragen')
    expect((await show(PwaSiteFiguresView, '/websitecijfers')).wrapper.text()).toContain('geen toegang tot de websitecijfers')
    expect(calls).toEqual([])
  })

  it('shows on Start how many wait for an answer', async () => {
    vi.stubGlobal('fetch', routeFetcher({ 'GET /api/me': [200, { ...owner, rights: [...ALL_RIGHTS], inquiries_shop: 2, inquiries_service: 1 }] }))
    const { refreshSession } = await import('@/session')
    await refreshSession()
    const { wrapper } = await show(PwaStartView, '/')
    expect(wrapper.findAll('a').find((link) => link.attributes('href') === '/aanvragen')?.text()).toContain('3 te beantwoorden')
  })

  it('shows that number in the bottom bar when Aanvragen is there, and no tile', async () => {
    vi.stubGlobal('fetch', routeFetcher({ 'GET /api/me': [200, { ...owner, rights: ['mobiel.app', 'mobiel.klanten'], inquiries_shop: 2, inquiries_service: 1 }] }))
    const { refreshSession } = await import('@/session')
    await refreshSession()
    const bar = (await show(PwaTabBar, '/')).wrapper
    expect(bar.findAll('a').map((link) => link.text())).toEqual(['Start', 'Klanten', 'Aanvragen3 te beantwoorden', 'Notities'])
    expect((await show(PwaStartView, '/')).wrapper.find('.pwa-tile').exists()).toBe(false)
  })

  it.each([
    ['the session has ended', [401, { message: 'Unauthenticated.' }], '/app/inloggen?terug=%2Fpwa%2F'],
    ['2FA has to be set up first', [200, { ...owner, two_factor_missing: true }], '/app/beveiliging'],
  ] as const)('leaves Start when the app comes back and %s', async (_, answer, address) => {
    await show(PwaStartView, '/')
    const replace = vi.fn()
    vi.stubGlobal('location', { pathname: '/pwa/', search: '', replace })
    vi.stubGlobal('fetch', routeFetcher({ 'GET /api/me': [...answer] }))
    document.dispatchEvent(new Event('visibilitychange'))
    await vi.waitFor(() => { expect(replace).toHaveBeenCalledWith(address) })
  })

  it('shows the figures without links to screens the app does not have', async () => {
    const google = { clicks: 5, impressions: 100, position: 4 }
    stub({
      'GET /api/site-figures': [200, { here: true, visits: null, search: null }],
      'GET /api/website/figures/google': [200, { site: '', checked: null, error: null, pages: [], searches: [], now: google, before: google }],
    })
    const { wrapper } = await show(PwaSiteFiguresView, '/websitecijfers?deel=google')
    expect(wrapper.text()).toContain('Websitecijfers')
    expect(wrapper.html()).not.toContain('href="/website')
  })
})
