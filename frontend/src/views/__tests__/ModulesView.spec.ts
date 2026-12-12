import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { modulesOverview } from '@/__tests__/settings-fixtures'

import ModulesView from '../ModulesView.vue'

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(ModulesView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

describe('ModulesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows a card per category with the parts under their module', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/modules': [200, modulesOverview] })
    const cards = wrapper.findAll('section')
    expect(cards).toHaveLength(2)
    expect(cards[0]?.text()).toContain('Verkoop')
    expect(cards[0]?.get('.parts').text()).toContain('Betalingsherinneringen')
    expect(cards[1]?.text()).toContain('Visma eAccounting')
  })

  it('warns that a module needs another one that is switched off, and disables its parts', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/modules': [200, modulesOverview] })
    await wrapper.get('input[name="facturen"]').setValue(false)
    expect(wrapper.text()).toContain('Werkt pas als Facturen aan staat.')
    expect((wrapper.get('input[name="betalingsherinneringen"]').element as HTMLInputElement).disabled).toBe(true)
  })

  it('saves every switch at once', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/modules': [200, modulesOverview],
      'PUT /api/admin/modules': [200, modulesOverview],
    })
    await wrapper.get('input[name="visma"]').setValue(false)
    await wrapper.get('#modules-form').trigger('submit')
    await flushPromises()
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(call?.[1]?.body as string)).toEqual({ flags: { facturen: true, betalingsherinneringen: false, visma: false } })
    expect(wrapper.text()).toContain('De modules zijn opgeslagen.')
  })

  it('does not send anything without a change', async () => {
    const { wrapper, fetchSpy } = await mountWith({ 'GET /api/admin/modules': [200, modulesOverview] })
    await wrapper.get('#modules-form').trigger('submit')
    await flushPromises()
    expect((fetchSpy.mock.calls as [string, RequestInit | undefined][]).some(([, init]) => init?.method === 'PUT')).toBe(false)
    expect(wrapper.text()).toContain('Er is niets gewijzigd.')
  })
})
