import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { owner, signIn, stubFetch } from '@/__tests__/fake-api'
import { customer } from '@/__tests__/klanten-fixtures'

import AanvraagRouteView from '../AanvraagRouteView.vue'
import AanvragenServiceView from '../AanvragenServiceView.vue'
import AanvragenShopView from '../AanvragenShopView.vue'
import GeleerdView from '../GeleerdView.vue'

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
const inquiry = { ...summary, email: 'petra@example.com', phone: '06 1234 5678', address: '', reference: '', origin: '', photo: null, message: 'Past deze sproeier\nop mijn leiding?', note: 'Bel na 17 uur', closed_at: null, lesson: null as object | null, messages: [] as object[] }
const statuses = { nieuw: 'Nieuw', in_behandeling: 'In behandeling', wacht_op_klant: 'Wacht op klant', afgehandeld: 'Afgehandeld' }
const kinds = { bestelling: 'Vraag over een bestelling', product: 'Vraag over een product' }
const detail = { inquiry, people: [{ id: colleague, name: 'Daan' }], statuses, reply_blocked: 'Antwoorden kan zodra de postvakken zijn gekoppeld.' as string | null }
const mail = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000f0010', direction: 'in', name: 'Petra Visser', email: 'petra@example.com', subject: 'Re: aanvraag', body: '<b>Dank</b>', status: 'ontvangen',
  error: null as string | null, automatic: false, can_retry: false, sent_at: '2026-12-31T09:00:00Z', files: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000f0011', name: 'tuin.pdf', size_bytes: 120_000 }],
}
const own = { ...mail, id: '0193a1c2-7d4e-7f00-8a00-0000000f0012', direction: 'uit', name: 'Daan', status: 'wacht', body: 'Ja, die past.', files: [] }
const list = (site: string, rest = 'status=open&page=1&per_page=25') => `GET /api/inquiries?site=${site}&${rest}`

