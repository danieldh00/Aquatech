import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { formatHundredths, parseHundredths, spanMinutes, workOrdersPath } from '@/api/workorders'
import { refreshSession, resetSessionForTests } from '@/session'

import UrenstaatView from '../UrenstaatView.vue'
import WerkordersView from '../WerkordersView.vue'
import WerkorderView from '../WerkorderView.vue'

const ID = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const HOUR = '0193a1c2-7d4e-7f00-8a00-0000000b0101'

const item = {
  id: ID,
  number: 'WO-2026-0001',
  status: 'gepland',
  status_label: 'Gepland',
  title: 'Aanleg achtertuin',
  customer_name: 'Jan Tuin',
  address: 'Dorpsstraat 1, Nunspeet',
  customer_id: null,
  quote_id: null,
  quote_number: null,
  assignee_id: null,
  assignee_name: null,
  planned_date: '2026-12-14',
  start_time: '08:00',
  end_time: null,
  days: 1,
  summary: '',
  progress: { steps: 2, done: 1, pct: 50, hours: 6, actual_hours: 0, materials: 1, picked: 0 },
  logged: { minutes: 90, materials: 0 },
  revision: 3,
  updated_at: '2026-12-12T09:00:00Z',
  deleted_at: null,
}

const detail = {
  ...item,
  owner_id: null,
  plan_id: null,
  plan_title: null,
  customer: { name: 'Jan Tuin', address: 'Dorpsstraat 1, Nunspeet', phone: null },
  crew: null,
  instructions: 'Eerst de sleuven.',
  site_notes: null,
  internal_note: null,
  data: {
    steps: [
      { id: 's1', phase: 'uitvoering', title: 'Sleuven graven', details: '', hours: 4, actual_hours: null, done: true },
      { id: 's2', phase: 'uitvoering', title: 'Leidingen leggen', details: '', hours: 2, actual_hours: null, done: false },
    ],
    materials: [{ id: 'm1', article_id: null, code: 'KBI.20.12', description: 'Koppeling', quantity_hundredths: 400, unit: 'st', picked: false }],
    report: { notes: '', completed_on: null, signed_by: '' },
  },
  locked: false,
  work_days: ['2026-12-14'],
  hours: [{ id: HOUR, user_id: owner.id, user_name: 'Eigenaar', work_date: '2026-12-12', start_time: '08:00', end_time: '09:30', break_minutes: 0, minutes: 90, kind: 'werk', step_id: '', note: '', editable: true }],
  materials: [],
  invoices: [],
  created_at: '2026-12-10T09:00:00Z',
}

async function router(path: string): Promise<Router> {
  const empty = { render: () => null }
  const instance = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: empty },
      { path: '/werkorders', name: 'workorders', component: empty },
      { path: '/werkorders/urenstaat', name: 'timesheet', component: empty },
      { path: '/werkorders/:id', name: 'workorder', component: empty },
      { path: '/facturen/:id', name: 'invoice', component: empty },
    ],
  })
  await instance.push(path)
  await instance.isReady()
  return instance
}

