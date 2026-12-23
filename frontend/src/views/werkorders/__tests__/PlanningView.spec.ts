import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn } from '@/__tests__/fake-api'
import { serve } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderItem } from '@/__tests__/work-order-fixtures'

import PlanningView from '../PlanningView.vue'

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
})
