import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import LogboekView from '../LogboekView.vue'

const line = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000d001',
  logged_at: '2026-12-13T10:00:00Z',
  level: 'error',
  source: 'fout',
  message: 'RuntimeException: Mail niet verzonden',
  error_id: 'a1b2c3d4',
  request_id: null,
  duration_ms: null,
}
const empty = { data: [], total: 0, page: 1, per_page: 50 }

describe('LogboekView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('lists the lines with level, source and error code', async () => {
    stubFetch({ 'GET /api/admin/logs?page=1&per_page=50': [200, { data: [line], total: 1, page: 1, per_page: 50 }] })
    const wrapper = mount(LogboekView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Mail niet verzonden')
    expect(wrapper.text()).toContain('Fout')
    expect(wrapper.text()).toContain('Fouten')
    expect(wrapper.text()).toContain('foutcode a1b2c3d4')
  })

  it('searches with the chosen filters', async () => {
    const calls = stubFetch({
      'GET /api/admin/logs?page=1&per_page=50': [200, empty],
      'GET /api/admin/logs?level=warn&q=a1b2c3d4&page=1&per_page=50': [200, { data: [line], total: 1, page: 1, per_page: 50 }],
    })
    const wrapper = mount(LogboekView, { attachTo: document.body })
    await flushPromises()
    await wrapper.get('select').setValue('warn')
    await wrapper.get('input[type="search"]').setValue('a1b2c3d4')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('GET /api/admin/logs?level=warn&q=a1b2c3d4&page=1&per_page=50')
    expect(wrapper.text()).toContain('Mail niet verzonden')
  })

  it('shows a message when the log cannot be read', async () => {
    stubFetch({ 'GET /api/admin/logs?page=1&per_page=50': [403, { message: 'Geen toegang.' }] })
    const wrapper = mount(LogboekView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Het logboek kon niet worden geladen')
  })
})
