import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { fakeApi, owner } from '@/__tests__/fake-api'
import { workOrderSchema } from '@/api/workorders'
import { refreshSession, resetSessionForTests } from '@/session'

import ProjectResultatenView from '../ProjectResultatenView.vue'
import WerkorderNacalculatie from '../WerkorderNacalculatie.vue'
import WerkorderView from '../WerkorderView.vue'
import WorkOrderArticleSearch from '../WorkOrderArticleSearch.vue'
import WorkOrderExtrasCard from '../WorkOrderExtrasCard.vue'

/** The money screens of a work order (ADR 0170): Meerwerk, nacalculatie, the source of a new one and the result per project. */
const ID = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const ARTICLE = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const EXTRA = '0193a1c2-7d4e-7f00-8a00-0000000d0001'

const workOrder = {
  id: ID, number: 'WO-2026-0001', status: 'gereed', status_label: 'Gereed', title: 'Reparatie', customer_name: 'Jan Tuin', address: null, customer_id: null,
  quote_id: null, quote_number: null, web_order_id: null, web_order_number: null, assignee_id: null, assignee_name: null, planned_date: null, start_time: null, end_time: null,
  days: 1, summary: '', progress: { steps: 0, done: 0, pct: 0, hours: 0, actual_hours: 0, materials: 0, picked: 0 }, logged: { minutes: 0, materials: 0 }, revision: 1,
  updated_at: null, deleted_at: null, owner_id: null, plan_id: null, plan_title: null, customer: { name: 'Jan Tuin' }, crew: null, instructions: null, site_notes: null, internal_note: null,
  data: {
    steps: [{ id: 's1', phase: 'uitvoering', title: 'Repareren', details: '', hours: 2, actual_hours: null, done: false }],
    materials: [{ id: 'm1', article_id: ARTICLE, code: 'KBI.20.12', description: 'Knie', quantity_hundredths: 400, unit: 'st', picked: false }],
    other_costs: [], report: { notes: '', completed_on: null, signed_by: '' },
  },
  locked: false, work_days: [], hours: [], materials: [], invoices: [], created_at: null,
}

const costs = { materials_cents: 400, labour_cents: 6000, other_cents: 0, total_cents: 6400 }
const line = { key: `a:${ARTICLE}`, kind: 'materiaal', origin: 'opdracht', article_id: ARTICLE, code: 'KBI.20.12', description: 'Knie', unit: 'st', planned_hundredths: 400, actual_hundredths: 400, unit_cost_cents: 100, edited: false, cost_cents: 400 }
const costing = {
  work_order: { id: ID, number: 'WO-2026-0001', title: 'Reparatie' }, status: 'concept', revision: 0, basis: 'b1', finalized_at: null, finalized_by: '', blockers: [],
  lines: [line, { ...line, key: 't:KLEM', article_id: null, code: '', description: 'Klem', actual_hundredths: 100, planned_hundredths: 0, unit_cost_cents: null, cost_cents: null, origin: 'registratie' }],
  planned: costs, cost: { ...costs, complete: false }, invoiced: { amount_cents: 0, count: 0, concepts: 0, numbers: [] },
  revenue_cents: 12000, revenue_source: 'schatting', margin_cents: 5600, margin_bp: 4667, warnings: [],
  returns: [{ article_id: ARTICLE, code: 'KBI.20.12', name: 'Knie', unit: 'st', quantity_hundredths: 200, corrected: true }],
}

const extra = {
  id: EXTRA, kind: 'artikel', status: 'concept', status_label: 'Concept', article_id: ARTICLE, code: 'KBI.20.12', description: 'Knie', unit: 'st', quantity_hundredths: 100,
  created_by_name: 'Installateur', created_at: '2026-12-22T09:00:00Z', submitted_at: null, invoiced: false, to_bill: false, editable: true, article_price_cents: 250, article_amount_cents: 250,
}
const installerBlock = { data: [extra], article_amount_cents: 250, can_edit: true, can_decide: false }
const officeBlock = {
  ...installerBlock, can_decide: true, totals: { articles_cents: 250, hours_cents: 0, total_cents: 250, approved_cents: 0 },
  data: [{ ...extra, status: 'verstuurd', status_label: 'Wacht op goedkeuring', editable: false, unit_price_cents: 250, amount_cents: 250 }],
}