const lesson = { id: '0193a1c2-7d4e-7f00-8a00-0000000f0020', site: 'aquatechshop', question: 'Te weinig druk', lesson: 'Maak meer groepen.', uses: 12 }
const earlierUrl = `GET /api/inquiries/${id}/earlier`
const nothing = { lessons: [] as object[], inquiries: [] as object[] }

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
  const wrapper = mount(AanvraagRouteView, { attachTo: document.body, global: { plugins: [await makeRouter(`/aanvragen/aquatechshop/${id}`)] } })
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

  it('shows the mails of the customer as text, with their files as a download', async () => {
    stubFetch({ [`GET /api/inquiries/${id}`]: [200, { ...detail, inquiry: { ...inquiry, messages: [mail] } }] })
    const wrapper = await open()
    expect(wrapper.findAll('.message')).toHaveLength(2)
    expect(wrapper.text()).toContain('<b>Dank</b>')
    expect(wrapper.get('.files a[download]').attributes('href')).toBe(`/api/inquiries/${id}/files/${mail.files[0]?.id ?? ''}`)
    expect(wrapper.text()).toContain('Antwoorden kan zodra de postvakken zijn gekoppeld.')

    // What came in by mail is not shown twice.
    stubFetch({ [`GET /api/inquiries/${id}`]: [200, { ...detail, inquiry: { ...inquiry, kind: 'mail', messages: [mail] } }] })
    expect((await open()).findAll('.message')).toHaveLength(1)
  })

  it('sends a reply and follows it until it went out', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const waiting = { ...inquiry, status: 'wacht_op_klant', status_label: 'Wacht op klant', messages: [own] }
    const calls = stubFetch({
      [`GET /api/inquiries/${id}`]: [200, { ...detail, reply_blocked: null }],
      [`POST /api/inquiries/${id}/replies`]: [201, { inquiry: waiting }],
      'GET /api/me': [200, owner],
    })
    const wrapper = await open()
    const box = field(wrapper, 'Antwoord aan de klant')
    expect((box.element as HTMLTextAreaElement).value).toContain('Beste Petra Visser,')
    const send = wrapper.findAll('button').find((button) => button.text() === 'Versturen')
    // Only the greeting is no answer.
    expect(send?.attributes('disabled')).toBeDefined()
    await box.setValue('Ja, die past.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent(`POST /api/inquiries/${id}/replies`)).toEqual({ message: 'Ja, die past.', status: 'wacht_op_klant' })
    expect(wrapper.text()).toContain('Wordt verstuurd')
    expect((field(wrapper, 'Status').element as HTMLSelectElement).value).toBe('wacht_op_klant')

    stubFetch({ [`GET /api/inquiries/${id}`]: [200, { ...detail, reply_blocked: null, inquiry: { ...waiting, messages: [{ ...own, status: 'verzonden' }] } }] })
    vi.advanceTimersByTime(3000)
    vi.useRealTimers()
    await flushPromises()
    expect(wrapper.text()).not.toContain('Wordt verstuurd')
  })

  it('says why a reply did not go out and tries again', async () => {
    const failed = { ...own, status: 'mislukt', error: 'Microsoft was niet bereikbaar.', can_retry: true }
    const calls = stubFetch({
      [`GET /api/inquiries/${id}`]: [200, { ...detail, inquiry: { ...inquiry, messages: [failed] } }],
      [`POST /api/inquiries/${id}/replies/${own.id}/retry`]: [200, { inquiry: { ...inquiry, messages: [{ ...own, status: 'verzonden' }] } }],
    })
    const wrapper = await open()
    expect(wrapper.text()).toContain('Microsoft was niet bereikbaar.')
    await wrapper.findAll('button').find((button) => button.text() === 'Opnieuw proberen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/inquiries/${id}/replies/${own.id}/retry`)
    expect(wrapper.text()).not.toContain('Niet verstuurd')
  })

  it('shows what came up before and puts its lesson in the reply', async () => {
    const before = { id: colleague, number: 'AS-1007', site: 'aquatechservice', reason: 'Lijkt erop', status_label: 'Afgehandeld', excerpt: 'De druk valt weg', created_at: '2026-09-01T10:00:00Z', lesson: 'Maak meer groepen.' }
    const calls = stubFetch({
      [`GET /api/inquiries/${id}`]: [200, { ...detail, reply_blocked: null }],
      [earlierUrl]: [200, { lessons: [lesson], inquiries: [before] }],
      [`PUT /api/inquiries/${id}/lesson/${lesson.id}`]: [200, { inquiry: { ...inquiry, lesson: { ...lesson, uses: 13 } } }],
    })
    const wrapper = await open()
    expect(wrapper.text()).toContain('12 keer')
    expect(wrapper.get('a[href="/aanvragen/aquatechservice/' + colleague + '"]').text()).toBe('AS-1007')
    await wrapper.findAll('button').find((button) => button.text() === 'Gebruik in antwoord')?.trigger('click')
    await flushPromises()
    expect((field(wrapper, 'Antwoord aan de klant').element as HTMLTextAreaElement).value).toMatch(/^Beste Petra Visser,\n\nMaak meer groepen\.\n\nMet vriendelijke groet,/)
    expect(calls).toContain(`PUT /api/inquiries/${id}/lesson/${lesson.id}`)
    expect(wrapper.text()).toContain('13 keer')
    wrapper.unmount()
  })

  it('opens another aanvraag from the list with its own content', async () => {
    const before = { id: colleague, number: 'AS-1007', site: 'aquatechservice', reason: 'Zelfde klant', status_label: 'Afgehandeld', excerpt: 'Eerder', created_at: '2026-12-01T10:00:00Z', lesson: null }
    const calls = stubFetch({
      [`GET /api/inquiries/${id}`]: [200, detail],
      [earlierUrl]: [200, { lessons: [], inquiries: [before] }],
      [`GET /api/inquiries/${colleague}`]: [200, { ...detail, inquiry: { ...inquiry, id: colleague, number: 'AS-1007', message: 'De eerdere vraag' } }],
      [`GET /api/inquiries/${colleague}/earlier`]: [200, nothing],
      [`PUT /api/inquiries/${colleague}`]: [200, { inquiry: { ...inquiry, id: colleague, number: 'AS-1007', status: 'afgehandeld' } }],
      'GET /api/me': [200, owner],
    })
    const wrapper = await open()
    await wrapper.get(`a[href="/aanvragen/aquatechservice/${colleague}"]`).trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De eerdere vraag')
    await field(wrapper, 'Status').setValue('afgehandeld')
    await flushPromises()
    expect(calls).toContain(`PUT /api/inquiries/${colleague}`)
    wrapper.unmount()
  })

  it('asks for a lesson once the aanvraag is closed, and it can be skipped', async () => {
    const closed = { ...inquiry, status: 'afgehandeld' }
    stubFetch({
      [`GET /api/inquiries/${id}`]: [200, { ...detail, inquiry: closed }],
      [earlierUrl]: [200, nothing],
      [`PUT /api/inquiries/${id}/lesson`]: [422, { message: 'Ongeldig', errors: { lesson: ['Zet er geen naam in (Petra): een les blijft bewaard.'] } }],
    })
    const wrapper = await open()
    expect(wrapper.text()).toContain('Wat leren we hiervan?')
    await field(wrapper, 'Waar ging het over?').setValue('Te weinig druk')
    await field(wrapper, 'Wat leerden we?').setValue('Petra wil meer druk')
    await wrapper.findAll('form').find((form) => form.text().includes('Bewaren'))?.trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Zet er geen naam in (Petra)')
    await wrapper.findAll('button').find((button) => button.text() === 'Overslaan')?.trigger('click')
    expect(wrapper.text()).not.toContain('Wat leren we hiervan?')
    wrapper.unmount()
  })

  it('lists, finds, changes and deletes the lessons', async () => {
    // jsdom has no modal dialogs.
    HTMLDialogElement.prototype.showModal = function showModal(this: HTMLDialogElement) { this.setAttribute('open', '') }
    HTMLDialogElement.prototype.close = function close(this: HTMLDialogElement) { this.removeAttribute('open') }
    const other = { ...lesson, id: colleague, question: 'Retour van een pomp', lesson: 'Vraag eerst een foto.', uses: 1 }
    stubFetch({
      'GET /api/inquiry-lessons': [200, { items: [lesson, other] }],
      [`PUT /api/inquiry-lessons/${lesson.id}`]: [200, { lesson: { ...lesson, lesson: 'Maak vier groepen.' } }],
      [`DELETE /api/inquiry-lessons/${lesson.id}`]: [200, { ok: true }],
    })
    const wrapper = mount(GeleerdView, { attachTo: document.body })
    await flushPromises()
    const action = (text: string) => wrapper.findAll('tbody button').find((button) => button.text() === text)?.trigger('click')
    await wrapper.get('#geleerd-zoek').setValue('druk')
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
    await action('Wijzigen')
    await wrapper.get('#les-wijzigen').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Maak vier groepen.')
    await action('Verwijderen')
    document.querySelector('dialog[open]')?.querySelector<HTMLButtonElement>('button:last-of-type')?.click()
    await flushPromises()
    await wrapper.get('#geleerd-zoek').setValue('')
    expect(wrapper.text()).not.toContain('Te weinig druk')
    expect(wrapper.text()).toContain('Retour van een pomp')
    wrapper.unmount()
  })

  it('says so when the aanvraag is gone', async () => {
    stubFetch({ [`GET /api/inquiries/${id}`]: [404, { message: 'Niet gevonden.' }] })
    expect((await open()).text()).toContain('bestaat niet (meer)')
  })
})
