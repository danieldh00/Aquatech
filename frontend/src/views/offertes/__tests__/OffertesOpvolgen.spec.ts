import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { quotesPath, type PublicQuote, type QuoteSource } from '@/api/quotes'
import { refreshSession, resetSessionForTests } from '@/session'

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

/** Following up quotes: undo, today's prices, the live link, reminders, the lists behind the dashboard (Melding: TAK-0541). */
describe('Offertes opvolgen', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    vi.useFakeTimers()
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
  enableAutoUnmount(afterEach)

  async function open(source: object, routes: Parameters<typeof stubFetch>[0] = {}) {
    const calls = stubFetch({ [`GET /api/quotes/${ID}`]: [200, source], 'POST /api/quotes/preview': [200, preview], [`PUT /api/quotes/${ID}`]: [200, source], ...routes })
    const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [await router(`/offertes/${ID}`)] } })
    await flushPromises()
    const press = async (text: string) => {
      await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
      await flushPromises()
    }
    return { wrapper, calls, press }
  }

  async function list(path: string, routes: Parameters<typeof stubFetch>[0]) {
    const calls = stubFetch(routes)
    const wrapper = mount(OffertesView, { attachTo: document.body, global: { plugins: [await router(path)] } })
    await flushPromises()
    return { wrapper, calls }
  }
  const answer = (data: object[]) => [200, { data, total: data.length, page: 1, per_page: 50, stats }] as [number, unknown]

  it('puts a removed line back in its place', async () => {
    const [line] = full.lines
    const { wrapper, press } = await open({ ...full, lines: [line, { ...line, id: 'l2', key: 'k2', description: 'Leiding' }] })
    const names = () => wrapper.findAll('input').map((input) => input.element.value).filter((value) => ['Sproeier', 'Leiding'].includes(value))
    await wrapper.findAll('button').find((button) => button.attributes('aria-label') === 'Regel verwijderen')?.trigger('click')
    expect(names()).toEqual(['Leiding'])
    expect(wrapper.text()).toContain('Regel “Sproeier” verwijderd.')
    await press('Ongedaan maken')
    expect(names()).toEqual(['Sproeier', 'Leiding'])
    expect(wrapper.text()).not.toContain('Ongedaan maken')
  })

  it('tells that article prices changed and updates them on request only', async () => {
    const concept = { ...full, lines: full.lines.map((line) => ({ ...line, article_id: '0193a1c2-7d4e-7f00-8a00-0000000a0001', code: 'SPR-1', price_manual: false })) }
    const { wrapper, calls, press } = await open(concept, {
      [`GET /api/quotes/${ID}/prices`]: [200, { changed: 1, difference_cents: 250 }],
      [`POST /api/quotes/${ID}/prices`]: [200, concept],
    })
    expect(wrapper.text()).toContain('1 artikelprijs is gewijzigd')
    expect(wrapper.text()).toContain('2,50')
    expect(calls).not.toContain(`POST /api/quotes/${ID}/prices`)
    await press('Prijzen bijwerken')
    expect(calls).toContain(`POST /api/quotes/${ID}/prices`)
  })

  it('warns that the customer sees every change of a sent quote, with the way back to concept', async () => {
    const { wrapper, press } = await open({ ...full, status: 'verzonden', status_label: 'Verzonden', share: { ...full.share, active: true, url: 'https://shop.example/offerte#t=x' } })
    expect(wrapper.text()).toContain('De klant ziet wijzigingen meteen.')
    await press('Terug naar concept')
    expect(wrapper.find('dialog[open]').exists()).toBe(true)
  })

  it('shows the reminders and switches them off for one quote', async () => {
    const sent = { ...full, status: 'verzonden', status_label: 'Verzonden', follow_up: { last_at: null, next_on: '2026-12-20', off: false } }
    const { wrapper, calls } = await open(sent, { [`PUT /api/quotes/${ID}/follow-up`]: [200, { ...sent, follow_up: { last_at: null, next_on: null, off: true } }] })
    expect(wrapper.text()).toContain('Volgende herinnering: 20 dec 2026')
    const tick = wrapper.findAll('label').find((label) => label.text() === 'Geen herinnering voor deze offerte')?.get<HTMLInputElement>('input')
    await tick?.setValue(true)
    await flushPromises()
    expect(calls).toContain(`PUT /api/quotes/${ID}/follow-up`)
    expect(wrapper.text()).not.toContain('Volgende herinnering')
  })

  it('opens the list on the filter of the dashboard, over all users', async () => {
    const path = quotesPath({ status: 'opvolgen', archive: 'verberg', all: true })
    const { calls } = await list('/offertes?status=opvolgen&alle=1', { [`GET ${path}`]: answer([summary]) })
    expect(calls).toContain(`GET ${path}`)
  })

  it('brings a deleted quote back from the list', async () => {
    const deleted = quotesPath({ archive: 'verwijderd', all: false })
    const { wrapper, calls } = await list('/offertes', {
      [`GET ${quotesPath({ all: false })}`]: answer([summary]),
      [`GET ${deleted}`]: answer([{ ...summary, deleted_at: '2026-12-10T10:00:00Z' }]),
      [`POST /api/quotes/${ID}/restore`]: [200, full],
    })
    await wrapper.get('#q-archive').setValue('verwijderd')
    await flushPromises()
    expect(wrapper.get('tbody tr').find('a').exists()).toBe(false)
    await wrapper.findAll('button').find((button) => button.text() === 'Terughalen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/quotes/${ID}/restore`)
    expect(wrapper.text()).toContain('Offerte O2026-0001 is teruggehaald.')
  })

  it('extends the selected quotes and names the ones that were skipped', async () => {
    const { wrapper, calls } = await list('/offertes', {
      [`GET ${quotesPath({ all: false })}`]: answer([{ ...summary, status: 'verzonden', status_label: 'Verzonden', expired: true }]),
      [`GET ${quotesPath({ archive: 'verberg', all: false })}`]: answer([summary]),
      'POST /api/quotes/extend': [200, { extended: 1, skipped: ['O2026-0009'] }],
    })
    await wrapper.get('tbody input[type="checkbox"]').setValue(true)
    await wrapper.findAll('button').find((button) => button.text() === 'Geldigheid verlengen (1)')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/quotes/extend')
    expect(wrapper.text()).toContain('1 offerte verlengd; al beantwoord en overgeslagen: O2026-0009')
  })

  it('lets the customer ask for a new quote after it expired', async () => {
    const quote: PublicQuote = {
      number: 'O2026-0001', kind: 'handel', title: 'Beregening', status: 'verzonden', status_label: 'Verzonden', quote_date: '2026-10-01', valid_until: '2026-10-31', expired: true, language: 'nl',
      company: { name: 'AquaTech Service', address: null, email: null, phone: null, website: null, kvk: null, vat_number: null, iban: null, logo_url: null, logo_band: false, header_color: '#123456', accent_color: '#654321' },
      customer: { name: 'Jan Tuin' }, delivery_address: null, intro: null, terms: null, terms_file: null, layout: 'totaal', lines: [], sections: [], discount_type: 'pct', discount_bp: 0, discount_note: null,
      subtotal_cents: 10000, discount_total_cents: 0, excl_cents: 10000, vat_cents: 2100, total_cents: 12100, vat: [], vat_reverse_charge: false, deposit_amount_cents: 0, payment_days: 14, version: 'v1',
      can_respond: false, can_request_renewal: true, renewal_requested: false, acceptance: null,
    }
    const refuse = () => Promise.reject(new Error('not expected'))
    const renew = vi.fn(() => Promise.resolve({ ...quote, can_request_renewal: false, renewal_requested: true }))
    const source: QuoteSource = { load: () => Promise.resolve(quote), preview: refuse, respond: refuse, renew, pdf: refuse, terms: refuse }
    const wrapper = mount(OpenbareOfferteView, { props: { source } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Vraag een nieuwe offerte aan')?.trigger('click')
    await flushPromises()
    expect(renew).toHaveBeenCalledOnce()
    expect(wrapper.text()).toContain('Uw aanvraag voor een nieuwe offerte is ontvangen.')
    expect(wrapper.text()).not.toContain('Vraag een nieuwe offerte aan')
  })
})
