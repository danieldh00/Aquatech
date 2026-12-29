import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { draftOf, publicQuoteSchema, quoteSchema, quotesPath, statusTone, tokenFromHash } from '@/api/quotes'
import { refreshSession, resetSessionForTests } from '@/session'

import OfferteInstellingenView from '../OfferteInstellingenView.vue'
import OfferteView from '../OfferteView.vue'
import OffertesView from '../OffertesView.vue'
import OpenbareOfferteView from '../OpenbareOfferteView.vue'

const ID = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const vat = [{ rate: 21, excl_cents: 10000, vat_cents: 2100 }]

const stats = { open_cents: 0, open_count: 0, won_cents: 0, won_count: 0 }
const summary = {
  id: ID, number: 'O2026-0001', kind: 'handel', kind_label: 'Handel', status: 'concept', status_label: 'Concept', title: 'Beregening', customer_id: null, customer_name: 'Jan Tuin',
  quote_date: '2026-12-01', valid_until: '2026-12-31', expired: false, excl_cents: 10000, total_cents: 12100, owner: null, sent_at: null,
  viewed_at: null, responded_at: null, archived_at: null, invoiced: false, created_at: null, updated_at: null,
}
const full = {
  ...summary,
  reference: null,
  customer: { name: 'Jan Tuin', contact: null, address: 'Dorpsstraat 1', email: 'jan@example.nl', phone: null, vat_number: null },
  delivery_same: true, delivery_address: null, intro: null, terms: null, internal_note: null,
  discount_type: 'pct', discount_bp: 0, discount_cents: 0, discount_note: null, payment_days: 14, language: 'nl', vat_reverse_charge: false,
  layout: 'specificatie', deposit: { on: false, type: 'pct', bp: 0, cents: 0 }, deposit_amount_cents: 0, plan_id: null, plan_title: null,
  subtotal_cents: 10000, discount_total_cents: 0, vat_cents: 2100, vat,
  sections: [{ section: 'materiaal', label: 'Materiaal', amount_cents: 10000 }],
  lines: [{
    id: 'l1', key: 'k1', section: 'materiaal', section_label: 'Materiaal', article_id: null, code: null, description: 'Sproeier', quantity: '1.5',
    unit: 'st', unit_price_cents: 6667, amount_cents: 10000, vat_rate: 21, optional: false, selected: true, note: null, note_checked: false,
  }],
  share: { active: false, url: null, shared_at: null, viewed_at: null, last_viewed_at: null, view_count: 0 },
  sent_to: null, send_error: null, acceptance: null, locked: false, invoices: [], can_invoice: false, can_deposit_invoice: false,
}
const preview = { subtotal_cents: 10000, discount_total_cents: 0, excl_cents: 10000, vat_cents: 2100, total_cents: 12100, vat, sections: full.sections, deposit_amount_cents: 0, lines: [{ amount_cents: 10000 }] }

async function router(path: string): Promise<Router> {
  const empty = { render: () => null }
  const instance = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: empty },
      { path: '/offertes', name: 'quotes', component: empty },
      { path: '/offertes/instellingen', name: 'quote-settings', component: empty },
      { path: '/facturen/instellingen', name: 'invoice-settings', component: empty },
      { path: '/offertes/:id', name: 'quote', component: empty },
      { path: '/facturen/:id', name: 'invoice', component: empty },
    ],
  })
  await instance.push(path)
  await instance.isReady()
  return instance
}

