import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import AuditView from '../AuditView.vue'

const entry = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000c001',
  event: 'login.success',
  user: 'Dana Beheer',
  ip_address: '203.0.113.7',
  context: { method: 'password', two_factor: true },
  occurred_at: '2026-12-12T10:00:00Z',
}

describe('AuditView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('lists the events with user, address and details', async () => {
    const calls = stubFetch({ 'GET /api/admin/audit?page=1&per_page=50': [200, { data: [entry], total: 1, page: 1, per_page: 50 }] })
    const wrapper = mount(AuditView, { attachTo: document.body })
    await flushPromises()
    expect(calls).toContain('GET /api/admin/audit?page=1&per_page=50')
    expect(wrapper.text()).toContain('login.success')
    expect(wrapper.text()).toContain('Dana Beheer')
    expect(wrapper.text()).toContain('203.0.113.7')
    expect(wrapper.text()).toContain('method: password, two_factor: true')
  })

  it('shows a message when the log cannot be read', async () => {
    stubFetch({ 'GET /api/admin/audit?page=1&per_page=50': [403, { message: 'Geen toegang.' }] })
    const wrapper = mount(AuditView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Het auditlog kon niet worden geladen')
  })
})
