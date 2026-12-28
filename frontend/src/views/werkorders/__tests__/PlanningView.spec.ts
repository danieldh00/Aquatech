import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn } from '@/__tests__/fake-api'
import { serve } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderItem } from '@/__tests__/work-order-fixtures'

import PlanningView from '../PlanningView.vue'

const STAFF = '0193a1c2-7d4e-7f00-8a00-0000000d0001'

/** The planning after quick browsing and the row "Geen tijd" (Melding: TAK-0390). */
async function mountPlanning() {
  const empty = { render: () => null }
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: empty }, { path: '/werkorders', name: 'workorders', component: empty }, { path: '/werkorders/:id', name: 'workorder', component: empty }] })
  const wrapper = mount(PlanningView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

const page = (items: unknown[]) => ({ data: items, total: items.length, page: 1, per_page: 500 })

describe('Planning', () => {
  beforeEach(async () => {
    localStorage.clear()
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-12-14T09:00:00Z'))
    await signIn()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('ignores the slow answer of a week the user already left', async () => {
    const answers: (() => void)[] = []
    serve({
      'GET /api/workorder-staff': () => ({ data: [] }),
      'GET /api/workorders': (call) => {
        if (call.path.includes('unplanned')) return page([])
        const from = /from=([\d-]+)/.exec(call.path)?.[1] ?? ''
        const number = `WO-${from}`
        const body = page([workOrderItem({ number, planned_date: from })])
        return from === '2026-12-14' ? body : new Promise((resolve) => { answers.push(() => { resolve(body) }) })
      },
    })
    const wrapper = await mountPlanning()
    const next = wrapper.findAll('button').find((button) => /volgende/i.test(button.attributes('aria-label') ?? button.text()))
    await next?.trigger('click')
    await next?.trigger('click')
    expect(answers).toHaveLength(2)
    answers[1]?.()
    await flushPromises()
    answers[0]?.()
    await flushPromises()
    expect(wrapper.text()).toContain('WO-2026-12-28')
    expect(wrapper.text()).not.toContain('WO-2026-12-21')
  })

  it('takes the time away when a work order goes to "Geen tijd"', async () => {
    const calls = serve({
      'GET /api/workorder-staff': () => ({ data: [] }),
      'GET /api/workorders': (call) => page(call.path.includes('unplanned') ? [] : [workOrderItem()]),
      [`POST /api/workorders/${ID}/schedule`]: () => workOrderItem({ start_time: null, end_time: null }),
    })
    const wrapper = await mountPlanning()
    await wrapper.findAll('.pg-notime .pg-cell')[1]?.trigger('drop', { dataTransfer: { getData: () => ID } })
    await flushPromises()
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({ planned_date: '2026-12-15', start_time: null, end_time: null })
  })

  it('moves a job of several days as a whole when its second day is dragged', async () => {
    const job = workOrderItem({ days: 2, planned_date: '2026-12-14' })
    const calls = serve({
      'GET /api/workorder-staff': () => ({ data: [] }),
      'GET /api/workorders': (call) => page(call.path.includes('unplanned') ? [] : [job]),
      [`POST /api/workorders/${ID}/schedule`]: () => job,
    })
    const wrapper = await mountPlanning()
    const blocks = wrapper.findAll('[draggable="true"]').filter((block) => block.text().includes('WO-2026-0001') || block.text().includes('Jan Tuin'))
    expect(blocks).toHaveLength(2)
    // The second day (Tuesday) goes to Wednesday: the job starts on Tuesday.
    await blocks[1]?.trigger('dragstart', { dataTransfer: { setData: () => undefined, effectAllowed: '' } })
    await wrapper.findAll('.pg-notime .pg-cell')[2]?.trigger('drop', { dataTransfer: { getData: () => ID } })
    await flushPromises()
    expect(calls.find((call) => call.method === 'POST')?.body).toMatchObject({ planned_date: '2026-12-15' })
  })

  it('gives a job without anybody to the installer the planning is filtered on', async () => {
    const calls = serve({
      'GET /api/workorder-staff': () => ({ data: [{ id: STAFF, name: 'Installateur' }] }),
      'GET /api/workorders': (call) => page(call.path.includes('unplanned') ? [workOrderItem({ planned_date: null, start_time: null, end_time: null })] : []),
      [`POST /api/workorders/${ID}/schedule`]: () => workOrderItem({ assignee_id: STAFF }),
    })
    const wrapper = await mountPlanning()
    await wrapper.findAll('select').find((select) => select.text().includes('Installateur'))?.setValue(STAFF)
    await flushPromises()
    await wrapper.findAll('.pg-notime .pg-cell')[0]?.trigger('drop', { dataTransfer: { getData: () => ID } })
    await flushPromises()
    expect(calls.find((call) => call.method === 'POST')?.body).toMatchObject({ planned_date: '2026-12-14', assignee_id: STAFF })
  })
})
