import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, signIn, stubFetch } from '@/__tests__/fake-api'
import { customer, customerPage } from '@/__tests__/klanten-fixtures'
import { draftOf, invoicesPath, invoiceDate, statusTone, today } from '@/api/invoices'
import { refreshSession, resetSessionForTests } from '@/session'

import FactuurInstellingenView from '../FactuurInstellingenView.vue'
import FacturenView from '../FacturenView.vue'
import FactuurView from '../FactuurView.vue'

const ID = '0193a1c2-7d4e-7f00-8a00-0000000a0001'

const final = {
  id: ID,
  number: 'F2026-0001',
  status: 'definitief',
  status_label: 'Openstaand',
  kind: 'factuur',
  kind_label: 'Factuur',
  credit_of_id: null,
  customer_id: null,
  debtor_id: null,
  source: 'handmatig',
  invoice_date: '2026-12-01',
  due_date: '2026-12-15',
  customer_name: 'Jan Tuin',
  reference: null,
  excl_cents: 10000,
  vat_cents: 2100,
  total_cents: 12100,
  overdue: false,
  paid_at: null,
  credited_at: null,
  sent_at: null,
  handed_over_at: null,
  exported_at: null,
  created_at: '2026-12-01T09:00:00Z',
  payment_days: 14,
  language: 'nl',
  customer: { name: 'Jan Tuin', contact: null, address: 'Dorpsstraat 1', email: 'jan@example.nl', phone: null, vat_number: null },
  intro: null,
  notes: null,
  prices_incl: false,
  vat_reverse_charge: false,
  discount_type: 'pct',
  discount_bp: 0,
  discount_cents: 0,
  discount_note: null,
  subtotal_cents: 10000,
  discount_total_cents: 0,
  vat: [{ rate: 21, excl_cents: 10000, vat_cents: 2100 }],
  categories: [
    { group: 'producten', rate: 21, excl_cents: 6000, vat_cents: 1260 },
    { group: 'arbeid', rate: 21, excl_cents: 4000, vat_cents: 840 },
  ],
  paid_via: null,
  sent_to: null,
  send_error: null,
  no_reminder_until: null,
  credit_of_number: null,
  credits: [],
  lines: [
    {
      id: '0193a1c2-7d4e-7f00-8a00-0000000a0101', article_id: null, code: null, description: 'Sproeier', quantity: '1.5', unit: 'st',
      unit_price_cents: 6667, amount_cents: 10000, vat_rate: 21, revenue_group: 'producten', revenue_group_label: 'Producten', is_deposit: false,
    },
  ],
}
const listRow = { ...final, open_cents: 12100, reminder: null, visma: null }
const stats = { open_cents: 12100, open_count: 1, overdue_cents: 0, overdue_count: 0, month_excl_cents: 10000, draft_count: 0 }
const draft = { ...final, number: null, status: 'concept', status_label: 'Concept' }
const preview = { subtotal_cents: 10000, discount_total_cents: 0, excl_cents: 10000, vat_cents: 2100, total_cents: 12100, vat: final.vat }

async function router(path: string): Promise<Router> {
  const empty = { render: () => null }
  const instance = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: empty },
      { path: '/facturen', name: 'invoices', component: empty },
      { path: '/facturen/instellingen', name: 'invoice-settings', component: empty },
      { path: '/debiteuren', name: 'debtors', component: empty },
      { path: '/facturen/visma', name: 'visma', component: empty },
      { path: '/facturen/:id', name: 'invoice', component: empty },
    ],
  })
  await instance.push(path)
  await instance.isReady()
  return instance
}

