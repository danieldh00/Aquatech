import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'

import ArchiefView from '../ArchiefView.vue'

const counts = { kinds: [{ kind: 'plannen', label: 'Plannen', active: 12, archived: 3 }] }
const list = { data: [{ id: 'a1', title: 'Tuin Jansen', subtitle: 'Jansen', archived_at: '2026-12-10T09:00:00Z' }, { id: 'a2', title: 'Tuin De Vries', subtitle: 'De Vries', archived_at: '2026-12-09T09:00:00Z' }], total: 2, page: 1, per_page: 50 }

async function mountWith(routes: Routes) {
  const calls = stubFetch({ 'GET /api/admin/archive': [200, counts], 'GET /api/admin/archive/list?kind=plannen&page=1': [200, list], ...routes })
  const wrapper = mount(ArchiefView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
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
    const { wrapper, calls } = await mountWith({
      'POST /api/admin/archive/preview': [200, { kinds: [{ kind: 'plannen', label: 'Plannen', count: 4 }], total: 4 }],
      'POST /api/admin/archive/apply': [200, { kinds: [{ kind: 'plannen', label: 'Plannen', count: 4 }], total: 4 }],
    })
    await wrapper.get('fieldset input[type="checkbox"]').setValue(true)
    await wrapper.get('form input[type="date"]').setValue('2026-01-01')
    await wrapper.findAll('button').find((button) => button.text() === 'Bekijk hoeveel')?.trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const archive = wrapper.findAll('button').find((button) => button.text() === '4 archiveren')
    expect(archive).toBeDefined()
    await archive?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('4 gearchiveerd.')
    // Only what is older than the chosen date, and the same question as the count.
    expect(calls.sent('POST /api/admin/archive/apply')).toEqual({ kinds: ['plannen'], before: '2026-01-01', q: null })
    expect(calls.sent('POST /api/admin/archive/preview')).toEqual(calls.sent('POST /api/admin/archive/apply'))
  })

  it('says which finished work orders stay because their stock is not booked off (Melding: TAK-0528)', async () => {
    const { wrapper } = await mountWith({ 'POST /api/admin/archive/preview': [200, { kinds: [{ kind: 'werkorders', label: 'Werkorders', count: 0, held_back: 2 }], total: 0 }] })
    await wrapper.findAll('fieldset input[type="checkbox"]')[2]?.setValue(true)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('2 werkorders blijven staan: hun materiaal is nog niet van de voorraad afgeboekt.')
  })

  it('restores the chosen records', async () => {
    const { wrapper, calls } = await mountWith({ 'POST /api/admin/archive/restore': [200, { changed: 1 }] })
    await wrapper.get('input[aria-label="Kies Tuin Jansen"]').setValue(true)
    await wrapper.findAll('button').find((button) => button.text() === 'Terughalen')?.trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/admin/archive/restore')).toEqual({ kind: 'plannen', ids: ['a1'] })
    expect(wrapper.text()).toContain('1 teruggehaald.')
  })

  it('removes for good only the chosen records, with the word, the password and the code', async () => {
    const restoreDialog = stubDialogMethods()
    const { wrapper, calls } = await mountWith({ 'POST /api/admin/archive/purge': [200, { removed: 1, blocked: 0 }] })
    await wrapper.get('input[aria-label="Kies Tuin De Vries"]').setValue(true)
    await wrapper.findAll('button').find((button) => button.text().startsWith('Definitief verwijderen'))?.trigger('click')
    const fields = wrapper.findAll('dialog input')
    for (const [index, value] of ['VERWIJDEREN', 'geheim', '123456'].entries()) await fields[index]?.setValue(value)
    await wrapper.get('dialog form').trigger('submit')
    await flushPromises()
    expect(calls.sent('POST /api/admin/archive/purge')).toEqual({ kind: 'plannen', ids: ['a2'], confirm: 'VERWIJDEREN', password: 'geheim', code: '123456' })
    expect(wrapper.text()).toContain('1 definitief verwijderd.')
    restoreDialog()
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
