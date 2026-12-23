import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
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
  credit_of_number: null,
  credits: [],
  lines: [
    {
      id: '0193a1c2-7d4e-7f00-8a00-0000000a0101', article_id: null, code: null, description: 'Sproeier', quantity: '1.5', unit: 'st',
      unit_price_cents: 6667, amount_cents: 10000, vat_rate: 21, revenue_group: 'producten', revenue_group_label: 'Producten', is_deposit: false,
    },
  ],
}
const listRow = { ...final, reminder: null, visma: null }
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
    vi.useFakeTimers()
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
    expect(calls).toContain(`PUT /api/invoices/${ID}`)
    expect(calls).toContain(`POST /api/invoices/${ID}/finalize`)
    expect(wrapper.text()).toContain('Factuur F2026-0001 is definitief.')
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
        prefix: 'F', payment_days: 14, payment_text: '', footer: '', auto_send: false, mail_subject: 'Factuur', mail_text: 'Beste',
        web_orders: true, web_orders_finalize: true, supplement_pay_link_from_cents: null, web_credit_on_approval: false, debtor_start: 1000, draft_on_done: true, categories: { 'producten:21': { name: 'Omzet', account: '8000' } },
      },
      profile: { company_name: 'AquaTech Service' },
      groups: { producten: 'Producten', arbeid: 'Arbeid', overig: 'Overig' },
      vat_rates: [21, 9, 0],
    }
    const step = (key: string, title: string, days: number, enabled: boolean) => ({ key, title, enabled, days, subject: `${title} {nummer}`, text: 'Beste {klant}' })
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
