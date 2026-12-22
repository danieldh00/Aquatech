import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import { modulesOverview } from '@/__tests__/settings-fixtures'

import ModulesView from '../ModulesView.vue'

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(ModulesView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

beforeEach(() => signIn())

describe('ModulesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows a card per category with the parts under their module', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/modules': [200, modulesOverview] })
    const categories = wrapper.findAll('section.md-category')
    expect(categories).toHaveLength(3)
    expect(categories[0]?.text()).toContain('Verkoop')
    expect(categories[0]?.get('.md-parts').text()).toContain('Betalingsherinneringen')
    expect(categories[1]?.text()).toContain('Visma eAccounting')
    expect(categories[2]?.text()).toContain('Altijd aan')
  })

  it('filters on search word and on Uit, and counts the switches that work', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/modules': [200, modulesOverview] })
    expect(wrapper.get('.md-count').text()).toBe('2 van 3 aan')
    await wrapper.get('.md-search').setValue('visma')
    expect(wrapper.findAll('article')).toHaveLength(1)
    await wrapper.get('.md-search').setValue('')
    await wrapper.findAll('.md-filter button')[2]?.trigger('click')
    expect(wrapper.findAll('article')).toHaveLength(1)
    expect(wrapper.get('article').text()).toContain('Facturen')
  })

  it('switches a whole category with Alles uit', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/modules': [200, modulesOverview] })
    await wrapper.get('.md-all').trigger('click')
    expect((wrapper.get('input[name="facturen"]').element as HTMLInputElement).checked).toBe(false)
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