interface Call { method: string; path: string; body: Record<string, unknown> | null }

/** Answers every request from `routes` and keeps what was sent. */
function stub(routes: Record<string, [number, unknown]>): Call[] {
  const calls: Call[] = []
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: string | URL | Request, init?: RequestInit) => {
    const path = (typeof input === 'string' ? input : input instanceof URL ? input.href : input.url).replace(/^https?:\/\/[^/]+/, '')
    const method = init?.method ?? 'GET'
    calls.push({ method, path, body: typeof init?.body === 'string' ? JSON.parse(init.body) as Record<string, unknown> : null })
    const [status, body] = routes[`${method} ${path}`] ?? [404, { message: 'Niet gevonden.' }]
    return Promise.resolve(new Response(status === 204 ? null : JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }))
  })
  return calls
}

async function router(path: string): Promise<Router> {
  const empty = { render: () => null }
  const instance = createRouter({ history: createMemoryHistory(), routes: [
    { path: '/werkorders', name: 'workorders', component: empty }, { path: '/werkorders/:id', name: 'workorder', component: empty },
  ] })
  await instance.push(path)
  return instance
}

const parsed = () => workOrderSchema.parse(workOrder)

describe('money of a work order', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lets the installer send Meerwerk to the office without a rate or decision', async () => {
    const calls = stub({
      [`GET /api/workorders/${ID}/extras`]: [200, installerBlock],
      [`PUT /api/workorders/${ID}/extras/${EXTRA}`]: [200, { ...installerBlock, data: [{ ...extra, quantity_hundredths: 300 }] }],
      [`POST /api/workorders/${ID}/extras/submit`]: [200, { ...installerBlock, data: [{ ...extra, status: 'verstuurd', status_label: 'Wacht op goedkeuring', editable: false }] }],
    })
    const wrapper = mount(WorkOrderExtrasCard, { attachTo: document.body, props: { workOrder: parsed() } })
    await flushPromises()
    expect(wrapper.text()).toContain('Afgesproken in de opdracht (2)')
    expect(wrapper.text()).not.toContain('Goedkeuren')
    expect(wrapper.find('input[aria-label^="Prijs"]').exists()).toBe(false)

    // Leaving the field saves the quantity; the click that follows straight away is not lost.
    await wrapper.get('input[aria-label="Aantal Knie"]').setValue('3')
    await wrapper.findAll('button').find((button) => button.text() === 'Naar kantoor sturen')?.trigger('click')
    await flushPromises()
    expect(calls.map((call) => call.method)).toEqual(['GET', 'PUT', 'POST'])
    expect(calls[1]?.body).toEqual({ quantity_hundredths: 300 })
    expect(wrapper.text()).toContain('Wacht op goedkeuring')
    expect(wrapper.find('input[aria-label="Aantal Knie"]').exists()).toBe(false)
  })

  it('lets the administrator approve the waiting lines with a changed price', async () => {
    const calls = stub({
      [`GET /api/workorders/${ID}/extras`]: [200, officeBlock],
      [`POST /api/workorders/${ID}/extras/decide`]: [200, officeBlock],
    })
    const wrapper = mount(WorkOrderExtrasCard, { attachTo: document.body, props: { workOrder: parsed() } })
    await flushPromises()
    await wrapper.get('input[aria-label="Prijs excl. btw Knie"]').setValue('4,50')
    await wrapper.findAll('button').find((button) => button.text() === 'Goedkeuren, op de factuur')?.trigger('click')
    await flushPromises()
    expect(calls[calls.length - 1]?.body).toEqual({ decision: 'goedkeuren', lines: [{ id: EXTRA, quantity_hundredths: 100, unit_price_cents: 450 }] })
    // Once for the price that was saved on leaving the field, once for the approval.
    expect(calls.map((call) => call.method)).toEqual(['GET', 'POST', 'POST'])
    expect(wrapper.emitted('changed')).toHaveLength(2)
  })

  it('ticks a line the administrator adds after the job, and bills it with the quantity filled in afterwards', async () => {
    const approved = { ...officeBlock.data[0], status: 'goedgekeurd', status_label: 'Goedgekeurd', to_bill: true }
    const changed = { ...officeBlock, data: [{ ...approved, quantity_hundredths: 1000 }] }
    const calls = stub({
      [`GET /api/workorders/${ID}/extras`]: [200, { ...officeBlock, data: [] }],
      [`POST /api/workorders/${ID}/extras`]: [201, { ...officeBlock, data: [approved] }],
      [`POST /api/workorders/${ID}/extras/decide`]: [200, changed],
    })
    const wrapper = mount(WorkOrderExtrasCard, { attachTo: document.body, props: { workOrder: parsed() } })
    await flushPromises()
    wrapper.getComponent(WorkOrderArticleSearch).vm.$emit('pick', { id: ARTICLE, code: 'KBI.20.12', name: 'Knie', unit: 'st', article_price_cents: 250, free: '5' })
    await flushPromises()
    expect(wrapper.text()).toContain('Nog niet op de factuur')
    await wrapper.get('input[aria-label="Aantal Knie"]').setValue('10')
    await flushPromises()
    expect(wrapper.get<HTMLInputElement>('input[type="checkbox"]').element.checked).toBe(true)
    await wrapper.findAll('button').find((button) => button.text() === 'Goedkeuren, op de factuur')?.trigger('click')
    await flushPromises()
    expect(calls[calls.length - 1]?.body).toEqual({ decision: 'goedkeuren', lines: [{ id: EXTRA, quantity_hundredths: 1000, unit_price_cents: 250 }] })
  })

  it('keeps a line unticked, and what was typed elsewhere, when another line is saved', async () => {
    const other = '0193a1c2-7d4e-7f00-8a00-0000000d0002'
    const first = officeBlock.data[0]
    const block = { ...officeBlock, data: [first, { ...first, id: other, description: 'Klem' }] }
    const calls = stub({
      [`GET /api/workorders/${ID}/extras`]: [200, block],
      [`POST /api/workorders/${ID}/extras/decide`]: [200, { ...block, data: [{ ...first, unit_price_cents: 450 }, block.data[1]] }],
    })
    const wrapper = mount(WorkOrderExtrasCard, { attachTo: document.body, props: { workOrder: parsed() } })
    await flushPromises()
    await wrapper.findAll('input[type="checkbox"]')[1]?.setValue(false)
    await wrapper.get('input[aria-label="Prijs excl. btw Knie"]').setValue('4,50')
    const typing = wrapper.get<HTMLInputElement>('input[aria-label="Aantal Klem"]')
    typing.element.value = '7'
    await typing.trigger('input')
    await flushPromises()
    expect(typing.element.value).toBe('7')
    await wrapper.findAll('button').find((button) => button.text() === 'Goedkeuren, op de factuur')?.trigger('click')
    await flushPromises()
    expect(calls[calls.length - 1]?.body).toEqual({ decision: 'goedkeuren', lines: [{ id: EXTRA, quantity_hundredths: 100, unit_price_cents: 450 }] })
  })

  it('shows the figures of the server while typing and makes the nacalculatie final with what was typed', async () => {
    const calls = stub({
      [`GET /api/workorders/${ID}/costing`]: [200, costing],
      [`POST /api/workorders/${ID}/costing/preview`]: [200, { ...costing, margin_cents: 5500, margin_bp: 4583 }],
      [`POST /api/workorders/${ID}/costing/finalize`]: [200, { ...costing, status: 'definitief', returns: [], revision: 1, finalized_by: 'Eigenaar', finalized_at: '2026-12-22T10:00:00Z' }],
    })
    const wrapper = mount(WerkorderNacalculatie, { attachTo: document.body, props: { workOrderId: ID, version: '1' } })
    await flushPromises()
    expect(wrapper.text()).toContain('Concept')
    expect(wrapper.findAll('.wo-costing__more').map((cell) => cell.text())).toEqual(['+1'])

    vi.useFakeTimers()
    await wrapper.get('input[aria-label="Werkelijk Knie"]').setValue('5')
    await vi.advanceTimersByTimeAsync(400)
    vi.useRealTimers()
    await flushPromises()
    expect(wrapper.text()).toContain('45,8%')

    // Corrected by hand before: nothing goes back to stock unless the administrator ticks it.
    expect(wrapper.text()).toContain('KBI.20.12 Knie: 2 st terug op voorraad (daarna is al een correctie of telling geboekt)')
    expect(wrapper.get<HTMLInputElement>('input[type="checkbox"]').element.checked).toBe(false)
    await wrapper.findAll('button').find((button) => button.text() === 'Definitief maken')?.trigger('click')
    await flushPromises()
    expect(calls[calls.length - 1]?.body).toMatchObject({ revision: 0, basis: 'b1', returns: [{ article_id: ARTICLE, book: false }], lines: [{ key: `a:${ARTICLE}`, actual_hundredths: 500 }, { key: 't:KLEM', actual_hundredths: 100, unit_cost_cents: null }] })
    expect(wrapper.text()).toContain('Definitief gemaakt door Eigenaar')
    expect(wrapper.emitted('finalized')).toHaveLength(1)
  })

  it('refuses to go on with lines of an outdated screen', async () => {
    stub({
      [`GET /api/workorders/${ID}/costing`]: [200, costing],
      [`POST /api/workorders/${ID}/costing/preview`]: [409, { message: 'De nacalculatie is intussen gewijzigd. Laad hem opnieuw.', code: 'costing_changed' }],
    })
    const wrapper = mount(WerkorderNacalculatie, { attachTo: document.body, props: { workOrderId: ID, version: '1' } })
    await flushPromises()
    vi.useFakeTimers()
    await wrapper.get('input[aria-label="Werkelijk Knie"]').setValue('5')
    await vi.advanceTimersByTimeAsync(400)
    vi.useRealTimers()
    await flushPromises()
    expect(wrapper.text()).toContain('Opnieuw laden')
    expect(wrapper.findAll('button').find((button) => button.text() === 'Definitief maken')?.attributes('disabled')).toBeDefined()
  })

  it('offers to reload when saving finds a newer nacalculatie', async () => {
    stub({
      [`GET /api/workorders/${ID}/costing`]: [200, costing],
      [`POST /api/workorders/${ID}/costing/finalize`]: [409, { message: 'De nacalculatie is intussen gewijzigd. Laad hem opnieuw.', code: 'costing_changed' }],
    })
    const wrapper = mount(WerkorderNacalculatie, { attachTo: document.body, props: { workOrderId: ID, version: '1' } })
    await flushPromises()
    expect(wrapper.text()).not.toContain('Opnieuw laden')
    await wrapper.findAll('button').find((button) => button.text() === 'Definitief maken')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Opnieuw laden')
  })

  it('makes a work order from an order with one click, or an empty one with a title', async () => {
    const calls = stub({
      'GET /api/workorder-staff': [200, { data: [] }],
      'GET /api/workorder-sources/quotes?q=': [200, { data: [] }],
      'GET /api/workorder-sources/orders?q=': [200, { data: [{ id: EXTRA, number: 'VO-2026-0007', title: '3 artikelen', customer_name: 'Jan Tuin', date: '2026-12-20' }] }],
      'POST /api/workorders': [201, workOrder],
    })
    const instance = await router('/werkorders/nieuw')
    const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Geen geaccordeerde offerte zonder werkorder gevonden.')
    expect(wrapper.text()).not.toContain('Klant en adres')
    await wrapper.get('input[value="empty"]').setValue(true)
    await flushPromises()
    expect(wrapper.text()).toContain('Titel')
    expect(wrapper.text()).toContain('Klant en adres')
    await wrapper.get('input[value="orders"]').setValue(true)
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text().includes('VO-2026-0007'))?.trigger('click')
    await flushPromises()
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ order_id: EXTRA })
    expect(instance.currentRoute.value.params.id).toBe(ID)
  })

  it('groups the result per project with a subtotal and a total', async () => {
    const totals = { revenue_cents: 12000, cost_cents: 6400, materials_cents: 400, labour_cents: 6000, other_cents: 0, planned_cost_cents: 6400, margin_cents: 5600, margin_bp: 4667, own_hours_hundredths: 4800, margin_per_own_hour_cents: 3125 }
    const row = { ...totals, id: ID, number: 'WO-2026-0001', title: 'Reparatie', customer_name: 'Jan Tuin', completed_on: '2026-12-20', status: 'definitief', complete: true, revenue_source: 'offerte' }
    const second = { ...row, id: EXTRA, number: 'WO-2026-0002', own_hours_hundredths: 0, margin_per_own_hour_cents: null }
    let chosen: { id: string; name: string } | null = null
    const calls = stub({})
    vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
      calls.push({ method: init?.method ?? 'GET', path: input, body: typeof init?.body === 'string' ? JSON.parse(init.body) as Record<string, unknown> : null })
      if (input === '/api/workorder-staff') return Promise.resolve(new Response(JSON.stringify({ data: [{ id: owner.id, name: 'Eigenaar' }] })))
      if (init?.method === 'PUT') {
        chosen = { id: owner.id, name: 'Eigenaar' }
        return Promise.resolve(new Response(JSON.stringify({ owner: chosen })))
      }
      return Promise.resolve(new Response(JSON.stringify({ groups: [{ key: 'offerte:1', label: 'Offerte O-1', customer_name: 'Jan Tuin', rows: [row, second], totals }], totals, count: 2, truncated: false, owner: chosen }), { headers: { 'Content-Type': 'application/json' } }))
    })
    const wrapper = mount(ProjectResultatenView, { attachTo: document.body, global: { plugins: [await router('/werkorders')] } })
    await flushPromises()
    expect(wrapper.findAll('tbody tr')).toHaveLength(4)
    expect(wrapper.text()).toContain('Subtotaal Offerte O-1')
    expect(wrapper.get('tbody a').attributes('href')).toBe(`/werkorders/${ID}`)
    expect(calls[0]?.path).toContain('from=')

    // Margin per own hour (Melding: TAK-0403): a dash without own hours, and choosing the owner reads the report again.
    const lastCells = () => wrapper.findAll('tbody tr').map((line) => line.get('td:last-child').text().replace(/\s+/g, ' '))
    expect(lastCells()[0]).toContain('31,25')
    expect(lastCells()[0]).toContain('48 uur')
    expect(lastCells()[1]).toBe('–')
    expect(lastCells()[3]).toContain('31,25')
    expect(wrapper.text()).toContain('Kies bij "Eigen uren van" wie de eigenaar is')
    await wrapper.findAll('select')[2]?.setValue(owner.id)
    await flushPromises()
    expect(calls.find((call) => call.method === 'PUT')).toMatchObject({ path: '/api/workorders-results/owner', body: { user_id: owner.id } })
    expect(calls.filter((call) => call.path.startsWith('/api/workorders-results?'))).toHaveLength(2)
    expect(wrapper.text()).toContain('per uur van Eigenaar')
  })

  it('refuses to save a plan with a number it cannot read, and reads "1.250" as a thousand', async () => {
    const step = { id: 's1', phase: 'uitvoering', title: 'Graven', details: '', hours: 3, actual_hours: null, done: false }
    const material = { id: 'm1', article_id: null, code: 'KBI', description: 'Zand', quantity_hundredths: 400, unit: 'kg', picked: false }
    const open = { ...workOrder, status: 'gepland', status_label: 'Gepland', data: { ...workOrder.data, steps: [step], materials: [material] } }
    const calls = stub({
      [`GET /api/workorders/${ID}`]: [200, open],
      'GET /api/workorder-staff': [200, { data: [] }],
      [`PUT /api/workorders/${ID}`]: [200, { ...open, revision: 2 }],
    })
    const puts = () => calls.filter((call) => call.method === 'PUT')
    const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [await router(`/werkorders/${ID}`)] } })
    await flushPromises()
    const save = wrapper.findAll('button').find((button) => button.text() === 'Opslaan')
    await wrapper.get('input[aria-label="Geplande uren"]').setValue('drie')
    await save?.trigger('click')
    await flushPromises()
    expect(puts()).toHaveLength(0)
    expect(wrapper.text()).toContain('Geen geldig getal')

    // The "0" of "0,5" stays in the field while typing.
    const planned = wrapper.get<HTMLInputElement>('input[aria-label="Geplande uren"]')
    await planned.setValue('0')
    expect(planned.element.value).toBe('0')
    await planned.setValue('2,5')
    await wrapper.get('input[aria-label="Aantal"]').setValue('1.250')
    await save?.trigger('click')
    await flushPromises()
    expect(puts()[0]?.body).toMatchObject({ data: { steps: [{ hours: 2.5 }], materials: [{ quantity_hundredths: 125000 }] } })
  })
})
