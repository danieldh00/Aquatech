import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'

import ArchiefView from '../ArchiefView.vue'

const counts = { kinds: [{ kind: 'plannen', label: 'Plannen', active: 12, archived: 3 }] }
const list = { data: [{ id: 'a1', title: 'Tuin Jansen', subtitle: 'Jansen', archived_at: '2026-12-10T09:00:00Z' }], total: 1, page: 1, per_page: 50 }

async function mountWith(routes: Routes) {
  stubFetch({ 'GET /api/admin/archive': [200, counts], 'GET /api/admin/archive/list?kind=plannen&page=1': [200, list], ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(ArchiefView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

beforeEach(() => signIn())

describe('ArchiefView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the counts and the archive list', async () => {
    const { wrapper } = await mountWith({})
    expect(wrapper.text()).toContain('Plannen')
    expect(wrapper.text()).toContain('12')
    expect(wrapper.text()).toContain('Tuin Jansen')
  })

  it('asks how many first and archives that many', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'POST /api/admin/archive/preview': [200, { kinds: [{ kind: 'plannen', label: 'Plannen', count: 4 }], total: 4 }],
      'POST /api/admin/archive/apply': [200, { kinds: [{ kind: 'plannen', label: 'Plannen', count: 4 }], total: 4 }],
    })
    await wrapper.get('fieldset input[type="checkbox"]').setValue(true)
    await wrapper.findAll('button').find((button) => button.text() === 'Bekijk hoeveel')?.trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const archive = wrapper.findAll('button').find((button) => button.text() === '4 archiveren')
    expect(archive).toBeDefined()
    await archive?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('4 gearchiveerd.')
    expect((fetchSpy.mock.calls as [string, RequestInit | undefined][]).some(([url, init]) => url.endsWith('/archive/apply') && init?.method === 'POST')).toBe(true)
  })

  it('says which finished work orders stay because their stock is not booked off (Melding: TAK-0528)', async () => {
    const { wrapper } = await mountWith({ 'POST /api/admin/archive/preview': [200, { kinds: [{ kind: 'werkorders', label: 'Werkorders', count: 0, held_back: 2 }], total: 0 }] })
    await wrapper.findAll('fieldset input[type="checkbox"]')[2]?.setValue(true)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('2 werkorders blijven staan: hun materiaal is nog niet van de voorraad afgeboekt.')
  })

  it('restores the chosen records', async () => {
    const { wrapper } = await mountWith({ 'POST /api/admin/archive/restore': [200, { changed: 1 }] })
    await wrapper.get('input[aria-label="Kies Tuin Jansen"]').setValue(true)
    await wrapper.findAll('button').find((button) => button.text() === 'Terughalen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('1 teruggehaald.')
  })

  it('forgets the counted number when the filter changes (Melding: TAK-0394)', async () => {
    const { wrapper } = await mountWith({ 'POST /api/admin/archive/preview': [200, { kinds: [{ kind: 'plannen', label: 'Plannen', count: 4 }], total: 4 }] })
    await wrapper.get('fieldset input[type="checkbox"]').setValue(true)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('4 archiveren')
    await wrapper.get('form input[type="date"]').setValue('2026-01-01')
    expect(wrapper.text()).not.toContain('4 archiveren')
  })
})
