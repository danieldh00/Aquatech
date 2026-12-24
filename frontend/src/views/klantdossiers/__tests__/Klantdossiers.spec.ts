import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import KlantdossierView from '../KlantdossierView.vue'
import KlantdossiersView from '../KlantdossiersView.vue'

const KEY = 'l-dossier-een'
const WORK_ORDER = '0193a1c2-7d4e-7f00-8a00-0000000c0201'
const PHOTO = '0193a1c2-7d4e-7f00-8a00-0000000c0101'

async function router(path: string) {
  const empty = { render: () => null }
  const instance = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/klantdossiers', name: 'klantdossiers', component: empty },
      { path: '/klantdossiers/:key', name: 'klantdossier', component: empty },
      { path: '/klanten/:id', name: 'customer', component: empty },
      { path: '/werkorders/:id', name: 'workorder', component: empty },
      { path: '/meldingen/:id', name: 'melding', component: empty },
      { path: '/offertes/:id', name: 'quote', component: empty },
    ],
  })
  await instance.push(path)
  await instance.isReady()
  return instance
}

describe('Klantdossiers', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists the addresses and searches on address and customer', async () => {
    stubFetch({
      'GET /api/locations': [200, { items: [
        { key: KEY, address: 'Dorpsstraat 1, Nunspeet', customers: ['Jan Tuin'], installations: 2, completed: 1, photos: 3, requests: 2, open_requests: 1, last_completed_on: '2026-11-02', last_activity: '2026-12-01T10:00:00Z' },
        { key: 'l-dossier-twee', address: 'Kerkpad 4, Elburg', customers: ['Piet Gras'], installations: 1, completed: 0, photos: 0, requests: 0, open_requests: 0, last_completed_on: '', last_activity: '' },
      ] }],
    })
    const wrapper = mount(KlantdossiersView, { attachTo: document.body, global: { plugins: [await router('/klantdossiers')] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Dorpsstraat 1, Nunspeet')
    expect(wrapper.text()).toContain('1 open')
    expect(wrapper.find(`a[href="/klantdossiers/${KEY}"]`).exists()).toBe(true)
    await wrapper.get('input[type="search"]').setValue('gras')
    expect(wrapper.text()).not.toContain('Dorpsstraat 1')
    expect(wrapper.text()).toContain('Kerkpad 4, Elburg')
  })

  it('groups the addresses per customer and exports to Excel', async () => {
    stubFetch({
      'GET /api/locations': [200, { items: [
        { key: KEY, address: 'Dorpsstraat 1, Nunspeet', customers: ['Jan Tuin'], installations: 2, completed: 1, photos: 3, requests: 2, open_requests: 1, last_completed_on: '', last_activity: '' },
        { key: 'l-dossier-twee', address: 'Kerkpad 4, Elburg', customers: ['Jan Tuin'], installations: 1, completed: 0, photos: 1, requests: 0, open_requests: 0, last_completed_on: '', last_activity: '' },
      ] }],
      'GET /api/locations/export': [200, 'PK'],
    })
    const wrapper = mount(KlantdossiersView, { attachTo: document.body, global: { plugins: [await router('/klantdossiers')] } })
    await flushPromises()
    await wrapper.get('select').setValue('klant')
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(1)
    expect(rows[0]?.text()).toContain('Jan Tuin')
    expect(rows[0]?.text()).toContain('Kerkpad 4, Elburg')
    expect(rows[0]?.findAll('td')[2]?.text()).toBe('3')
    const urlApi = URL as unknown as { createObjectURL: (blob: Blob) => string; revokeObjectURL: (url: string) => void }
    urlApi.createObjectURL = vi.fn(() => 'blob:x')
    urlApi.revokeObjectURL = vi.fn()
    await wrapper.findAll('button').find((button) => button.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(urlApi.createObjectURL).toHaveBeenCalled()
  })

  it('prints the dossier as delivery report', async () => {
    stubFetch({
      [`GET /api/locations/${KEY}`]: [200, { key: KEY, address: 'Dorpsstraat 1', customers: [], installations: [], plans: [], quotes: [], requests: [], materials: [] }],
    })
    const print = vi.fn()
    vi.stubGlobal('print', print)
    const wrapper = mount(KlantdossierView, { attachTo: document.body, global: { plugins: [await router(`/klantdossiers/${KEY}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text().includes('Opleverrapport'))?.trigger('click')
    expect(print).toHaveBeenCalled()
  })

  it('shows a dossier with customer link, installation, photo, offer total and material', async () => {
    stubFetch({
      [`GET /api/locations/${KEY}`]: [200, {
        key: KEY, address: 'Dorpsstraat 1, Nunspeet',
        customers: [{ name: 'Jan Tuin', customer_id: '0193a1c2-7d4e-7f00-8a00-0000000c0999' }],
        installations: [{
          id: WORK_ORDER, number: 'WO-2026-0001', status: 'gereed', status_label: 'Gereed', title: 'Aanleg', planned_date: null, completed_on: '2026-11-02', quote_number: 'O-1',
          report: { notes: 'Alles werkt', completed_on: '2026-11-02', signed_by: 'Jan' },
          design: { lawn_m2: 120, sprinklers: 8, zones: 3, pressure_bar: 3, flow_m3h: 2, main_pipe: '', level: '' },
          zones: [{ name: 'Voortuin', kind: 'gazon', parts: '4 sproeiers' }],
          photos: [
            { id: PHOTO, kind: 'oplevering', caption: '', customer_visible: true },
            { id: '0193a1c2-7d4e-7f00-8a00-0000000c0102', kind: 'tijdens', caption: 'Leidingen', customer_visible: false },
          ],
        }],
        plans: [], quotes: [{ id: WORK_ORDER, number: 'O-1', status: 'akkoord', title: 'Aanleg', quote_date: '2026-10-01', total_cents: 123400 }],
        requests: [], materials: [{ code: 'KBI.20.12', description: 'Koppeling', unit: 'st', placed_hundredths: 400 }],
      }],
    })
    const wrapper = mount(KlantdossierView, { attachTo: document.body, global: { plugins: [await router(`/klantdossiers/${KEY}`)] } })
    await flushPromises()
    expect(wrapper.find('a[href="/klanten/0193a1c2-7d4e-7f00-8a00-0000000c0999"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Aanleg')
    expect(wrapper.text()).toContain('Alleen intern')
    expect(wrapper.text()).toContain('Oplevering (1)')
    await wrapper.get('input[type="checkbox"]').setValue(false)
    expect(wrapper.text()).not.toContain('Alleen intern')
    await wrapper.get('input[type="checkbox"]').setValue(true)
    expect(wrapper.text()).toContain('120 m²')
    expect(wrapper.text()).toMatch(/€\s1\.234,00/)
    expect(wrapper.text()).toMatch(/4\s*–?\s*st/)
    expect(wrapper.find(`img[src="/api/workorders/${WORK_ORDER}/photos/${PHOTO}?thumb=1"]`).exists()).toBe(true)
  })

  it('says so when the address has no dossier', async () => {
    stubFetch({ [`GET /api/locations/${KEY}`]: [404, { message: 'Not found' }] })
    const wrapper = mount(KlantdossierView, { attachTo: document.body, global: { plugins: [await router(`/klantdossiers/${KEY}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('geen dossier gevonden')
  })
})