describe('Offertes', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    vi.useRealTimers()
    restoreDialog()
    document.body.innerHTML = ''
  })
  // Runs before the hook above: a screen that stays mounted saves later, in the middle of another test.
  enableAutoUnmount(afterEach)

  it('lists quotes with a link and the archive switch', async () => {
    const calls = stubFetch({
      [`GET ${quotesPath({ all: false })}`]: [200, { data: [summary], total: 1, page: 1, per_page: 50, stats }],
      [`GET ${quotesPath({ archive: 'alleen', all: false })}`]: [200, { data: [], total: 0, page: 1, per_page: 50, stats }],
    })
    const wrapper = mount(OffertesView, { attachTo: document.body, global: { plugins: [await router('/offertes')] } })
    await flushPromises()
    const row = wrapper.get('tbody tr')
    expect(row.get('a').attributes('href')).toBe(`/offertes/${ID}`)
    expect(row.text()).toContain('121,00')
    await wrapper.get('#q-archive').setValue('alleen')
    await flushPromises()
    expect(calls).toContain(`GET ${quotesPath({ archive: 'alleen', all: false })}`)
    expect(wrapper.text()).toContain('Nog geen offertes.')
  })

  it('sorts the list on the server when a column header is clicked', async () => {
    const calls = stubFetch({
      [`GET ${quotesPath({ all: false })}`]: [200, { data: [summary], total: 1, page: 1, per_page: 50, stats }],
      [`GET ${quotesPath({ archive: 'verberg', all: false, sort: { key: 'excl', direction: 'asc' } })}`]: [200, { data: [summary], total: 1, page: 1, per_page: 50, stats }],
      [`GET ${quotesPath({ archive: 'verberg', all: false, sort: { key: 'excl', direction: 'desc' } })}`]: [200, { data: [summary], total: 1, page: 1, per_page: 50, stats }],
    })
    const wrapper = mount(OffertesView, { attachTo: document.body, global: { plugins: [await router('/offertes')] } })
    await flushPromises()
    const header = wrapper.findAll('thead button').find((button) => button.text().startsWith('Excl. btw'))
    await header?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`GET ${quotesPath({ archive: 'verberg', all: false, sort: { key: 'excl', direction: 'asc' } })}`)
    await header?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`GET ${quotesPath({ archive: 'verberg', all: false, sort: { key: 'excl', direction: 'desc' } })}`)
  })

  it('edits a quote with totals from the server', async () => {
    vi.useFakeTimers()
    const calls = stubFetch({
      [`GET /api/quotes/${ID}`]: [200, full],
      'POST /api/quotes/preview': [200, preview],
      [`PUT /api/quotes/${ID}`]: [200, full],
    })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Offerte O2026-0001')
    const description = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'Sproeier')
    await description?.setValue('Sproeier groot')
    await vi.advanceTimersByTimeAsync(500)
    await flushPromises()
    expect(calls).toContain('POST /api/quotes/preview')
    expect(wrapper.text()).toContain('121,00')
    // No Opslaan button for an existing quote: it saves itself a moment after the last change.
    expect(wrapper.findAll('button').some((button) => button.text() === 'Opslaan')).toBe(false)
    await vi.advanceTimersByTimeAsync(2000)
    await flushPromises()
    expect(calls).toContain(`PUT /api/quotes/${ID}`)
    expect(wrapper.find('.qt-saved').text()).toBe('Opgeslagen')
  })

  it.each([false, true])('shows "Btw verlegd" after reopening a draft while it is %s, and saves the choice (TAK-0434)', async (on) => {
    vi.useFakeTimers()
    const bodies: Record<string, unknown>[] = []
    const reopened = { ...full, customer_id: '0193a1c2-7d4e-7f00-8a00-0000000c0001', vat_reverse_charge: on, reverse_charge_allowed: true }
    stubFetch({
      [`GET /api/quotes/${ID}`]: [200, reopened],
      'POST /api/quotes/preview': [200, preview],
      [`PUT /api/quotes/${ID}`]: [200, reopened],
    })
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body) as Record<string, unknown>)
      return realFetch(input, init)
    })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    const choice = wrapper.findAll('label').find((label) => label.text().startsWith('Btw verlegd'))
    expect((choice?.get('input').element)?.checked).toBe(on)

    await choice?.get('input').setValue(!on)
    await vi.advanceTimersByTimeAsync(2500)
    await flushPromises()
    expect(bodies[bodies.length - 1]?.vat_reverse_charge).toBe(!on)
  })

  it('sends a discount per line as a percentage or an amount and shows it as typed (TAK-0079)', async () => {
    vi.useFakeTimers()
    const discounted = {
      ...full,
      lines: [{ ...full.lines[0], discount_type: 'pct', discount_bp: 1250, discount_cents: 0, net_unit_price_cents: 5834 }],
    }
    const bodies: { lines: { discount_type: string; discount_bp: number; discount_cents: number }[] }[] = []
    const calls = stubFetch({
      [`GET /api/quotes/${ID}`]: [200, discounted],
      'POST /api/quotes/preview': [200, preview],
      [`PUT /api/quotes/${ID}`]: [200, discounted],
    })
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body) as (typeof bodies)[number])
      return realFetch(input, init)
    })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    const field = wrapper.get('input[placeholder="10% of 2,50"]')
    expect((field.element as HTMLInputElement).value).toBe('12,5%')
    await field.setValue('2,50')
    await vi.advanceTimersByTimeAsync(2500)
    await flushPromises()
    expect(calls).toContain(`PUT /api/quotes/${ID}`)
    expect(bodies[0]?.lines[0]).toMatchObject({ discount_type: 'amount', discount_bp: 0, discount_cents: 250 })
    await field.setValue('abc')
    expect(wrapper.text()).toContain('Typ een percentage (10%) of een bedrag per stuk (2,50).')
    const sent = bodies.length
    await vi.advanceTimersByTimeAsync(2500)
    await flushPromises()
    expect(bodies).toHaveLength(sent)
  })

  it('saves again once the deposit with an unreadable number is switched off', async () => {
    // The payment card is a chunk of its own: loaded first, as on a busy machine it comes later than the rest.
    await import('../QuotePaymentCard.vue')
    vi.useFakeTimers()
    const calls = stubFetch({
      [`GET /api/quotes/${ID}`]: [200, { ...full, deposit: { on: true, type: 'pct', bp: 3000, cents: 0 } }],
      'POST /api/quotes/preview': [200, preview],
      [`PUT /api/quotes/${ID}`]: [200, full],
    })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    const deposit = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '30,00')
    expect(deposit).toBeDefined()
    await deposit?.setValue('abc')
    await vi.advanceTimersByTimeAsync(3000)
    expect(calls).not.toContain(`PUT /api/quotes/${ID}`)

    await wrapper.findAll('select').find((select) => select.text().includes('Geen betaalmomenten'))?.setValue('')
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(calls).toContain(`PUT /api/quotes/${ID}`)
  })

  it('does not save the quote it leaves while a discount text is unreadable', async () => {
    vi.useFakeTimers()
    const other = '0193a1c2-7d4e-7f00-8a00-0000000b0002'
    const calls = stubFetch({
      [`GET /api/quotes/${ID}`]: [200, full],
      [`GET /api/quotes/${other}`]: [200, { ...full, id: other, number: 'O2026-0002', title: 'Andere' }],
      'POST /api/quotes/preview': [200, preview],
      [`PUT /api/quotes/${ID}`]: [200, full],
    })
    const instance = await router(`/offertes/${ID}`)
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    await wrapper.get('input[placeholder="10% of 2,50"]').setValue('abc')
    await instance.push(`/offertes/${other}`)
    await flushPromises()
    await vi.advanceTimersByTimeAsync(3000)
    expect(calls).not.toContain(`PUT /api/quotes/${ID}`)
  })

  it('chooses the kind of a line like the old app: fixed, option or option ticked', async () => {
    stubFetch({ [`GET /api/quotes/${ID}`]: [200, full], 'POST /api/quotes/preview': [200, preview] })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    const kind = wrapper.findAll('select').find((select) => select.findAll('option').map((option) => option.text()).join() === 'Vast,Optie,Optie (aan)')
    expect(kind).toBeDefined()
    expect((kind?.element as HTMLSelectElement).value).toBe('vast')
    await kind?.setValue('optie')
    expect((kind?.element as HTMLSelectElement).value).toBe('optie')
    await kind?.setValue('aan')
    expect((kind?.element as HTMLSelectElement).value).toBe('aan')
    await kind?.setValue('vast')
    expect((kind?.element as HTMLSelectElement).value).toBe('vast')
  })

  it('lists the header actions of the old app: status select, PDF / afdrukken, Excel and the menu', async () => {
    stubFetch({ [`GET /api/quotes/${ID}`]: [200, full], 'POST /api/quotes/preview': [200, preview] })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    const labels = wrapper.findAll('button').map((button) => button.text())
    expect(labels).toEqual(expect.arrayContaining(['PDF / afdrukken', 'Exporteer naar Excel', 'Kopie maken', 'Archiveren', 'Verwijderen']))
    const select = wrapper.find('.qt-status-select select')
    expect(select.findAll('option').map((option) => option.text())).toEqual(['Concept', 'Akkoord', 'Afgewezen', 'Verzonden'])
    await select.setValue('akkoord')
    await flushPromises()
    expect((select.element as HTMLSelectElement).value).toBe('concept')
    expect(document.body.textContent).toContain('Akkoord')
  })

  it('creates the quote at once for "Nieuwe offerte" and opens it', async () => {
    const calls = stubFetch({ 'POST /api/quotes': [201, full], [`GET /api/quotes/${ID}`]: [200, full], 'POST /api/quotes/preview': [200, preview] })
    const instance = await router('/offertes/nieuw')
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    expect(calls).toContain('POST /api/quotes')
    expect(instance.currentRoute.value.params.id).toBe(ID)
    expect(wrapper.findAll('button').some((button) => button.text() === 'Opslaan')).toBe(false)
  })

  it('creates a new customer from the quote and picks it at once', async () => {
    const customer = {
      id: '0193a1c2-7d4e-7f00-8a00-0000000c0001', name: 'Piet Nieuw', company_name: null, email: 'piet@example.nl', phone: null, address: null,
      customer_group: 'particulier', kvk_number: null, vat_number: null, vat_check: null, business_requested: false, wholesale: false,
      wholesale_discount_bp: 0, payment_days: null, document_language: 'nl', reminders_off: false, auto_invoice: true, login: 'geen', archived: false,
      anonymized: false, archived_at: null, created_at: null,
    }
    const calls = stubFetch({
      [`GET /api/quotes/${ID}`]: [200, { ...full, customer: { name: '', contact: null, address: null, email: null, phone: null, vat_number: null } }],
      'POST /api/quotes/preview': [200, preview],
      'POST /api/customers': [201, { customer }],
    })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === '+ Nieuwe klant')?.trigger('click')
    await flushPromises()
    const name = Array.from(document.body.querySelectorAll('dialog input')).find((input) => (input as HTMLInputElement).type === 'text')
    expect(name).toBeDefined()
    ;(name as HTMLInputElement).value = 'Piet Nieuw'
    name?.dispatchEvent(new Event('input'))
    await flushPromises()
    const make = Array.from(document.body.querySelectorAll('dialog button')).find((button) => button.textContent.trim() === 'Klant maken')
    make?.dispatchEvent(new Event('click'))
    await flushPromises()
    expect(calls).toContain('POST /api/customers')
    expect(wrapper.text()).toContain('Gekoppeld aan een klant.')
  })

  /** Opens the quote with these answers next to the usual ones and keeps what every PUT sent. */
  async function openQuote(source: object, routes: Parameters<typeof stubFetch>[0] = {}) {
    vi.useFakeTimers()
    const calls = stubFetch({
      [`GET /api/quotes/${ID}`]: [200, source], 'POST /api/quotes/preview': [200, preview], [`PUT /api/quotes/${ID}`]: [200, source], ...routes,
    })
    const saved: { title: string | null; customer: Record<string, string | null>; payment_days: number | null; language: string; vat_reverse_charge: boolean; lines: { code: string | null }[] }[] = []
    const inner = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') saved.push(JSON.parse(init.body) as (typeof saved)[number])
      return inner(input, init)
    })
    const instance = await router(`/offertes/${ID}`)
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    const press = async (text: string) => {
      await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
      await flushPromises()
    }
    const input = (value: string) => wrapper.findAll('input').find((candidate) => (candidate.element as HTMLInputElement).value === value)
    return { wrapper, calls, saved, press, input, instance }
  }

  it('saves first what was just typed, and only then runs an action on the quote', async () => {
    const { calls, saved, press, input } = await openQuote(full, { [`GET /api/quotes/${ID}/mail`]: [200, { to: 'jan@example.nl', subject: 'Offerte', text: 'Tekst' }] })
    await input('Beregening')?.setValue('Beregening achtertuin')
    await press('Versturen per e-mail')
    expect(saved[0]?.title).toBe('Beregening achtertuin')
    expect(calls.filter((call) => call.startsWith('PUT') || call.endsWith('/mail'))).toEqual([`PUT /api/quotes/${ID}`, `GET /api/quotes/${ID}/mail`])
  })

  it('waits for a slow save that is on its way, also when the user kept typing', async () => {
    const { wrapper, calls, saved, press, input } = await openQuote(full, { [`GET /api/quotes/${ID}/mail`]: [200, { to: 'jan@example.nl', subject: 'Offerte', text: 'Tekst' }] })
    const quick = globalThis.fetch
    vi.stubGlobal('fetch', async (target: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT') await new Promise((resolve) => { setTimeout(resolve, 4000) })
      return quick(target, init)
    })
    await input('Beregening')?.setValue('Eerst')
    await vi.advanceTimersByTimeAsync(1600)
    await input('Eerst')?.setValue('Daarna')
    await vi.advanceTimersByTimeAsync(1600)
    await press('Versturen per e-mail')
    await vi.advanceTimersByTimeAsync(9000)
    expect(wrapper.text()).not.toContain('Niet uitgevoerd')
    expect(saved.map((sent) => sent.title)).toEqual(['Eerst', 'Daarna'])
    expect(calls[calls.length - 1]).toBe(`GET /api/quotes/${ID}/mail`)
  })

  it('stops an action with a message while the quote cannot be saved, and keeps what was typed', async () => {
    const { wrapper, calls, press, input } = await openQuote(full, {
      [`PUT /api/quotes/${ID}`]: [422, { message: 'x', errors: { title: ['Te lang.'] } }], [`POST /api/quotes/${ID}/archive`]: [200, full],
    })
    await input('Beregening')?.setValue('Beregening achtertuin')
    await press('Archiveren')
    expect(calls).not.toContain(`POST /api/quotes/${ID}/archive`)
    expect(wrapper.text()).toContain('Niet uitgevoerd: de laatste wijzigingen zijn nog niet opgeslagen.')
    expect(input('Beregening achtertuin')).toBeDefined()

    await wrapper.get('input[placeholder="10% of 2,50"]').setValue('abc')
    await press('Kopie maken')
    expect(calls.some((call) => call.endsWith('/copy'))).toBe(false)
    expect(wrapper.text()).toContain('Niet uitgevoerd: een getal op de offerte is niet te lezen.')
  })

  it('leaves the shipping costs off after the user removed them, until they are asked for again', async () => {
    const goods = { ...full.lines[0], code: 'RB1804', quantity: '1' }
    const shipping = { ...full.lines[0], id: 'l2', key: 'k2', section: 'overig', code: 'VERZENDKOSTEN', description: 'Verzendkosten', quantity: '1', unit_price_cents: 995 }
    const { wrapper, saved, press, input } = await openQuote({ ...full, lines: [goods, shipping] }, {
      'POST /api/quotes/shipping-class': [200, { shipping_class: {
        active: true, class: { id: ID, name: 'Pakket' }, rate_cents: 995, free_from_cents: null, free: false, remaining_cents: null, shipping_excl_cents: 995, island: null,
        island_surcharge_cents: 0, total_excl_cents: 995, delivery_possible: true, blocked_reason: null, blocked_articles: [],
      } }],
    })
    await vi.advanceTimersByTimeAsync(2500)
    const remove = wrapper.findAll('button[aria-label="Regel verwijderen"]')
    await remove[remove.length - 1]?.trigger('click')
    await vi.advanceTimersByTimeAsync(2500)
    await input('Sproeier')?.setValue('Sproeier groot')
    await wrapper.findAll('input').find((candidate) => (candidate.element as HTMLInputElement).value === '1')?.setValue('3')
    await vi.advanceTimersByTimeAsync(2500)
    expect(saved[saved.length - 1]?.lines.map((line) => line.code)).toEqual(['RB1804'])
    await press('Opnieuw berekenen')
    await vi.advanceTimersByTimeAsync(2500)
    expect(saved[saved.length - 1]?.lines.map((line) => line.code)).toEqual(['RB1804', 'VERZENDKOSTEN'])
  })

  it('takes every field over from a new customer, nothing stays of the one before', async () => {
    const customer = {
      id: '0193a1c2-7d4e-7f00-8a00-0000000c0001', name: 'Piet Nieuw', company_name: null, email: null, phone: null, address: null,
      customer_group: 'particulier', kvk_number: null, vat_number: null, vat_check: null, business_requested: false, wholesale: false,
      wholesale_discount_bp: 0, payment_days: null, document_language: 'nl', reminders_off: false, auto_invoice: true, login: 'geen', archived: false,
      anonymized: false, archived_at: null, created_at: null,
    }
    const { saved, press } = await openQuote({
      ...full, payment_days: 60, language: 'en', vat_reverse_charge: true, customer: { ...full.customer, contact: 'Inkoop', vat_number: 'BE0123456749' },
    }, { 'POST /api/customers': [201, { customer }] })
    await press('+ Nieuwe klant')
    await press('Klant maken')
    await vi.advanceTimersByTimeAsync(2500)
    expect(saved[saved.length - 1]).toMatchObject({
      customer: { name: 'Piet Nieuw', contact: null, vat_number: null }, payment_days: null, language: 'nl', vat_reverse_charge: false,
    })
  })

  const OTHER = '0193a1c2-7d4e-7f00-8a00-0000000b0002'
  const other = { ...full, id: OTHER, number: 'O2026-0002', title: 'Andere' }
  const put = `PUT /api/quotes/${ID}`
  const shippingClass = {
    active: true, class: { id: ID, name: 'Pakket' }, rate_cents: 995, free_from_cents: null, free: false, remaining_cents: null, shipping_excl_cents: 995, island: null,
    island_surcharge_cents: 0, total_excl_cents: 995, delivery_possible: true, blocked_reason: null, blocked_articles: [],
  }
  const plan = (percentage: number, moment = 'datum') => ({
    schedule: 'Eigen', method: 'overschrijving', can_change: true,
    rows: [{ id: ID, pct_bp: percentage, moment, moment_name: 'Op datum', due_on: null, description: null, events: [], amount_cents: 12100, status: 'wacht', status_label: 'Wacht', invoices: [], can_request: false }],
  })
  /** What the browser asks when the tab closes. */
  const closingAsks = () => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }))

  it('saves what was just typed before another screen opens, without a question', async () => {
    const { calls, saved, input, instance, wrapper } = await openQuote(full, { [`GET /api/quotes/${OTHER}`]: [200, other] })
    expect(closingAsks()).toBe(false)
    await input('Beregening')?.setValue('Achtertuin')
    expect(closingAsks()).toBe(true)
    await instance.push(`/offertes/${OTHER}`)
    await flushPromises()
    expect(saved.map((sent) => sent.title)).toEqual(['Achtertuin'])
    expect(calls.indexOf(put)).toBeLessThan(calls.indexOf(`GET /api/quotes/${OTHER}`))
    expect(wrapper.text()).toContain('Offerte O2026-0002')
    await vi.advanceTimersByTimeAsync(3000)
    expect(calls).not.toContain(`PUT /api/quotes/${OTHER}`)
  })

  it.each([
    ['the server refuses it', full, 422],
    ['the instalments are not 100% together', { ...full, payment_plan: plan(9000) }, 200],
  ])('asks before leaving a quote that cannot be saved because %s', async (_reason, source, status) => {
    const { wrapper, input, instance, press } = await openQuote(source, { [put]: status === 200 ? [200, source] : [status, { message: 'x', errors: { title: ['Te lang.'] } }] })
    await input('Beregening')?.setValue('Achtertuin')
    await vi.advanceTimersByTimeAsync(2000)
    expect(wrapper.find('.qt-saved').text()).toContain('Niet opgeslagen')
    expect(closingAsks()).toBe(true)
    const leaving = instance.push('/offertes')
    await flushPromises()
    expect(instance.currentRoute.value.name).toBe('quote')
    await press('Blijven')
    await leaving
    expect(input('Achtertuin')).toBeDefined()
    void instance.push('/offertes')
    await flushPromises()
    await press('Verlaten zonder opslaan')
    expect(instance.currentRoute.value.name).toBe('quotes')
  })

  it('saves a draft with an instalment on a date that is not chosen yet', async () => {
    const { calls, input } = await openQuote({ ...full, payment_plan: plan(10000) })
    await input('Beregening')?.setValue('Achtertuin')
    await vi.advanceTimersByTimeAsync(2000)
    expect(calls).toContain(put)
  })

  it('sends the version back and offers to load a quote again that somebody else changed', async () => {
    const { wrapper, calls, saved, input, press } = await openQuote({ ...full, draft_version: 'v1' }, { [put]: [409, { message: 'Deze offerte is intussen gewijzigd.', code: 'changed_elsewhere' }] })
    await input('Beregening')?.setValue('Achtertuin')
    await vi.advanceTimersByTimeAsync(2000)
    expect(saved[0]).toMatchObject({ draft_version: 'v1' })
    expect(wrapper.text()).toContain('Deze offerte is intussen gewijzigd.')
    await press('Opnieuw laden')
    expect(calls.filter((call) => call === `GET /api/quotes/${ID}`)).toHaveLength(2)
    expect(wrapper.text()).not.toContain('intussen gewijzigd')
    expect(input('Beregening')).toBeDefined()
  })

  it('adds no shipping costs to a quote that is opened from another one', async () => {
    const goods = { ...full.lines[0], code: 'RB1804', quantity: '1' }
    const { calls, instance } = await openQuote({ ...full, lines: [goods] }, {
      [`GET /api/quotes/${OTHER}`]: [200, { ...other, lines: [{ ...goods, code: 'RB3504' }] }], 'POST /api/quotes/shipping-class': [200, { shipping_class: shippingClass }],
    })
    const usual = globalThis.fetch
    vi.stubGlobal('fetch', (target: RequestInfo | URL, init?: RequestInit) => (target === '/api/quotes/preview' && typeof init?.body === 'string' && init.body.includes('Andere')
      ? Promise.resolve(new Response(JSON.stringify({ ...preview, excl_cents: 25000 }), { status: 200 }))
      : usual(target, init)))
    await vi.advanceTimersByTimeAsync(2500)
    await instance.push(`/offertes/${OTHER}`)
    await flushPromises()
    await vi.advanceTimersByTimeAsync(4000)
    expect(calls.filter((call) => call.startsWith('PUT'))).toEqual([])
  })

  it('lets the shipping costs follow the lines after the link was made', async () => {
    const goods = { ...full.lines[0], code: 'RB1804', quantity: '1' }
    const shipping = { ...full.lines[0], id: 'l2', key: 'k2', section: 'overig', code: 'VERZENDKOSTEN', description: 'Verzendkosten', quantity: '1', unit_price_cents: 995 }
    const source = { ...full, lines: [goods, shipping] }
    const answers: Parameters<typeof stubFetch>[0] = { [`POST /api/quotes/${ID}/share`]: [200, source], 'POST /api/quotes/shipping-class': [200, { shipping_class: shippingClass }] }
    const { saved, wrapper, press } = await openQuote(source, answers)
    await vi.advanceTimersByTimeAsync(2500)
    await press('Link maken')
    const quick = globalThis.fetch
    vi.stubGlobal('fetch', (target: RequestInfo | URL, init?: RequestInit) => (typeof target === 'string' && target.endsWith('/shipping-class')
      ? Promise.resolve(new Response(JSON.stringify({ shipping_class: { ...shippingClass, total_excl_cents: 4500 } }), { status: 200 }))
      : quick(target, init)))
    await wrapper.findAll('input').find((candidate) => (candidate.element as HTMLInputElement).value === '1')?.setValue('40')
    await vi.advanceTimersByTimeAsync(4000)
    expect(saved[saved.length - 1]?.lines[1]).toMatchObject({ code: 'VERZENDKOSTEN', unit_price_cents: 4500 })
  })

  it('keeps the answer of an action away from the quote that was opened meanwhile', async () => {
    const { wrapper, calls, instance, press, input } = await openQuote(full, {
      [`GET /api/quotes/${OTHER}`]: [200, other], [`PUT /api/quotes/${OTHER}`]: [200, other], [`POST /api/quotes/${ID}/share`]: [200, full],
    })
    const quick = globalThis.fetch
    vi.stubGlobal('fetch', async (target: RequestInfo | URL, init?: RequestInit) => {
      if (typeof target === 'string' && target.endsWith('/share')) await new Promise((resolve) => { setTimeout(resolve, 4000) })
      return quick(target, init)
    })
    await press('Link maken')
    await instance.push(`/offertes/${OTHER}`)
    await vi.advanceTimersByTimeAsync(5000)
    expect(wrapper.text()).toContain('Offerte O2026-0002')
    await input('Andere')?.setValue('Andere tuin')
    await vi.advanceTimersByTimeAsync(2000)
    expect(calls.filter((call) => call.startsWith('PUT'))).toEqual([`PUT /api/quotes/${OTHER}`])
  })

  it('asks for new prices when another customer is chosen, and leaves a typed price alone', async () => {
    const article = '0193a1c2-7d4e-7f00-8a00-0000000d0001'
    const hit = { id: '0193a1c2-7d4e-7f00-8a00-0000000c0002', name: 'Groen BV', company_name: null, contact: null, email: null, phone: null, address: null, payment_days: null, language: 'nl', vat_number: null, vat_valid: false, quote_kind: 'handel' }
    const priced = { ...full.lines[0], article_id: article, code: 'RB1804', unit_price_cents: 7000, price_manual: false }
    const { wrapper, saved, press } = await openQuote({ ...full, lines: [priced, { ...priced, id: 'l2', key: 'k2', unit_price_cents: 5000, price_manual: true }] }, {
      'GET /api/quotes/customers?q=groen': [200, { data: [hit] }],
      'POST /api/quotes/article-facts': [200, { data: [{ id: article, code: 'RB1804', name: 'Sproeier', unit: 'st', unit_price_cents: 6300, vat_rate: 21, minutes_hundredths: null, category: null }] }],
    })
    await wrapper.get('input[placeholder="Naam, e-mail of plaats"]').setValue('groen')
    await vi.advanceTimersByTimeAsync(400)
    await wrapper.findAll('button').find((button) => button.text().includes('Groen BV'))?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De artikelprijzen kunnen per klant verschillen.')
    await press('Ja')
    await vi.advanceTimersByTimeAsync(2000)
    expect(saved[saved.length - 1]).toMatchObject({ customer_id: hit.id, kind: 'handel', lines: [{ unit_price_cents: 6300 }, { unit_price_cents: 5000 }] })
  })

  it('leaves an option of a template switched off', async () => {
    const template = {
      id: 'sjabloon-1', name: 'Gazon', intro: '', terms: '',
      lines: [{ code: 'GR1', description: 'Gazonsproeier', quantity: '1', unit: 'st', unit_price_cents: 1250, vat_rate: 21, section: 'materiaal', optional: true }],
    }
    const { wrapper, saved, press } = await openQuote(full, { 'GET /api/quotes/templates': [200, { templates: [template] }] })
    await wrapper.findAll('select').find((select) => select.text().includes('Gazon'))?.setValue('sjabloon-1')
    await press('Toepassen')
    await vi.advanceTimersByTimeAsync(2000)
    expect(saved[saved.length - 1]?.lines[1]).toMatchObject({ code: 'GR1', optional: true, selected: false })
  })

  it('applies and saves a template', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    vi.useFakeTimers()
    const template = {
      id: 'sjabloon-1', name: 'Gazon', intro: 'Intro tekst', terms: 'Voorwaarden',
      lines: [{ code: 'GR1', description: 'Gazonsproeier', quantity: '2.5', unit: 'st', unit_price_cents: 1250, vat_rate: 21, section: 'materiaal', optional: false }],
    }
    const calls = stubFetch({
      [`GET /api/quotes/${ID}`]: [200, full],
      'GET /api/quotes/templates': [200, { templates: [template] }],
      'PUT /api/quotes/templates': [200, { templates: [template] }],
      'POST /api/quotes/preview': [200, { ...preview, margin: { lines: [{ counted: true, margin: null }], unknown: ['Sproeier'], revenue_cents: 0, cost_cents: 0, margin_cents: 0, margin_bp: null, min_margin_bp: 0, low: false, known_lines: 0 } }],
    })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    await wrapper.findAll('select').find((select) => select.text().includes('Gazon'))?.setValue('sjabloon-1')
    await wrapper.findAll('button').find((button) => button.text() === 'Toepassen')?.trigger('click')
    await flushPromises()
    const values = wrapper.findAll('input').map((input) => (input.element as HTMLInputElement).value)
    expect(values).toContain('Gazonsproeier')
    expect(wrapper.text()).toContain('is toegevoegd')
    await wrapper.findAll('button').find((button) => button.text() === 'Deze offerte bewaren als sjabloon')?.trigger('click')
    await wrapper.find('dialog input[maxlength="80"]').setValue('Nieuw sjabloon')
    await wrapper.findAll('button').find((button) => button.text() === 'Bewaren')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('PUT /api/quotes/templates')
    await vi.advanceTimersByTimeAsync(500)
    await flushPromises()
    // One request for the totals and the margin together (Melding: TAK-0541).
    expect(calls.some((call) => call.endsWith('/margin'))).toBe(false)
    expect(wrapper.text()).toContain('geen kostprijs')
    expect(wrapper.text()).toContain('Alleen intern')
  })

  it('shows an accepted quote read-only', async () => {
    stubFetch({
      [`GET /api/quotes/${ID}`]: [200, {
        ...full, status: 'akkoord', status_label: 'Akkoord', locked: true, can_invoice: true,
        acceptance: { answer: 'akkoord', name: 'Jan Tuin', at: '2026-12-02T10:00:00Z', via: 'link', signature: null, reason: null, total_cents: 12100, options: [] },
      }],
    })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    expect(wrapper.get('fieldset.qt-fieldset').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('ligt vast')
    expect(wrapper.text()).toContain('Akkoord door Jan Tuin')
    expect(wrapper.text()).toContain('Factuur maken')
    expect(wrapper.findAll('button').some((button) => button.text() === 'Opslaan')).toBe(false)
  })

  it('loads and saves the settings', async () => {
    const settings = {
      number_prefix: 'O', valid_days: 30, hourly_rate_cents: 6500, hourly_cost_cents: 4000, min_margin_bp: 2000, markup_bp: 0, vat_rate: 21,
      call_out_cents: 0, intro: null, terms: null, mail_subject: null, mail_text: null, deposit_invoice: true,
      title: 'Offerte', trade_title: 'Offerte', trade_intro: null, trade_terms: null, trade_mail_subject: null, trade_mail_text: null, terms_line: null, trade_terms_line: null,
      departure_address: 'Nunspeet', km_rate_cents: 45, travel_rate_cents: null, day_hours_hundredths: 800, installers_per_van: 2, default_installers: 1, travel_in_day: false, helpers: [{ key: 'hulp', name: 'Hulp', cost_rate_cents: 2500, tempo_pct: 50, days: null }],
    }
    const calls = stubFetch({
      'GET /api/quotes/settings': [200, settings], 'PUT /api/quotes/settings': [200, settings],
      'GET /api/quotes/terms-files': [200, { data: { handel: null, installatie: { id: '0193a1c2-7d4e-7f00-8a00-0000000000f1', version: 1, name: 'Voorwaarden.pdf', uploaded_at: null } } }],
      'POST /api/quotes/terms-files/installatie': [201, { data: { handel: null, installatie: { id: '0193a1c2-7d4e-7f00-8a00-0000000000f1', version: 2, name: 'Voorwaarden-nieuw.pdf', uploaded_at: null } } }],
    })
    const wrapper = mount(OfferteInstellingenView, { attachTo: document.body, global: { plugins: [await router('/offertes/instellingen')], stubs: { RouterLink: true } } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('PUT /api/quotes/settings')
    expect(wrapper.text()).toContain('Opgeslagen.')

    // The general terms per kind are stored at once, apart from the save button (Melding: TAK-0400).
    expect(wrapper.text()).toContain('Nog geen bestand.')
    const field = wrapper.get<HTMLInputElement>('input[aria-label="Algemene voorwaarden (PDF) installatie"]')
    Object.defineProperty(field.element, 'files', { value: [new File(['%PDF-'], 'Voorwaarden-nieuw.pdf', { type: 'application/pdf' })] })
    await field.trigger('change')
    await flushPromises()
    expect(calls).toContain('POST /api/quotes/terms-files/installatie')
    expect(wrapper.text()).toContain('Voorwaarden-nieuw.pdf')
    expect(wrapper.text()).toContain('versie 2')
  })

  it('says at the field that a quantity cannot be read, saves nothing, and reads "1.250" as a thousand', async () => {
    vi.useFakeTimers()
    const calls = stubFetch({
      [`GET /api/quotes/${ID}`]: [200, full],
      'POST /api/quotes/preview': [200, preview],
      [`PUT /api/quotes/${ID}`]: [200, full],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    const quantity = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '1,5')
    await quantity?.setValue('veel')
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(calls).not.toContain(`PUT /api/quotes/${ID}`)
    expect(wrapper.text()).toContain('een getal is niet te lezen')
    expect(quantity?.attributes('aria-invalid')).toBe('true')

    await quantity?.setValue('1.250')
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    const put = fetchSpy.mock.calls.find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toMatchObject({ lines: [{ quantity: '1250' }] })
  })
})

describe('OpenbareOfferteView', () => {
  const publicQuote = {
    number: 'O2026-0001', title: 'Beregening', status: 'verzonden', status_label: 'Verzonden', quote_date: '2026-12-01', valid_until: null, expired: false,
    language: 'nl', company: { name: 'AquaTech Service', address: null, email: null, phone: null, website: null, kvk: null, vat_number: null, iban: null },
    customer: { name: 'Jan Tuin' }, delivery_address: null, intro: 'Hierbij onze offerte.', terms: 'Betaling binnen 14 dagen.', layout: 'specificatie',
    lines: [
      { key: 'k1', section: 'materiaal', section_label: 'Materiaal', code: null, description: 'Sproeier', quantity: '2', unit: 'st', unit_price_cents: 5000, amount_cents: 10000, vat_rate: 21, optional: false, selected: true },
      { key: 'k2', section: 'overig', section_label: 'Overig', code: null, description: 'Extra pomp', quantity: '1', unit: 'st', unit_price_cents: 20000, amount_cents: 20000, vat_rate: 21, optional: true, selected: false },
    ],
    sections: [{ section: 'materiaal', label: 'Materiaal', amount_cents: 10000 }], discount_type: 'pct', discount_bp: 0, discount_note: null, subtotal_cents: 10000, discount_total_cents: 0, excl_cents: 10000,
    vat_cents: 2100, total_cents: 12100, vat, vat_reverse_charge: false, deposit_amount_cents: 0, payment_days: 14, version: 'v1', can_respond: true, acceptance: null,
  }

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
    history.replaceState(null, '', '/')
  })

  it('sends the token as a header and updates totals when an option is ticked', async () => {
    history.replaceState(null, '', '/offerte#t=geheim')
    const headers: (string | null)[] = []
    document.cookie = 'XSRF-TOKEN=test'
    vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
      // Only the public quote calls count: a timer of an earlier test (autosave) can still fire in this window.
      if (input.includes('/api/public/quote')) headers.push(new Headers(init?.headers).get('X-Offerte-Token'))
      const body = init?.method === 'POST' ? { ...preview, total_cents: 36300 } : publicQuote
      return Promise.resolve(new Response(JSON.stringify(body), { status: 200 }))
    })
    const wrapper = mount(OpenbareOfferteView, { attachTo: document.body })
    await flushPromises()
    expect(headers).toEqual(['geheim'])
    expect(location.hash).toBe('')
    expect(wrapper.text()).toContain('O2026-0001')
    expect(wrapper.text()).toContain('Hierbij onze offerte.')
    await wrapper.findAll('input[type="checkbox"]')[0]?.setValue(true)
    await flushPromises()
    expect(headers).toEqual(['geheim', 'geheim'])
    expect(wrapper.text()).toContain('363,00')
  })

  it('refuses to agree without a signature', async () => {
    history.replaceState(null, '', '/offerte#t=geheim')
    document.cookie = 'XSRF-TOKEN=test'
    vi.stubGlobal('fetch', (_input: string, init?: RequestInit) =>
      Promise.resolve(init?.method === 'POST'
        ? new Response(JSON.stringify({ message: 'changed', code: 'changed' }), { status: 409 })
        : new Response(JSON.stringify(publicQuote), { status: 200 })))
    const wrapper = mount(OpenbareOfferteView, { attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('input[type="checkbox"]')[1]?.setValue(true)
    const agree = wrapper.findAll('button').find((button) => button.text() === 'Akkoord geven')
    await agree?.trigger('click')
    expect(wrapper.text()).toContain('Zet je handtekening.')
  })

  it('groups lines per section with a section total, and hides line prices with the layout totaal', async () => {
    history.replaceState(null, '', '/offerte#t=geheim')
    let body: unknown = publicQuote
    vi.stubGlobal('fetch', () => Promise.resolve(new Response(JSON.stringify(body), { status: 200 })))
    const specification = mount(OpenbareOfferteView, { attachTo: document.body })
    await flushPromises()
    expect(specification.findAll('.qt-doc-section').map((row) => row.text())).toEqual(['Materiaal', 'Overig'])
    expect(specification.find('.qt-doc-subtotal').text()).toContain('100,00')
    expect(specification.find('.qt-doc-optional').text()).toContain('Extra pomp')
    specification.unmount()

    history.replaceState(null, '', '/offerte#t=geheim')
    body = { ...publicQuote, layout: 'totaal' }
    const totalOnly = mount(OpenbareOfferteView, { attachTo: document.body })
    await flushPromises()
    // "Totaal per onderdeel" (as in the old app): the section total stays, the line prices go.
    expect(totalOnly.find('.qt-doc-subtotal').text()).toContain('100,00')
    expect(totalOnly.text()).not.toContain('50,00')
  })

  it('shows the columns Korting and Netto on the public quote only when a line has a discount (TAK-0079)', async () => {
    history.replaceState(null, '', '/offerte#t=geheim')
    let body: unknown = publicQuote
    vi.stubGlobal('fetch', () => Promise.resolve(new Response(JSON.stringify(body), { status: 200 })))
    const plain = mount(OpenbareOfferteView, { attachTo: document.body })
    await flushPromises()
    expect(plain.text()).not.toContain('Korting')
    plain.unmount()

    history.replaceState(null, '', '/offerte#t=geheim')
    const first = publicQuote.lines[0]
    body = { ...publicQuote, lines: [{ ...first, discount_type: 'pct', discount_bp: 1000, discount_cents: 0, net_unit_price_cents: 4500 }, ...publicQuote.lines.slice(1)] }
    const withDiscount = mount(OpenbareOfferteView, { attachTo: document.body })
    await flushPromises()
    expect(withDiscount.findAll('th').map((cell) => cell.text())).toEqual(expect.arrayContaining(['Korting', 'Netto']))
    expect(withDiscount.text()).toContain('10%')
    expect(withDiscount.text()).toContain('45,00')
  })

  it('shows an error without a token', async () => {
    const wrapper = mount(OpenbareOfferteView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Open de offerte opnieuw met de link in de e-mail.')
  })
})

describe('quote api helpers', () => {
  it('parses a quote and a public quote and builds paths', () => {
    expect(quoteSchema.safeParse(full).success).toBe(true)
    expect(quoteSchema.safeParse({ ...full, total_cents: 'x' }).success).toBe(false)
    expect(publicQuoteSchema.safeParse({ number: 1 }).success).toBe(false)
    expect(quotesPath({ search: ' tuin ', status: 'akkoord', archived: true, page: 2, archive: 'toon', all: true })).toBe('/api/quotes?search=tuin&status=akkoord&archived=1&archive=toon&all=1&page=2')
    expect(tokenFromHash('#t=abc')).toBe('abc')
    expect(tokenFromHash('')).toBe('')
    expect(statusTone({ status: 'verzonden', expired: true })).toBe('warning')
    expect(draftOf(quoteSchema.parse(full)).lines[0]?.quantity).toBe('1.5')
  })
})
