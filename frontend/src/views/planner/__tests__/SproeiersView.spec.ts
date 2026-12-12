import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import SproeiersView from '../SproeiersView.vue'

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ 'GET /api/sprinkler-library': [200, { own: null, updatedAt: null }], ...routes })
  const wrapper = mount(SproeiersView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text))
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('SproeiersView', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the standard library when the organisation has no own rows', async () => {
    const { wrapper } = await mountWith()
    expect(wrapper.text()).toContain('De standaardbibliotheek is in gebruik')
    const tables = wrapper.findAll('table')
    expect(tables).toHaveLength(2)
    expect(tables[0]?.findAll('tbody tr').length).toBeGreaterThan(0)
    expect(tables[1]?.findAll('tbody tr').length).toBeGreaterThan(0)
    expect(button(wrapper, 'Terug naar standaard').attributes('disabled')).toBeDefined()
  })

  it('marks own rows and goes back to the standard after a second click', async () => {
    const own = { bodies: [{ key: 'eigen-huis', name: 'Eigen huis', brand: 'Test', mount: 'sproeikop', popup: 10, regBar: 2.1, code: 'EH.1' }], nozzles: [] }
    const { wrapper, calls } = await mountWith({
      'GET /api/sprinkler-library': [200, { own, updatedAt: '2026-12-01T10:00:00Z' }],
      'DELETE /api/sprinkler-library': [200, { own: null, updatedAt: null }],
    })
    expect(wrapper.text()).toContain('Eigen huis')
    expect(wrapper.text()).toContain('1 eigen regel')
    await button(wrapper, 'Terug naar standaard').trigger('click')
    expect(calls).not.toContain('DELETE /api/sprinkler-library')
    await button(wrapper, 'Zeker weten').trigger('click')
    await flushPromises()
    expect(calls).toContain('DELETE /api/sprinkler-library')
    expect(wrapper.text()).toContain('Standaardbibliotheek hersteld')
    expect(wrapper.text()).not.toContain('Eigen huis')
  })
})
