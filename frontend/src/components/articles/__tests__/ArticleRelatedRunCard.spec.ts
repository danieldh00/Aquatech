import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleRelatedRunCard from '../ArticleRelatedRunCard.vue'

const base = { state: 'idle', total: 0, done: 0, failed: 0, added: 0, reason: null, pending: 3 }

describe('ArticleRelatedRunCard', () => {
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('starts a round and shows its progress', async () => {
    const calls = stubFetch({
      'GET /api/articles/related-lookup-run': [200, base],
      'POST /api/articles/related-lookup-run': [202, { ...base, state: 'running', total: 3, done: 1, added: 2, failed: 1 }],
    })
    const wrapper = mount(ArticleRelatedRunCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('3 artikelen wachten nog op opzoeken.')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/related-lookup-run')
    expect(wrapper.text()).toContain('Bezig: 1 van 3 artikelen opgezocht, 2 koppelingen toegevoegd, 1 niet gelukt.')
    expect(wrapper.get('button').text()).toBe('Stoppen')
    wrapper.unmount()
  })

  it('follows a running round until it is done and stops it on request', async () => {
    vi.useFakeTimers()
    let state: Record<string, unknown> = { ...base, state: 'running', total: 2, done: 0, pending: 2 }
    const calls: string[] = []
    document.cookie = 'XSRF-TOKEN=test'
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      calls.push(`${init?.method ?? 'GET'} ${typeof input === 'string' ? input : 'url'}`)
      if (init?.method === 'POST') state = { ...state, state: 'stopped', reason: 'stopped' }
      return Promise.resolve(new Response(JSON.stringify(state), { status: 200 }))
    })
    const wrapper = mount(ArticleRelatedRunCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Bezig: 0 van 2')
    state = { ...state, state: 'done', done: 2, added: 1, pending: 0 }
    await vi.advanceTimersByTimeAsync(3100)
    expect(wrapper.text()).toContain('Klaar: 2 van 2 artikelen opgezocht, 1 koppeling toegevoegd.')
    expect(wrapper.text()).toContain('Alle artikelen zonder koppelingen zijn al opgezocht.')
    expect(wrapper.get('button').attributes('disabled')).toBeDefined()

    state = { ...base, state: 'running', total: 2, pending: 2 }
    await vi.advanceTimersByTimeAsync(0)
    wrapper.unmount()
    const again = mount(ArticleRelatedRunCard, { attachTo: document.body })
    await flushPromises()
    await again.get('button').trigger('click')
    await flushPromises()
    expect(again.text()).toContain('Gestopt')
    expect(calls.some((call) => call.includes('/stop'))).toBe(true)
    again.unmount()
  })

  it('explains why a round stopped and shows errors', async () => {
    stubFetch({ 'GET /api/articles/related-lookup-run': [200, { ...base, state: 'stopped', reason: 'daily_limit', total: 5, done: 2 }] })
    const stopped = mount(ArticleRelatedRunCard, { attachTo: document.body })
    await flushPromises()
    expect(stopped.text()).toContain('Het dagelijkse maximum voor AI-verzoeken is bereikt.')
    stopped.unmount()

    vi.unstubAllGlobals()
    stubFetch({
      'GET /api/articles/related-lookup-run': [200, base],
      'POST /api/articles/related-lookup-run': [409, { message: 'Er loopt al een ronde.', code: 'already_running' }],
    })
    const conflict = mount(ArticleRelatedRunCard, { attachTo: document.body })
    await flushPromises()
    await conflict.get('button').trigger('click')
    await flushPromises()
    expect(conflict.text()).toContain('Er loopt al een ronde.')
    conflict.unmount()

    vi.unstubAllGlobals()
    stubFetch({})
    const broken = mount(ArticleRelatedRunCard, { attachTo: document.body })
    await flushPromises()
    expect(broken.findComponent({ name: 'UiAlert' }).exists()).toBe(true)
    broken.unmount()
  })
})
