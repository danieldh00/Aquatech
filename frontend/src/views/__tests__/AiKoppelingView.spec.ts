import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import AiKoppelingView from '../AiKoppelingView.vue'

const connection = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000c001',
  app: 'Claude',
  host: 'claude.ai',
  scopes: [{ key: 'offertes.concept', label: 'Concept-offertes aanmaken' }],
  created_at: '2026-12-01T09:00:00Z',
  last_used_at: null,
  valid_until: '2027-06-01T09:00:00Z',
}
const page = (extra: Record<string, unknown> = {}) => ({ data: [connection], available: true, url: 'https://aquatech.example/app/mcp', can_manage_all: false, ...extra })

async function mountWith(routes: Routes) {
  const calls = stubFetch(routes)
  const wrapper = mount(AiKoppelingView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('AiKoppelingView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the address and the own connections', async () => {
    const { wrapper } = await mountWith({ 'GET /api/ai-connector/connections': [200, page()] })
    expect(wrapper.text()).toContain('https://aquatech.example/app/mcp')
    expect(wrapper.text()).toContain('Concept-offertes aanmaken')
    expect(wrapper.text()).toContain('Nog niet')
    expect(wrapper.text()).not.toContain('Toon')
  })

  it('explains when connecting is not possible', async () => {
    const { wrapper } = await mountWith({ 'GET /api/ai-connector/connections': [200, page({ available: false, data: [] })] })
    expect(wrapper.text()).toContain('Koppelen kan nu niet')
    expect(wrapper.text()).not.toContain('https://aquatech.example/app/mcp')
    expect(wrapper.text()).toContain('Er zijn geen gekoppelde apps.')
  })

  it('revokes after a confirmation', async () => {
    const { wrapper, calls } = await mountWith({
      'GET /api/ai-connector/connections': [200, page()],
      [`DELETE /api/ai-connector/connections/${connection.id}`]: [204],
    })
    await button(wrapper, 'Intrekken').trigger('click')
    expect(calls).not.toContain(`DELETE /api/ai-connector/connections/${connection.id}`)
    await button(wrapper, 'Ja, intrekken').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/ai-connector/connections/${connection.id}`)
    expect(wrapper.text()).toContain('De koppeling met Claude is ingetrokken.')
  })

  it('lets an admin show all connections with the user', async () => {
    const { wrapper, calls } = await mountWith({
      'GET /api/ai-connector/connections': [200, page({ can_manage_all: true })],
      'GET /api/ai-connector/connections?all=1': [200, page({ can_manage_all: true, data: [{ ...connection, user: { id: connection.id, name: 'Ina Installateur' } }] })],
    })
    await wrapper.get('select').setValue('all')
    await flushPromises()
    expect(calls).toContain('GET /api/ai-connector/connections?all=1')
    expect(wrapper.text()).toContain('Ina Installateur')
    expect(wrapper.text()).toContain('Gebruiker')
  })

  it('shows the tool overview to beheer and keeps the rest when it fails', async () => {
    const tool = { name: 'zoek_klant', title: 'Klant zoeken', summary: 'Zoekt een klant', kind: 'lezen', scopes: ['klanten.lezen'], rights: ['klanten'], available: true }
    const { wrapper } = await mountWith({
      'GET /api/ai-connector/connections': [200, page({ can_manage_all: true })],
      'GET /api/admin/ai-connector/tools': [200, { tools: [tool] }],
    })
    expect(wrapper.text()).toContain('Wat een AI-app kan')
    expect(wrapper.text()).toContain('Klant zoeken')
    expect(wrapper.text()).toContain('klanten')
    const failing = await mountWith({
      'GET /api/ai-connector/connections': [200, page({ can_manage_all: true })],
      'GET /api/admin/ai-connector/tools': [500, { message: 'Kapot' }],
    })
    expect(failing.wrapper.text()).toContain('Het overzicht kon niet worden geladen')
    expect(failing.wrapper.text()).toContain('Claude')
  })
})
