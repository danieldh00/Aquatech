import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { AiUsage } from '@/api/aiUsage'

import AiKostenView from '../AiKostenView.vue'

const group = { key: 'plan_analyse', label: 'Plan herkennen', requests: 2, input_tokens: 1500, output_tokens: 300, cost_eur: 0.1234, cost_usd: 0.14 }

const usage: AiUsage = {
  from: '2026-11-14',
  to: '2026-12-13',
  eur_cents_per_usd: 86,
  model: 'claude-opus-5-5',
  total: { requests: 2, input_tokens: 1500, output_tokens: 300, cost_eur: 0.1234, cost_usd: 0.14 },
  by_feature: [group],
  by_model: [{ ...group, key: 'claude-opus-5-5', label: 'Claude Opus 5.5' }],
  by_user: [{ ...group, key: 'u1', label: 'Dana Beheer' }],
  requests: {
    data: [{ id: '0193a1c2-7d4e-7f00-8a00-00000000d001', at: '2026-12-12T10:00:00Z', user: 'Dana Beheer', feature: 'Plan herkennen', model: 'Claude Opus 5.5', input_tokens: 1000, output_tokens: 200, cost_eur: 0.08 }],
    total: 1,
    page: 1,
    per_page: 25,
  },
}

describe('AiKostenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the totals, the groups and the requests of the period', async () => {
    const calls = stubFetch({ 'GET /api/admin/ai-usage?page=1&per_page=25': [200, usage] })
    const wrapper = mount(AiKostenView, { attachTo: document.body })
    await flushPromises()
    expect(calls).toContain('GET /api/admin/ai-usage?page=1&per_page=25')
    expect(wrapper.text()).toContain('Plan herkennen')
    expect(wrapper.text()).toContain('Claude Opus 5.5')
    expect(wrapper.text()).toContain('Dana Beheer')
    expect(wrapper.text()).toContain('1.500 / 300')
    expect((wrapper.find('input[type="date"]').element as HTMLInputElement).value).toBe('2026-11-14')
  })

  it('says so when the costs cannot be loaded', async () => {
    stubFetch({ 'GET /api/admin/ai-usage?page=1&per_page=25': [403, { message: 'Geen toegang.' }] })
    const wrapper = mount(AiKostenView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })
})
