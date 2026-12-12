import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { themeOverview } from '@/__tests__/settings-fixtures'

import KleurenView from '../KleurenView.vue'

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(KleurenView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function putBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
  return JSON.parse(call?.[1]?.body as string)
}

describe('KleurenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the three colours with their contrast requirement', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/theme': [200, themeOverview] })
    expect(wrapper.findAll('input[type="color"]')).toHaveLength(3)
    expect(wrapper.text()).toContain('minstens 4,5')
  })

  it('saves a colour and shows a contrast error', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/theme': [200, themeOverview],
      'PUT /api/admin/theme': [422, { message: 'Ongeldig', errors: { navy: ['Te licht voor witte tekst.'] } }],
    })
    await wrapper.findAll('input[type="color"]')[0]?.setValue('#EEEEEE')
    await wrapper.get('#theme-form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({ navy: '#eeeeee', green: '#137a41', teal: '#2cb0c0' })
    expect(wrapper.text()).toContain('Te licht voor witte tekst.')
  })

  it('goes back to the default colours', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/theme': [200, themeOverview],
      'PUT /api/admin/theme': [200, themeOverview],
    })
    const reset = wrapper.findAll('button').find((candidate) => candidate.text() === 'Standaardkleuren')
    await reset?.trigger('click')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({ navy: '', green: '', teal: '' })
    expect(wrapper.text()).toContain('De standaardkleuren staan weer.')
  })
})