describe('Werkorders', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('reads and writes quantities and spans without floating point', () => {
    expect(parseHundredths('2,5')).toBe(250)
    expect(parseHundredths('3')).toBe(300)
    expect(parseHundredths('1,234')).toBeNull()
    expect(formatHundredths(250)).toBe('2,5')
    expect(spanMinutes('08:00', '12:30', 30)).toBe(240)
    expect(spanMinutes('12:00', '08:00', 0)).toBeNull()
  })

  it('lists open work orders with a link, status and progress', async () => {
    stubFetch({ [`GET ${workOrdersPath({ status: 'open_all' })}`]: [200, { data: [item], total: 1, counts: { open: 0, gepland: 2, bezig: 1, gereed: 3, geannuleerd: 0, soon: 1, unlinked: 1 }, page: 1, per_page: 50 }] })
    const wrapper = mount(WerkordersView, { attachTo: document.body, global: { plugins: [await router('/werkorders')] } })
    await flushPromises()
    expect(wrapper.find('.wo-tiles').text()).toContain('de komende 7 dagen')
    expect(wrapper.text()).toContain('Alleen zonder klantrecord (1)')
    const row = wrapper.get('tbody tr')
    expect(row.get('a').attributes('href')).toBe(`/werkorders/${ID}`)
    expect(row.text()).toContain('Gepland')
    expect(row.text()).toContain('1/2 stappen')
    expect(row.text()).toContain('1,5 u geboekt')
  })

  it('ticks a step with the revision it started from', async () => {
    const calls = stubFetch({
      [`GET /api/workorders/${ID}`]: [200, detail],
      'GET /api/workorder-staff': [200, { data: [] }],
      [`PUT /api/workorders/${ID}`]: [200, { ...detail, revision: 4 }],
    })
    const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [await router(`/werkorders/${ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('WO-2026-0001')
    const boxes = wrapper.findAll('input[type="checkbox"]')
    await boxes[1]?.setValue(true)
    await flushPromises()
    expect(calls).toContain(`PUT /api/workorders/${ID}`)
  })

  it('asks before leaving with typed instructions, and not after ticking a step', async () => {
    stubFetch({
      [`GET /api/workorders/${ID}`]: [200, detail],
      'GET /api/workorder-staff': [200, { data: [] }],
      [`PUT /api/workorders/${ID}`]: [200, { ...detail, revision: 4 }],
    })
    const instance = await router(`/werkorders/${ID}`)
    const first = mount(WerkorderView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    await first.findAll('input[type="checkbox"]')[1]?.setValue(true)
    await flushPromises()
    await instance.push('/werkorders')
    expect(instance.currentRoute.value.path).toBe('/werkorders')
    first.unmount()

    await instance.push(`/werkorders/${ID}`)
    const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [instance] } })
    await flushPromises()
    await wrapper.find('textarea').setValue('Eerst de put zoeken')
    void instance.push('/werkorders')
    await flushPromises()
    expect(instance.currentRoute.value.path).toBe(`/werkorders/${ID}`)
    await wrapper.findAll('button').find((button) => button.text() === 'Verlaten zonder opslaan')?.trigger('click')
    await flushPromises()
    expect(instance.currentRoute.value.path).toBe('/werkorders')
    wrapper.unmount()
  })

  it('books hours and shows a conflict with a reload button', async () => {
    const calls = stubFetch({
      [`GET /api/workorders/${ID}`]: [200, detail],
      'GET /api/workorder-staff': [200, { data: [] }],
      [`POST /api/workorders/${ID}/hours`]: [201, detail.hours[0]],
      [`PUT /api/workorders/${ID}`]: [409, { message: 'Deze werkorder is intussen door iemand anders gewijzigd.', code: 'conflict' }],
    })
    const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [await router(`/werkorders/${ID}`)] } })
    await flushPromises()
    const field = (label: string) => {
      const found = wrapper.findAll('label').find((candidate) => candidate.text() === label)
      return wrapper.get(`[id="${found?.attributes('for') ?? ''}"]`)
    }
    const book = async (): Promise<unknown> => {
      await wrapper.findAll('button').find((button) => button.text() === 'Uren boeken')?.trigger('click')
      await flushPromises()
      return calls.sent(`POST /api/workorders/${ID}/hours`)
    }
    await field('Datum').setValue('2026-12-14')
    await field('Of aantal uren').setValue('2,5')
    expect(await book()).toMatchObject({ work_date: '2026-12-14', minutes: 150, kind: 'werk' })
    await field('Van').setValue('08:00')
    await field('Tot').setValue('12:30')
    await field('Pauze (minuten)').setValue('30')
    await field('Soort').setValue('reistijd')
    expect(await book()).toMatchObject({ start_time: '08:00', end_time: '12:30', break_minutes: 30, kind: 'reistijd' })
    await wrapper.get('textarea[aria-label="Werkinstructies"]').setValue('Eerst de put zoeken')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('intussen door iemand anders gewijzigd')
    expect(wrapper.findAll('button').some((button) => button.text() === 'Opnieuw laden')).toBe(true)
  })

  it('keeps the revision of the form after booking hours, so a colleague\'s change gives a conflict', async () => {
    document.cookie = 'XSRF-TOKEN=test'
    let reads = 0
    let savedRevision: unknown = null
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
      const key = `${init?.method ?? 'GET'} ${url}`
      if (key === `GET /api/workorders/${ID}`) {
        reads += 1
        return Promise.resolve(new Response(JSON.stringify({ ...detail, revision: reads === 1 ? 3 : 4 }), { status: 200 }))
      }
      if (key === `POST /api/workorders/${ID}/hours`) return Promise.resolve(new Response(JSON.stringify(detail.hours[0]), { status: 201 }))
      if (key === `PUT /api/workorders/${ID}`) {
        savedRevision = (JSON.parse(init?.body as string) as { revision: number }).revision
        return Promise.resolve(new Response(JSON.stringify({ ...detail, revision: 5 }), { status: 200 }))
      }
      if (key === 'GET /api/workorder-staff') return Promise.resolve(new Response(JSON.stringify({ data: [] }), { status: 200 }))
      return Promise.resolve(new Response(JSON.stringify({ message: 'Not found' }), { status: 404 }))
    })
    const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [await router(`/werkorders/${ID}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Uren boeken')?.trigger('click')
    await flushPromises()
    expect(reads).toBe(2)
    await wrapper.get('textarea[aria-label="Werkinstructies"]').setValue('Eerst de put zoeken')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(savedRevision).toBe(3)
  })

  it('changes a booked hours line with PUT instead of adding a new one', async () => {
    document.cookie = 'XSRF-TOKEN=test'
    const calls: string[] = []
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
      const key = `${init?.method ?? 'GET'} ${url}`
      calls.push(key)
      if (key === `GET /api/workorders/${ID}`) return Promise.resolve(new Response(JSON.stringify(detail), { status: 200 }))
      if (key === `PUT /api/workorders/${ID}/hours/${detail.hours[0]?.id ?? ''}`) return Promise.resolve(new Response(JSON.stringify(detail.hours[0]), { status: 200 }))
      if (key === 'GET /api/workorder-staff') return Promise.resolve(new Response(JSON.stringify({ data: [] }), { status: 200 }))
      return Promise.resolve(new Response(JSON.stringify({ message: 'Not found' }), { status: 404 }))
    })
    const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [await router(`/werkorders/${ID}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Wijzigen')?.trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Wijziging opslaan')?.trigger('click')
    await flushPromises()
    expect(calls.some((call) => call.startsWith('PUT') && call.includes('/hours/'))).toBe(true)
    expect(calls.some((call) => call === `POST /api/workorders/${ID}/hours`)).toBe(false)
  })

  it('takes over the zones from the plan again through the menu', async () => {
    document.cookie = 'XSRF-TOKEN=test'
    const calls: string[] = []
    const withPlan = { ...detail, plan_id: '0193a1c2-7d4e-7f00-8a00-0000000c0001', plan_title: 'Tuin' }
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
      const key = `${init?.method ?? 'GET'} ${url}`
      calls.push(key)
      if (key === `GET /api/workorders/${ID}`) return Promise.resolve(new Response(JSON.stringify(withPlan), { status: 200 }))
      if (key === `POST /api/workorders/${ID}/rezones`) return Promise.resolve(new Response(JSON.stringify({ ...withPlan, warnings: ['Druk is krap.'] }), { status: 200 }))
      if (key === 'GET /api/workorder-staff') return Promise.resolve(new Response(JSON.stringify({ data: [] }), { status: 200 }))
      return Promise.resolve(new Response(JSON.stringify({ message: 'Not found' }), { status: 404 }))
    })
    const wrapper = mount(WerkorderView, { attachTo: document.body, global: { plugins: [await router(`/werkorders/${ID}`)] } })
    await flushPromises()
    await wrapper.find('button[aria-label="Meer acties"]').trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'Zones en afstelling opnieuw uit het plan')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/workorders/${ID}/rezones`)
    expect(wrapper.text()).toContain('Druk is krap.')
  })

  it('shows the timesheet per employee', async () => {
    stubFetch({
      'GET /api/workorder-staff': [200, { data: [{ id: owner.id, name: 'Eigenaar' }] }],
    })
    vi.stubGlobal('fetch', (() => {
      const original = globalThis.fetch
      return (input: RequestInfo | URL, init?: RequestInit) => {
        const url = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url
        if (url.includes('/api/worklog?')) {
          return Promise.resolve(new Response(JSON.stringify({
            from: '2026-12-01', to: '2026-12-12', hours: 1.5, hour_lines: 1, material_lines: 0, truncated: false,
            sheets: [{ name: 'Per medewerker', header: ['Medewerker', 'Uren'], rows: [['Eigenaar', 1.5]] }],
          }), { status: 200, headers: { 'Content-Type': 'application/json' } }))
        }
        return original(input, init)
      }
    })())
    const wrapper = mount(UrenstaatView, { attachTo: document.body, global: { plugins: [await router('/werkorders/urenstaat')] } })
    await flushPromises()
    expect(wrapper.text()).toContain('1,5 uur in 1 regels')
    expect(wrapper.get('tbody tr').text()).toContain('Eigenaar')
  })
})
