import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { serve } from '@/__tests__/json-server'

import AfspraakView from '../AfspraakView.vue'

/** The customer only answers for the moment on his screen (Melding: TAK-0534). */
const shown = {
  number: 'WO-2026-0001', status: 'gepland', title: 'Aanleg', customer: 'Jan Tuin', address: 'Dorpsstraat 1', planned_date: '2026-12-21', start_time: '08:00', end_time: '12:00', days: 1,
  dates: ['2026-12-21'], quote_number: null, appointment: { state: 'gedeeld', response: null }, today: '2026-12-14',
}
const profile = { company_name: 'AquaTech', phone: '', email: '', website: '' }

describe('appointment page', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    window.location.hash = ''
  })

  it('sends the moment it showed, and shows the new one when it was moved', async () => {
    window.location.hash = '#t=abcdefghijklmnopqrstuvwxyz'
    let moved = false
    const calls = serve({
      'GET /api/public/appointment': () => ({ appointment: moved ? { ...shown, planned_date: '2026-12-22', dates: ['2026-12-22'], start_time: '13:00', end_time: null } : shown, profile }),
      'POST /api/public/appointment/respond': () => {
        moved = true
        return new Response(JSON.stringify({ message: 'De afspraak is intussen gewijzigd.', code: 'moment_changed' }), { status: 409 })
      },
    })
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:rest(.*)*', component: { render: () => null } }] })
    const wrapper = mount(AfspraakView, { global: { plugins: [router] } })
    await flushPromises()
    await wrapper.get('input').setValue('Jan Tuin')
    await wrapper.findAll('button').find((button) => button.text().includes('evestig'))?.trigger('click')
    await flushPromises()
    expect(calls.find((call) => call.method === 'POST')?.body).toEqual({
      answer: 'bevestigd', name: 'Jan Tuin', reason: '', moment: { planned_date: '2026-12-21', start_time: '08:00', end_time: '12:00', days: 1 },
    })
    expect(wrapper.text()).toContain('De afspraak is intussen gewijzigd.')
    expect(wrapper.text()).toContain('dinsdag 22 december 2026')
    expect(wrapper.text()).toContain('13:00')
  })
})
