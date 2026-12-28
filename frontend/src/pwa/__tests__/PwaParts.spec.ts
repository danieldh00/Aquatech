import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, routeFetcher, type Routes } from '@/__tests__/fake-api'
import { serve } from '@/__tests__/json-server'
import { workOrderItem } from '@/__tests__/work-order-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import { pwaActions } from '../in-pwa'
import { pwaRoutes } from '../router'
import PwaInvoiceView from '../views/PwaInvoiceView.vue'
import PwaInvoicesView from '../views/PwaInvoicesView.vue'
import PwaNotesView from '../views/PwaNotesView.vue'
import PwaPlanningView from '../views/PwaPlanningView.vue'

const noteId = '0193a1c2-7d4e-7f00-8a00-0000000000e1'
const orderId = '0193a1c2-7d4e-7f00-8a00-0000000000f1'

async function signIn(rights: string[], routes: Routes, modules: Record<string, boolean> = {}) {
  resetSessionForTests()
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights.filter((right) => !right.startsWith('mobiel.')), ...rights], modules }] }))
  const calls: string[] = []
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', routeFetcher(routes, calls))
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push('/')
  await router.isReady()
  return { router, calls }
}

/** A fetch that answers `body` for every address starting with `prefix` (the lists carry a query string). */
function answer(prefix: string, body: unknown): typeof fetch {
  return (input) => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url
    return Promise.resolve(new Response(JSON.stringify(url.startsWith(prefix) ? body : {}), { status: 200 }))
  }
}

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('PwaNotesView', () => {
  it('asks nothing without the right for the app', async () => {
    const { router, calls } = await signIn([], {})
    const wrapper = mount(PwaNotesView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('geen toegang')
    expect(calls).toEqual([])
  })

  it('lists open tasks and ticks one off', async () => {
    const note = { id: noteId, kind: 'taak', body: 'Klep bestellen', due_on: null, done_at: null, has_photo: false, created_at: '2026-12-16T20:00:00Z' }
    const { router, calls } = await signIn(['mobiel.app'], {
      'GET /api/notes': [200, { open: [note], done: [] }],
      [`PATCH /api/notes/${noteId}`]: [200, { ...note, done_at: '2026-12-16T21:00:00Z' }],
    })
    const wrapper = mount(PwaNotesView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Klep bestellen')
    await wrapper.find('li input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect(calls).toContain(`PATCH /api/notes/${noteId}`)
  })
})

describe('PwaPlanningView', () => {
  it('shows the day; a planner may move a work order and sees In te plannen', async () => {
    const item = {
      id: orderId, number: 'WO-2026-0012', status: 'gepland', status_label: 'Gepland', title: 'Aanleg beregening', customer_name: 'Jansen', address: 'Dorpsstraat 1, Nunspeet',
      customer_id: null, quote_id: null, quote_number: null, assignee_id: null, assignee_name: 'Piet', planned_date: '2026-12-16', start_time: '08:00', end_time: '12:00', days: 1,
      summary: '', progress: { steps: 0, done: 0, pct: 0, hours: 0, actual_hours: 0, materials: 0, picked: 0 }, logged: { minutes: 0, materials: 0 }, revision: 1, updated_at: null, deleted_at: null,
    }
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-12-16T09:00:00Z'))
    const page = { data: [item], total: 1, page: 1, per_page: 500 }
    const { router } = await signIn(['mobiel.app', 'mobiel.planning'], { 'GET /api/workorders': [200, page] })
    vi.stubGlobal('fetch', answer('/api/workorders', page))
    const wrapper = mount(PwaPlanningView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('08:00–12:00 · Jansen')
    expect(wrapper.text()).toContain('Piet')
    expect(wrapper.text()).toContain('Verzetten')
    expect(wrapper.text()).toContain('In te plannen')
    vi.useRealTimers()
  })
})

describe('PwaPlanningView with work of earlier days', () => {
  it('shows an earlier work order only while it still runs', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-12-16T09:00:00Z'))
    const { router } = await signIn(['mobiel.app', 'mobiel.planning'], {})
    // The API gives everything that started in the 30 days before, because it may take several days.
    serve({ 'GET /api/workorders': (call) => ({
      data: call.path.includes('from=') ? [
        workOrderItem({ customer_name: 'Klant van gisteren', planned_date: '2026-12-15', days: 1 }),
        workOrderItem({ id: noteId, customer_name: 'Klant van drie dagen', planned_date: '2026-12-15', days: 3 }),
      ] : [], total: 2, page: 1, per_page: 500,
    }) })
    const wrapper = mount(PwaPlanningView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Klant van drie dagen')
    expect(wrapper.text()).not.toContain('Klant van gisteren')
    vi.useRealTimers()
  })
})

describe('PwaPlanningView after quick browsing', () => {
  it('ignores the slow answer of a day the user already left (Melding: TAK-0393)', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-12-14T09:00:00Z'))
    const { router } = await signIn(['mobiel.app', 'mobiel.planning'], {})
    const answers: (() => void)[] = []
    serve({ 'GET /api/workorders': (call) => {
      const from = /from=([\d-]+)/.exec(call.path)?.[1] ?? ''
      const body = { data: from === '' ? [] : [workOrderItem({ customer_name: `Klant ${from}`, planned_date: from })], total: 1, page: 1, per_page: 500 }
      return from === '' || from === '2026-12-14' ? body : new Promise((resolve) => { answers.push(() => { resolve(body) }) })
    } })
    const wrapper = mount(PwaPlanningView, { global: { plugins: [router] } })
    await flushPromises()
    const next = () => { pwaActions.value.find((action) => action.label === 'Volgende')?.run?.() }
    next()
    await flushPromises()
    next()
    await flushPromises()
    expect(answers).toHaveLength(2)
    answers[1]?.()
    await flushPromises()
    answers[0]?.()
    await flushPromises()
    expect(wrapper.text()).toContain('Klant 2026-12-16')
    expect(wrapper.text()).not.toContain('Klant 2026-12-15')
    vi.useRealTimers()
  })
})

describe('PwaInvoicesView', () => {
  it('lists the open invoices with the total of the API, overdue marked', async () => {
    const row = {
      id: orderId, number: 'F2026-0101', status: 'definitief', status_label: 'Definitief', kind: 'factuur', kind_label: 'Factuur', credit_of_id: null, customer_id: null, debtor_id: null,
      source: '', invoice_date: '2026-11-01', due_date: '2026-11-15', customer_name: 'Jansen', reference: null, excl_cents: 10000, vat_cents: 2100, total_cents: 12100, overdue: true,
      paid_at: null, credited_at: null, sent_at: null, handed_over_at: null, open_cents: 12100, exported_at: null, created_at: null, send_error: null, reminder: null, visma: null,
    }
    const stats = { open_cents: 12100, open_count: 1, overdue_cents: 12100, overdue_count: 1, month_excl_cents: 0, draft_count: 0 }
    const page = { data: [row], total: 1, page: 1, per_page: 300, open_cents: 12100, stats }
    const { router } = await signIn(['mobiel.app', 'mobiel.facturen'], {})
    vi.stubGlobal('fetch', answer('/api/invoices', page))
    const wrapper = mount(PwaInvoicesView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('F2026-0101')
    expect(wrapper.text()).toContain('Te laat')
    expect(wrapper.text()).toContain('121,00')
    expect(wrapper.get('a').attributes('href')).toBe(`/facturen/${orderId}`)
  })
})

describe('PwaInvoiceView', () => {
  it('shows customer, lines and totals of one invoice', async () => {
    const invoice = {
      id: orderId, number: 'F2026-0101', status: 'definitief', status_label: 'Definitief', kind: 'factuur', kind_label: 'Factuur', credit_of_id: null, customer_id: null, debtor_id: null,
      source: '', invoice_date: '2026-11-01', due_date: '2026-11-15', customer_name: 'Jansen', reference: null, excl_cents: 10000, vat_cents: 2100, total_cents: 12100, overdue: false,
      paid_at: null, credited_at: null, sent_at: null, handed_over_at: null, no_reminder_until: null, exported_at: null, created_at: null, payment_days: 14, language: 'nl', customer: {}, intro: null, notes: null, prices_incl: false,
      vat_reverse_charge: false, discount_type: null, discount_bp: 0, discount_cents: 0, discount_note: null, subtotal_cents: 10000, discount_total_cents: 0, vat: [], paid_via: null,
      sent_to: null, send_error: null, credit_of_number: null, credits: [],
      lines: [{ id: noteId, article_id: null, code: null, description: 'Sproeier', quantity: '2', unit: 'st', unit_price_cents: 5000, amount_cents: 10000, vat_rate: 21, revenue_group: 'producten', revenue_group_label: 'Producten', is_deposit: false }],
    }
    const { router } = await signIn(['mobiel.app', 'mobiel.facturen'], {})
    vi.stubGlobal('fetch', answer('/api/invoices/', invoice))
    const wrapper = mount(PwaInvoiceView, { props: { id: orderId }, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('F2026-0101')
    expect(wrapper.text()).toContain('Jansen')
    expect(wrapper.text()).toContain('Sproeier')
    expect(wrapper.text()).toContain('121,00')
  })
})
