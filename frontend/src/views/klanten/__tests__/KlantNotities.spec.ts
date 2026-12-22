import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { card, customer } from '@/__tests__/klanten-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import KlantNotitiesView from '../KlantNotitiesView.vue'
import KlantView from '../KlantView.vue'
import { klantenRouter } from './klanten-router'

const row = customer(3, 'Petra Visser')
const noteId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const note = {
  id: noteId,
  customer_id: row.id,
  customer_name: 'Petra Visser',
  kind: 'klacht',
  kind_label: 'Klacht',
  body: 'Zone 3 sproeit niet',
  author_name: 'Daan',
  for_user_id: null,
  for_name: 'Justin',
  status: 'nieuw',
  status_label: 'Nieuw',
  created_at: '2026-12-22T10:12:00Z',
  handled_at: null,
  handled_by_name: null,
}
const handled = { ...note, status: 'afgehandeld', status_label: 'Afgehandeld', handled_by_name: 'Justin' }

describe('customer notes on the PC', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, modules: { 'pwa-klantnotities': true } }] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows banner, badge and card on the customer card and handles a note', async () => {
    const calls = stubFetch({
      [`GET /api/customers/${row.id}`]: [200, card(row)],
      [`GET /api/customers/${row.id}/notes`]: [200, { notes: [note] }],
      [`POST /api/customer-notes/${noteId}/handle`]: [200, handled],
    })
    const router = await klantenRouter(`/klanten/${row.id}`)
    const wrapper = mount(KlantView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('1 notitie')
    expect(wrapper.text()).toContain('Zone 3 sproeit niet')
    expect(wrapper.text()).toContain('Klantnotities')
    await wrapper.findAll('button').find((button) => button.text() === 'Afhandelen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/customer-notes/${noteId}/handle`)
    expect(wrapper.text()).toContain('Afgehandeld')
  })

  it('does not load notes while the part is off', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, modules: { 'pwa-klantnotities': false } }] }))
    const calls = stubFetch({ [`GET /api/customers/${row.id}`]: [200, card(row)] })
    const router = await klantenRouter(`/klanten/${row.id}`)
    mount(KlantView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    expect(calls.some((call) => call.includes('/notes'))).toBe(false)
  })

  it('lists the inbox, switches filter and handles a note', async () => {
    const calls = stubFetch({
      'GET /api/me': [200, owner],
      'GET /api/customer-notes?filter=mine': [200, { notes: [note], counts: { mine: 1, open: 2 } }],
      'GET /api/customer-notes?filter=handled': [200, { notes: [handled], counts: { mine: 0, open: 2 } }],
      [`POST /api/customer-notes/${noteId}/handle`]: [200, handled],
    })
    const router = await klantenRouter('/klanten/notities')
    const wrapper = mount(KlantNotitiesView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Voor mij (1)')
    expect(wrapper.text()).toContain('Alle open (2)')
    expect(wrapper.text()).toContain('Zone 3 sproeit niet')

    await wrapper.findAll('button').find((button) => button.text() === 'Afgehandeld')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/customer-notes?filter=handled')

    await wrapper.findAll('button').find((button) => button.text().startsWith('Voor mij'))?.trigger('click')
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Afhandelen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/customer-notes/${noteId}/handle`)
  })

  it('shows an error when the inbox fails', async () => {
    stubFetch({ 'GET /api/customer-notes?filter=mine': [500, { message: 'stuk' }] })
    const router = await klantenRouter('/klanten/notities')
    const wrapper = mount(KlantNotitiesView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).not.toContain('Zone 3')
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })
})
