import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { owner, signIn, stubFetch } from '@/__tests__/fake-api'
import { customer } from '@/__tests__/klanten-fixtures'

import AanvraagView from '../AanvraagView.vue'
import AanvragenServiceView from '../AanvragenServiceView.vue'
import AanvragenShopView from '../AanvragenShopView.vue'

const id = '0193a1c2-7d4e-7f00-8a00-0000000f0001'
const colleague = '0193a1c2-7d4e-7f00-8a00-0000000f0002'
const summary = {
  id,
  number: 'SH-1001',
  site: 'aquatechshop',
  site_label: 'Aquatechshop',
  kind: 'product',
  kind_label: 'Vraag over een product',
  name: 'Petra Visser',
  excerpt: 'Past deze sproeier op mijn leiding?',
  status: 'nieuw',
  status_label: 'Nieuw',
  assigned_to: null as string | null,
  assignee_name: null as string | null,
  customer_id: null as string | null,
  customer_name: null as string | null,
  created_at: '2026-12-30T10:12:00Z',
}
const inquiry = { ...summary, email: 'petra@example.com', phone: '06 1234 5678', address: '', reference: '', photo: null, message: 'Past deze sproeier\nop mijn leiding?', note: 'Bel na 17 uur', closed_at: null }
const statuses = { nieuw: 'Nieuw', in_behandeling: 'In behandeling', wacht_op_klant: 'Wacht op klant', afgehandeld: 'Afgehandeld' }
const kinds = { bestelling: 'Vraag over een bestelling', product: 'Vraag over een product' }
const detail = { inquiry, people: [{ id: colleague, name: 'Daan' }], statuses }
const list = (site: string, rest = 'status=open&page=1&per_page=25') => `GET /api/inquiries?site=${site}&${rest}`

async function makeRouter(path: string): Promise<Router> {
  const empty = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/aanvragen/aquatechshop', name: 'inquiries-shop', component: empty },
      { path: '/aanvragen/aquatechservice', name: 'inquiries-service', component: empty },
      { path: '/aanvragen/:site/:id', name: 'inquiry', component: empty },
      { path: '/klanten/:id', name: 'customer', component: empty },
    ],
  })
  await router.push(path)
  return router
}

async function open(): Promise<VueWrapper> {
  const wrapper = mount(AanvraagView, { attachTo: document.body, global: { plugins: [await makeRouter(`/aanvragen/aquatechshop/${id}`)] } })
  await flushPromises()
  return wrapper
}

function field(wrapper: VueWrapper, label: string) {
  const found = wrapper.findAll('label').find((item) => item.text().startsWith(label))
  return wrapper.get(`#${found?.attributes('for') ?? 'missing'}`)
}

