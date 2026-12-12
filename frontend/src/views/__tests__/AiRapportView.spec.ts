import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { saveFile } from '@/utils/save-file'

import AiRapportView from '../AiRapportView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const TOKEN = 'a'.repeat(43)

async function mountAt(token: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/ai-rapport/:token', component: AiRapportView }] })
  await router.push(`/ai-rapport/${token}`)
  const wrapper = mount(AiRapportView, { global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls }
}

describe('AiRapportView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.clearAllMocks()
  })

  it('fetches the report with the session and starts the download', async () => {
    const { wrapper, calls } = await mountAt(TOKEN, { [`GET /api/mcp-download/${TOKEN}`]: [200, { bestand: 'x' }] })
    expect(calls).toEqual([`GET /api/mcp-download/${TOKEN}`])
    expect(saveFile).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('De download is gestart')
  })

  it('tells that an expired or foreign report is gone', async () => {
    const { wrapper } = await mountAt(TOKEN, {})
    expect(saveFile).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('verlopen')
  })

  it('does not call the server for a malformed link', async () => {
    const { wrapper, calls } = await mountAt('kort', {})
    expect(calls).toEqual([])
    expect(wrapper.text()).toContain('verlopen')
  })
})