describe('Facturen', () => {
  // A view left open sends its delayed preview into the next test.
  enableAutoUnmount(afterEach)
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

  it('lists invoices with a link, status, total and the open amount', async () => {
    stubFetch({ [`GET ${invoicesPath()}`]: [200, { data: [listRow], total: 1, page: 1, per_page: 50, open_cents: 12100, stats }] })
    const wrapper = mount(FacturenView, { attachTo: document.body, global: { plugins: [await router('/facturen')] } })
    await flushPromises()
    const row = wrapper.get('tbody tr')
    expect(row.get('a').attributes('href')).toBe(`/facturen/${ID}`)
    expect(row.text()).toContain('Openstaand')
    expect(row.text()).toContain('121,00')
    expect(wrapper.text()).toContain('openstaand (1)')
    expect(wrapper.text()).toContain('gefactureerd deze maand')
  })

  it('filters on status', async () => {
    const calls = stubFetch({
      [`GET ${invoicesPath()}`]: [200, { data: [listRow], total: 1, page: 1, per_page: 50, open_cents: 12100, stats }],
      [`GET ${invoicesPath({ status: 'te_laat' })}`]: [200, { data: [], total: 0, page: 1, per_page: 50, open_cents: 0, stats }],
    })
    const wrapper = mount(FacturenView, { attachTo: document.body, global: { plugins: [await router('/facturen')] } })
    await flushPromises()
    await wrapper.get('select').setValue('te_laat')
    await flushPromises()
    expect(calls).toContain(`GET ${invoicesPath({ status: 'te_laat' })}`)
    expect(wrapper.text()).toContain('Geen facturen gevonden.')
  })

  it('shows a final invoice read-only and marks it paid', async () => {
    const calls = stubFetch({
      [`GET /api/invoices/${ID}`]: [200, final],
      [`POST /api/invoices/${ID}/paid`]: [200, { ...final, status: 'betaald', status_label: 'Betaald', paid_at: '2026-12-02T11:00:00Z' }],
    })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Factuur F2026-0001')
    expect(wrapper.get('tbody tr').text()).toContain('1,5')
    expect(wrapper.text()).toContain('121,00')
    expect(wrapper.text()).toContain('Omzet per categorie')
    expect(wrapper.text()).toContain('Arbeid (21%)')
    await wrapper.findAll('button').find((button) => button.text() === 'Betaald')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/invoices/${ID}/paid`)
    expect(wrapper.text()).toContain('Gemarkeerd als betaald.')
  })

  it('edits a draft with totals from the server and makes it final', async () => {
    vi.useFakeTimers({ now: new Date('2026-12-01T10:00:00Z') })
    const calls = stubFetch({
      [`GET /api/invoices/${ID}`]: [200, draft],
      'POST /api/invoices/preview': [200, preview],
      [`PUT /api/invoices/${ID}`]: [200, draft],
      [`POST /api/invoices/${ID}/finalize`]: [200, final],
    })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Factuur (concept)')
    const description = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'Sproeier')
    await description?.setValue('Sproeier groot')
    await vi.advanceTimersByTimeAsync(500)
    await flushPromises()
    expect(calls).toContain('POST /api/invoices/preview')
    expect(wrapper.text()).toContain('121,00')

    await wrapper.findAll('button').find((button) => button.text() === 'Definitief maken')?.trigger('click')
    await flushPromises()
    // First saved with the change, then made final.
    expect(calls.sent(`PUT /api/invoices/${ID}`)).toMatchObject({ lines: [{ description: 'Sproeier groot' }] })
    expect(calls.indexOf(`POST /api/invoices/${ID}/finalize`)).toBeGreaterThan(calls.indexOf(`PUT /api/invoices/${ID}`))
    expect(wrapper.text()).toContain('Factuur F2026-0001 is definitief.')
  })

  it.each([false, true])('shows "Btw verlegd" after reopening a draft while it is %s, and saves the choice (TAK-0434)', async (on) => {
    vi.useFakeTimers()
    const bodies: Record<string, unknown>[] = []
    const reopened = { ...draft, customer_id: '0193a1c2-7d4e-7f00-8a00-0000000c0001', vat_reverse_charge: on, reverse_charge_allowed: true }
    stubFetch({
      [`GET /api/invoices/${ID}`]: [200, reopened],
      'POST /api/invoices/preview': [200, preview],
      [`PUT /api/invoices/${ID}`]: [200, reopened],
    })
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body) as Record<string, unknown>)
      return realFetch(input, init)
    })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    const choice = wrapper.findAll('label').find((label) => label.text().startsWith('Btw verlegd'))
    expect((choice?.get('input').element)?.checked).toBe(on)

    await choice?.get('input').setValue(!on)
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(bodies[bodies.length - 1]?.vat_reverse_charge).toBe(!on)
  })

  /** Opens the draft and records the JSON body of every PUT. */
  async function openDraft(routes: Parameters<typeof stubFetch>[0]) {
    const calls = stubFetch({ [`GET /api/invoices/${ID}`]: [200, draft], 'POST /api/invoices/preview': [200, preview], ...routes })
    const bodies: Record<string, unknown>[] = []
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body) as Record<string, unknown>)
      return realFetch(input, init)
    })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    const press = async (text: string) => {
      await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
      await flushPromises()
    }
    return { wrapper, calls, bodies, press }
  }

  it.each([
    ['Op vandaag zetten', '2026-12-20', null],
    ['Datum houden', '2026-12-01', '2026-12-15'],
  ])('asks what to do with an older invoice date when making it final: %s', async (choice, invoiceDay, due) => {
    vi.useFakeTimers({ toFake: ['Date'], now: new Date('2026-12-20T10:00:00Z') })
    const { calls, bodies, press } = await openDraft({ [`PUT /api/invoices/${ID}`]: [200, draft], [`POST /api/invoices/${ID}/finalize`]: [200, final] })
    await press('Definitief maken')
    expect(calls).not.toContain(`POST /api/invoices/${ID}/finalize`)
    await press(choice)
    expect(bodies[0]).toMatchObject({ invoice_date: invoiceDay, due_date: due })
    expect(calls).toContain(`POST /api/invoices/${ID}/finalize`)
  })

  it('does not make an invoice final when saving it is refused (TAK-0547)', async () => {
    vi.useFakeTimers({ toFake: ['Date'], now: new Date('2026-12-01T10:00:00Z') })
    const { wrapper, calls, press } = await openDraft({ [`PUT /api/invoices/${ID}`]: [422, { message: 'x', errors: { invoice_date: ['Kies een datum.'] } }], [`POST /api/invoices/${ID}/finalize`]: [200, final] })
    await press('Definitief maken')
    expect(calls).toContain(`PUT /api/invoices/${ID}`)
    expect(calls).not.toContain(`POST /api/invoices/${ID}/finalize`)
    expect(wrapper.text()).toContain('Kies een datum.')
  })

  it('keeps the phone number of the customer when saving', async () => {
    const withPhone = { ...draft, customer: { ...draft.customer, phone: '0341 123456' } }
    const { bodies, press } = await openDraft({ [`GET /api/invoices/${ID}`]: [200, withPhone], [`PUT /api/invoices/${ID}`]: [200, withPhone] })
    await press('Opslaan')
    expect(bodies[0]?.customer).toMatchObject({ phone: '0341 123456' })
  })

  it('sends the version back and offers to load a draft again that somebody else changed', async () => {
    const { wrapper, calls, bodies, press } = await openDraft({
      [`GET /api/invoices/${ID}`]: [200, { ...draft, version: 'v1' }],
      [`PUT /api/invoices/${ID}`]: [409, { message: 'Deze factuur is intussen gewijzigd.', code: 'changed_elsewhere' }],
    })
    await press('Opslaan')
    expect(bodies[0]?.version).toBe('v1')
    expect(wrapper.text()).toContain('Deze factuur is intussen gewijzigd.')
    await press('Opnieuw laden')
    expect(calls.filter((call) => call === `GET /api/invoices/${ID}`)).toHaveLength(2)
    expect(wrapper.text()).not.toContain('intussen gewijzigd')
  })

  it('turns a found article into a line with code, unit and price', async () => {
    vi.useFakeTimers()
    const calls = stubFetch({
      [`GET /api/invoices/${ID}`]: [200, draft],
      'POST /api/invoices/preview': [200, preview],
      'GET /api/invoices/articles?q=sproe': [200, { data: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', code: 'SPR.12', name: 'Sproeier 12', unit: 'st', unit_price_cents: 1250, vat_rate: 21 }] }],
    })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    await wrapper.find('input[placeholder="Code of naam"]').setValue('sproe')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(calls).toContain('GET /api/invoices/articles?q=sproe')
    await wrapper.findAll('button').find((button) => button.text().includes('SPR.12'))?.trigger('click')
    const values = wrapper.findAll('input').map((input) => (input.element as HTMLInputElement).value)
    expect(values).toContain('SPR.12')
    expect(values).toContain('Sproeier 12')
    expect(values).toContain('12,50')
  })

  it('opens a new loose invoice without a page error and runs the first totals preview', async () => {
    vi.useFakeTimers()
    const calls = stubFetch({ 'POST /api/invoices/preview': [200, preview] })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router('/facturen/nieuw')] } })
    await flushPromises()
    await vi.advanceTimersByTimeAsync(500)
    await flushPromises()
    expect(calls).toContain('POST /api/invoices/preview')
    wrapper.unmount()
  })

  it('shows on the draft what the work order warned about when it was made', async () => {
    stubFetch({ [`GET /api/invoices/${ID}`]: [200, draft], 'POST /api/invoices/preview': [200, preview] })
    window.history.replaceState({ warnings: ['Geen uurtarief ingesteld.', 3] }, '')
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    window.history.replaceState(null, '')
    expect(wrapper.findAll('.ui-alert--warning').map((alert) => alert.text())).toEqual(['Geen uurtarief ingesteld.'])
  })

  it('shows the expiry date and lets a new payment term make it follow again', async () => {
    stubFetch({ [`GET /api/invoices/${ID}`]: [200, draft], 'POST /api/invoices/preview': [200, preview] })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    const dates = () => wrapper.findAll('input[type="date"]').map((input) => (input.element as HTMLInputElement).value)
    expect(dates()).toEqual(['2026-12-01', '2026-12-15'])
    await wrapper.find('input[inputmode="numeric"]').setValue('30')
    expect(dates()).toEqual(['2026-12-01', ''])
  })

  it('lets a chosen customer with another payment term clear the expiry date', async () => {
    vi.useFakeTimers()
    const person = { ...customer(1, 'Piet Tuin'), email: 'piet@example.com' }
    stubFetch({
      [`GET /api/invoices/${ID}`]: [200, draft],
      'POST /api/invoices/preview': [200, preview],
      'GET /api/customers?q=Piet&page=1&per_page=8': [200, customerPage([person])],
      [`GET /api/invoices/customer-profile/${person.id}`]: [200, { id: person.id, customer: { name: 'Piet Tuin', contact: null, address: null, email: null, phone: null, vat_number: null }, payment_days: 30, language: 'nl', reverse_charge_allowed: false }],
    })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    await wrapper.find('input[type="search"]').setValue('Piet')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text().includes('Piet Tuin'))?.trigger('click')
    await flushPromises()
    expect(wrapper.findAll('input[type="date"]').map((input) => (input.element as HTMLInputElement).value)).toEqual(['2026-12-01', ''])
  })

  it('loads and saves the settings', async () => {
    const settings = {
      settings: {
        prefix: 'F', payment_days: 14, payment_text: '', footer: '', auto_send: false, mail_subject: 'Factuur', mail_text: 'Beste', installation_mail_subject: '', installation_mail_text: '',
        web_orders: true, web_orders_finalize: true, supplement_pay_link_from_cents: null, web_credit_on_approval: false, debtor_start: 1000, draft_on_done: true, categories: { 'producten:21': { name: 'Omzet', account: '8000' } },
      },
      profile: { company_name: 'AquaTech Service' },
      groups: { producten: 'Producten', arbeid: 'Arbeid', overig: 'Overig' },
      vat_rates: [21, 9, 0],
    }
    const step = (key: string, title: string, days: number, enabled: boolean) => ({ key, title, enabled, days, subject: `${title} {nummer}`, text: 'Beste {klant}', installation_subject: '', installation_text: '' })
    const reminders = {
      stop_after_days: 90,
      steps: [step('herinnering', 'Herinnering', 7, true), step('aanmaning', 'Aanmaning', 21, true), step('laatste_aanmaning', 'Laatste aanmaning', 35, false)],
      module_on: false,
      mail_ready: true,
      iban_ready: true,
      placeholders: ['klant', 'nummer'],
    }
    const calls = stubFetch({
      'GET /api/invoices/settings': [200, settings],
      'PUT /api/invoices/settings': [200, settings],
      'GET /api/invoices/reminders/settings': [200, reminders],
      'PUT /api/invoices/reminders/settings': [200, { ...reminders, module_on: true }],
    })
    const wrapper = mount(FactuurInstellingenView, { attachTo: document.body, global: { plugins: [await router('/facturen/instellingen')] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Producten 21%')
    expect(wrapper.text()).toContain('Eerste debiteurnummer')
    expect(wrapper.text()).toContain('Conceptfactuur klaarzetten zodra een werkorder op Gereed gaat')
    expect(wrapper.text()).toContain('Creditfactuur van een retour direct bij goedkeuren')
    // Both mails have a version for Installatie; empty = the text of Handel (TAK-0406).
    for (const button of wrapper.findAll('button').filter((candidate) => candidate.text() === 'Installatie')) await button.trigger('click')
    expect(wrapper.text().match(/Leeg = het onderwerp van Handel/g)).toHaveLength(4)
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('PUT /api/invoices/settings')
    expect(wrapper.text()).toContain('Opgeslagen.')

    expect(wrapper.text()).toContain('de module Betalingsherinneringen staat uit')
    expect(wrapper.text()).toContain('Laatste aanmaning')
    await wrapper.findAll('button').find((button) => button.text() === 'Herinneringen opslaan')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('PUT /api/invoices/reminders/settings')
    expect(wrapper.text()).toContain('Herinneringen opgeslagen.')
    expect(wrapper.text()).not.toContain('de module Betalingsherinneringen staat uit')
  })

  it('reads "1.250" as twelve hundred fifty euros and does not save a price it cannot read', async () => {
    const calls = stubFetch({
      [`GET /api/invoices/${ID}`]: [200, draft],
      'POST /api/invoices/preview': [200, preview],
      [`PUT /api/invoices/${ID}`]: [200, draft],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    const price = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '66,67')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Opslaan')
    await price?.setValue('twaalf')
    await save?.trigger('click')
    await flushPromises()
    expect(calls).not.toContain(`PUT /api/invoices/${ID}`)
    expect(wrapper.text()).toMatch(/Geen geldig (getal|bedrag)/)

    await price?.setValue('1.250')
    const term = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '14')
    await term?.setValue('veertien')
    await save?.trigger('click')
    await flushPromises()
    expect(calls).not.toContain(`PUT /api/invoices/${ID}`)

    await term?.setValue('30')
    await save?.trigger('click')
    await flushPromises()
    const put = fetchSpy.mock.calls.find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toMatchObject({ payment_days: 30, lines: [{ unit_price_cents: 125000 }] })
  })

  it('sends the deposit mark back and never drops a line without a description', async () => {
    const deposit = { ...final.lines[0], id: '0193a1c2-7d4e-7f00-8a00-0000000a0102', description: 'Af: aanbetaling', quantity: '1', unit_price_cents: -27000, is_deposit: true }
    const calls = stubFetch({
      [`GET /api/invoices/${ID}`]: [200, { ...draft, lines: [...draft.lines, deposit] }],
      'POST /api/invoices/preview': [200, preview],
      [`PUT /api/invoices/${ID}`]: [422, { message: 'fout', errors: { 'lines.2.description': ['Omschrijving is verplicht.'] } }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    // An empty row and a row with only a price: the empty one stays behind, the message lands on the other.
    const add = wrapper.findAll('button').find((button) => button.text().includes('Regel'))
    await add?.trigger('click')
    await add?.trigger('click')
    const prices = wrapper.findAll('.iv-line').slice(-1)[0]?.findAll('input').filter((input) => (input.element as HTMLInputElement).inputMode === 'decimal')
    await prices?.slice(-1)[0]?.setValue('12,50')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`PUT /api/invoices/${ID}`)
    const put = fetchSpy.mock.calls.find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toMatchObject({ lines: [{ is_deposit: false }, { is_deposit: true }, { description: '', unit_price_cents: 1250 }] })
    expect(wrapper.findAll('.iv-line').map((line) => line.text().includes('Omschrijving is verplicht.'))).toEqual([false, false, false, true])
  })

  it('asks before an invoice that was paid online is open again', async () => {
    const paid = { ...final, status: 'betaald', status_label: 'Betaald', paid_at: '2026-12-02T11:00:00Z', paid_via: 'online' }
    const calls = stubFetch({ [`GET /api/invoices/${ID}`]: [200, paid], [`POST /api/invoices/${ID}/paid`]: [200, final] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    const reopen = () => wrapper.findAll('button').filter((button) => button.text() === 'Weer openzetten')
    await reopen()[0]?.trigger('click')
    await flushPromises()
    expect(calls).not.toContain(`POST /api/invoices/${ID}/paid`)
    await reopen().slice(-1)[0]?.trigger('click')
    await flushPromises()
    const post = fetchSpy.mock.calls.find(([url]) => url === `/api/invoices/${ID}/paid`)
    expect(JSON.parse(post?.[1]?.body as string)).toMatchObject({ paid: false, confirm_online: true })
  })

  it('asks before leaving a draft with typed input, not after saving', async () => {
    stubFetch({ [`GET /api/invoices/${ID}`]: [200, draft], 'POST /api/invoices/preview': [200, preview], [`PUT /api/invoices/${ID}`]: [200, draft] })
    const instance = await router(`/facturen/${ID}`)
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    await wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'Sproeier')?.setValue('Pomp')
    void instance.push('/facturen')
    await flushPromises()
    expect(instance.currentRoute.value.name).toBe('invoice')
    await wrapper.findAll('button').find((button) => button.text() === 'Blijven')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    await instance.push('/facturen')
    expect(instance.currentRoute.value.name).toBe('invoices')
    wrapper.unmount()
  })

  it('offers mailing the selection only to who may edit invoices', async () => {
    const list = { [`GET ${invoicesPath()}`]: [200, { data: [listRow], total: 1, page: 1, per_page: 50, open_cents: 12100, stats }] as [number, unknown] }
    for (const [rights, shown] of [[['facturen.inzien'], false], [['facturen.inzien', 'facturen.bewerken'], true]] as const) {
      await signIn(rights)
      stubFetch(list)
      const wrapper = mount(FacturenView, { attachTo: document.body, global: { plugins: [await router('/facturen')] } })
      await flushPromises()
      await wrapper.get('tbody input[type="checkbox"]').setValue(true)
      expect(wrapper.text()).toContain('1 geselecteerd')
      expect(wrapper.text().includes('Versturen per e-mail')).toBe(shown)
      wrapper.unmount()
    }
  })

  it('opens with the filter of the address, for the task of unsent invoices', async () => {
    const calls = stubFetch({ [`GET ${invoicesPath({ status: 'niet_verstuurd' })}`]: [200, { data: [listRow], total: 1, page: 1, per_page: 50, open_cents: 12100, stats }] })
    const wrapper = mount(FacturenView, { attachTo: document.body, global: { plugins: [await router('/facturen?status=niet_verstuurd')] } })
    await flushPromises()
    expect(calls.filter((call) => call.startsWith('GET'))).toEqual([`GET ${invoicesPath({ status: 'niet_verstuurd' })}`])
    expect(wrapper.get('select').element.value).toBe('niet_verstuurd')
  })

  it('keeps the filters when switching to the export tab and back (Melding: TAK-0545)', async () => {
    const answer = [200, { data: [listRow], total: 1, page: 1, per_page: 50, open_cents: 12100, stats }] as [number, unknown]
    const calls = stubFetch({ [`GET ${invoicesPath({ status: 'concept' })}`]: answer })
    const instance = await router('/facturen?status=concept')
    const wrapper = mount(FacturenView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    const listCalls = calls.length
    const tab = (label: string) => wrapper.findAll('a').find((link) => link.text() === label)
    await tab('Export boekhouding')?.trigger('click')
    await flushPromises()
    expect(instance.currentRoute.value.query).toEqual({ status: 'concept', tab: 'export' })
    await tab('Facturen')?.trigger('click')
    await flushPromises()
    expect(instance.currentRoute.value.fullPath).toBe('/facturen?status=concept')
    expect(calls.length).toBe(listCalls)
  })

  it('takes over the filter of the address when the list is already open', async () => {
    const calls = stubFetch({
      [`GET ${invoicesPath()}`]: [200, { data: [listRow], total: 1, page: 1, per_page: 50, open_cents: 12100, stats }],
      [`GET ${invoicesPath({ status: 'niet_verstuurd' })}`]: [200, { data: [listRow], total: 1, page: 1, per_page: 50, open_cents: 12100, stats }],
    })
    const routes = await router('/facturen')
    const wrapper = mount(FacturenView, { attachTo: document.body, global: { plugins: [routes] } })
    await flushPromises()
    await routes.push('/facturen?status=niet_verstuurd')
    await flushPromises()
    expect(calls).toContain(`GET ${invoicesPath({ status: 'niet_verstuurd' })}`)
    expect(wrapper.get('select').element.value).toBe('niet_verstuurd')
  })

  it('marks the open invoices of the selection as paid on one date and reports what was skipped', async () => {
    const second = '0193a1c2-7d4e-7f00-8a00-0000000a0002'
    const credit = '0193a1c2-7d4e-7f00-8a00-0000000a0003'
    const rows = [listRow, { ...listRow, id: second, number: 'F2026-0002', open_cents: 5000, handed_over_at: '2026-12-02T09:00:00Z' }, { ...listRow, id: credit, number: 'C2026-0001', kind: 'credit', open_cents: 0 }]
    const calls = stubFetch({
      [`GET ${invoicesPath()}`]: [200, { data: rows, total: 3, page: 1, per_page: 50, open_cents: 17100, stats }],
      [`POST /api/invoices/${ID}/paid`]: [200, final],
      [`POST /api/invoices/${second}/paid`]: [409, { message: 'Deze factuur is al betaald.' }],
    })
    const wrapper = mount(FacturenView, { attachTo: document.body, global: { plugins: [await router('/facturen')] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Op papier')
    await wrapper.get('thead input[type="checkbox"]').setValue(true)
    // The invoice on paper is not offered for the bulk mail.
    expect(wrapper.text()).toContain('Versturen per e-mail (2)')
    await wrapper.findAll('button').find((button) => button.text() === 'Betaald op … (2)')?.trigger('click')
    const dialog = wrapper.get('dialog[aria-label="Facturen op betaald zetten"]')
    expect(dialog.text()).toContain('171,00')
    expect(dialog.text()).toContain('worden overgeslagen')
    await dialog.findAll('button').find((button) => button.text() === 'Op betaald zetten')?.trigger('click')
    await flushPromises()
    expect(calls.filter((call) => call.startsWith('POST'))).toEqual([`POST /api/invoices/${ID}/paid`, `POST /api/invoices/${second}/paid`])
    expect(wrapper.text()).toContain('1 factuur op betaald gezet; overgeslagen: F2026-0002:')
  })

  it('records that an invoice was given on paper and pauses its reminders', async () => {
    const calls = stubFetch({
      [`GET /api/invoices/${ID}`]: [200, final],
      [`PUT /api/invoices/${ID}/follow-up`]: [200, { ...final, handed_over_at: '2026-12-02T09:00:00Z', no_reminder_until: '2027-01-15' }],
    })
    const wrapper = mount(FactuurView, { attachTo: document.body, global: { plugins: [await router(`/facturen/${ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('de klant krijgt geen herinneringen')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Vastleggen')
    expect(save?.attributes('disabled')).toBeDefined()
    await wrapper.get('input[name="handed_over"]').setValue(true)
    await flushPromises()
    expect(calls).toContain(`PUT /api/invoices/${ID}/follow-up`)
    expect(wrapper.text()).toContain('Vastgelegd.')
    expect(wrapper.text()).not.toContain('de klant krijgt geen herinneringen')
    expect(wrapper.findAll<HTMLInputElement>('input[type="date"]').map((input) => input.element.value)).toContain('2027-01-15')
  })

  it('marks only the invoices of the downloaded file as exported', async () => {
    const calls = stubFetch({ [`GET ${invoicesPath()}`]: [200, { data: [listRow], total: 1, page: 1, per_page: 50, open_cents: 12100, stats }] })
    const answers = globalThis.fetch
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
      if (input.startsWith('/api/invoices/export?')) return Promise.resolve(new Response('PK', { headers: { 'X-Exported-At': '2026-12-23T10:00:00Z' } }))
      if (input === '/api/invoices/export/mark') {
        bodies.push(JSON.parse(init?.body as string))
        return Promise.resolve(new Response('{"marked":1}'))
      }
      return answers(input, init)
    })
    URL.createObjectURL = () => 'blob:test'
    URL.revokeObjectURL = () => undefined
    const wrapper = mount(FacturenView, { attachTo: document.body, global: { plugins: [await router('/facturen?tab=export')] } })
    await flushPromises()
    const button = (label: string) => wrapper.findAll('button').find((candidate) => candidate.text() === label)
    expect(button('Markeren als geëxporteerd')?.attributes('disabled')).toBeDefined()
    const from = wrapper.findAll('input[type="date"]')[0]
    await from?.setValue('2026-10-01')
    await button('Exporteer naar Excel')?.trigger('click')
    // Another period while the file is on its way: the mark is for the period of the file.
    await from?.setValue('2026-01-01')
    await flushPromises()
    await button('Markeren als geëxporteerd')?.trigger('click')
    await flushPromises()
    expect(bodies).toMatchObject([{ from: '2026-10-01', exported_at: '2026-12-23T10:00:00Z' }])
    expect(calls.length).toBeGreaterThan(0)
  })
})

describe('invoice helpers', () => {
  it('formats dates, tones and drafts', () => {
    expect(invoiceDate('2026-03-01')).toBe('1 mrt 2026')
    expect(statusTone({ status: 'definitief', overdue: true })).toBe('danger')
    expect(statusTone({ status: 'betaald', overdue: false })).toBe('success')
    expect(today(new Date('2026-12-31T23:30:00Z'))).toBe('2027-01-01')
    // @ts-expect-error the fixture has string literals where the schema has enums; enough for this helper
    expect(draftOf(final).lines[0]?.quantity).toBe('1.5')
  })
})