describe('aanvragen', () => {
  beforeEach(() => signIn())

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists what is open for one site and opens an aanvraag from the row', async () => {
    stubFetch({ [list('aquatechshop')]: [200, { items: [summary], total: 1, kinds, statuses }] })
    const wrapper = mount(AanvragenShopView, { global: { plugins: [await makeRouter('/aanvragen/aquatechshop')] } })
    await flushPromises()
    expect(wrapper.get('h1').text()).toBe('Aanvragen Aquatechshop')
    expect(wrapper.text()).toContain('Petra Visser')
    expect(wrapper.text()).toContain('Vraag over een product')
    expect(wrapper.text()).toContain('Niemand')
    expect(wrapper.get('a.number').attributes('href')).toBe(`/aanvragen/aquatechshop/${id}`)
  })

  it('asks the server for another status', async () => {
    const closed = list('aquatechshop', 'status=afgehandeld&page=1&per_page=25')
    const calls = stubFetch({ [list('aquatechshop')]: [200, { items: [summary], total: 1, kinds, statuses }], [closed]: [200, { items: [], total: 0, kinds, statuses }] })
    const wrapper = mount(AanvragenShopView, { global: { plugins: [await makeRouter('/aanvragen/aquatechshop')] } })
    await flushPromises()
    await wrapper.get('#aanvragen-status').setValue('afgehandeld')
    await vi.waitFor(() => {
      expect(calls).toContain(closed)
    })
    await flushPromises()
    expect(wrapper.text()).toContain('Geen aanvragen gevonden.')
  })

  it('says that the website is not connected yet while its list is empty', async () => {
    stubFetch({ [list('aquatechservice')]: [200, { items: [], total: 0, kinds, statuses }] })
    const wrapper = mount(AanvragenServiceView, { global: { plugins: [await makeRouter('/aanvragen/aquatechservice')] } })
    await flushPromises()
    expect(wrapper.text()).toContain('nog niet gekoppeld')
  })

  it('shows the message with ways to answer and saves a status at once', async () => {
    const calls = stubFetch({
      [`GET /api/inquiries/${id}`]: [200, detail],
      [`PUT /api/inquiries/${id}`]: [200, { inquiry: { ...inquiry, status: 'in_behandeling', status_label: 'In behandeling', assigned_to: colleague, assignee_name: 'Daan' } }],
      'GET /api/me': [200, owner],
    })
    const wrapper = await open()
    expect(wrapper.get('.message-text').text()).toContain('Past deze sproeier')
    expect(wrapper.get('a[href^="mailto:"]').attributes('href')).toBe('mailto:petra@example.com?subject=Je%20aanvraag%20SH-1001')
    expect(wrapper.get('a[href^="tel:"]').attributes('href')).toBe('tel:0612345678')

    await field(wrapper, 'Status').setValue('in_behandeling')
    await flushPromises()
    expect(calls.sent(`PUT /api/inquiries/${id}`)).toEqual({ status: 'in_behandeling' })
    expect((field(wrapper, 'Behandelaar').element as HTMLSelectElement).value).toBe(colleague)
    // The numbers in the menu follow.
    expect(calls).toContain('GET /api/me')
  })

  it('puts the stored status back when saving fails', async () => {
    stubFetch({ [`GET /api/inquiries/${id}`]: [200, detail], [`PUT /api/inquiries/${id}`]: [500, { message: 'stuk' }] })
    const wrapper = await open()
    await field(wrapper, 'Status').setValue('afgehandeld')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
    expect((field(wrapper, 'Status').element as HTMLSelectElement).value).toBe('nieuw')
  })

  it('sends the note as it was loaded, also after another change brought the note of a colleague', async () => {
    const calls = stubFetch({
      [`GET /api/inquiries/${id}`]: [200, detail],
      [`PUT /api/inquiries/${id}`]: [200, { inquiry: { ...inquiry, note: 'Van een collega' } }],
    })
    const wrapper = await open()
    await field(wrapper, 'Notitie').setValue('Teruggebeld')
    await field(wrapper, 'Behandelaar').setValue(colleague)
    await flushPromises()
    expect(calls.sent(`PUT /api/inquiries/${id}`)).toEqual({ assigned_to: colleague })
    expect((field(wrapper, 'Notitie').element as HTMLTextAreaElement).value).toBe('Teruggebeld')

    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent(`PUT /api/inquiries/${id}`)).toEqual({ note: 'Teruggebeld', note_loaded: 'Bel na 17 uur' })
  })

  it('shows the address and the photo that came along, and only a link for a type a browser cannot show', async () => {
    const url = `/api/inquiries/${id}/photo`
    stubFetch({ [`GET /api/inquiries/${id}`]: [200, { ...detail, inquiry: { ...inquiry, address: 'Dorpsstraat 1', photo: 'image/jpeg' } }] })
    const wrapper = await open()
    expect(wrapper.text()).toContain('Dorpsstraat 1')
    expect(wrapper.get('.photo img').attributes('src')).toBe(url)

    stubFetch({ [`GET /api/inquiries/${id}`]: [200, { ...detail, inquiry: { ...inquiry, photo: 'image/heic' } }] })
    const heic = await open()
    expect(heic.find('img').exists()).toBe(false)
    expect(heic.get('a[download]').attributes('href')).toBe(url)
  })

  it('keeps what is typed while the note is being saved', async () => {
    stubFetch({ [`GET /api/inquiries/${id}`]: [200, detail], [`PUT /api/inquiries/${id}`]: [200, { inquiry: { ...inquiry, note: 'Teruggebeld' } }] })
    const wrapper = await open()
    await field(wrapper, 'Notitie').setValue('Teruggebeld')
    const saving = wrapper.get('form').trigger('submit')
    await field(wrapper, 'Notitie').setValue('Teruggebeld, belt morgen')
    await saving
    await flushPromises()
    expect((field(wrapper, 'Notitie').element as HTMLTextAreaElement).value).toBe('Teruggebeld, belt morgen')
  })

  it('links a customer that was searched', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const found = customer(3, 'Petra Visser')
    const fetcher = stubFetch({ [`GET /api/inquiries/${id}`]: [200, detail], [`PUT /api/inquiries/${id}`]: [200, { inquiry: { ...inquiry, customer_id: found.id, customer_name: found.name } }] })
    const wrapper = await open()
    const answers = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) =>
      String(input instanceof Request ? input.url : input).includes('/api/customers?')
        ? Promise.resolve(Response.json({ data: [found], total: 1, page: 1, per_page: 8 }))
        : answers(input, init),
    )
    await field(wrapper, 'Klant zoeken').setValue('petra')
    vi.advanceTimersByTime(300)
    vi.useRealTimers()
    await flushPromises()
    await wrapper.get('.results button').trigger('click')
    await flushPromises()
    expect(fetcher.sent(`PUT /api/inquiries/${id}`)).toEqual({ customer_id: found.id })
    expect(wrapper.get(`a[href="/klanten/${found.id}"]`).text()).toBe('Petra Visser')
    expect(wrapper.text()).toContain('Ontkoppelen')
  })

  it('lets somebody without the right to handle only read', async () => {
    await signIn(['klanten.inzien'])
    stubFetch({ [`GET /api/inquiries/${id}`]: [200, { ...detail, inquiry: { ...inquiry, email: undefined, phone: undefined } }] })
    const wrapper = await open()
    expect(wrapper.text()).toContain('Je rol mag geen contactgegevens zien.')
    expect(wrapper.find('a[href^="mailto:"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Klant zoeken')
  })

  it('says so when the aanvraag is gone', async () => {
    stubFetch({ [`GET /api/inquiries/${id}`]: [404, { message: 'Niet gevonden.' }] })
    expect((await open()).text()).toContain('bestaat niet (meer)')
  })
})
