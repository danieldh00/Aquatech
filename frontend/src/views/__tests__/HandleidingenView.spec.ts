import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'

import HandleidingenView from '../HandleidingenView.vue'

const guide = (melding: string, title: string, screens: string[]) => ({
  melding, title, what: `Uitleg van ${title}`, screens, steps: ['Stap een', 'Stap twee'], settings: ['Uurtarief ingevuld.'],
  modules: [{ label: 'Offertes', ok: true }, { label: 'Werkorders', ok: false }], rights: [{ label: 'Nacalculatie & winst', ok: false }],
})
const guides = { data: [guide('TAK-0360', 'Soort offerte', ['/offertes']), guide('TAK-0407', 'Excel inlezen', ['/artikelen/voorraad-boeken'])] }

async function mountAt(path: string, routes: Routes = { 'GET /api/guides': [200, guides] }) {
  stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/handleidingen', name: 'guides', component: HandleidingenView },
      { path: '/beheer/modules', name: 'modules', component: { template: '<div />' } },
      { path: '/:rest(.*)*', component: { template: '<div />' } },
    ],
  })
  await router.push(path)
  const wrapper = mount(HandleidingenView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('HandleidingenView', () => {
  beforeEach(() => signIn())
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('lists every guide, folded, with what is still missing', async () => {
    const wrapper = await mountAt('/handleidingen')
    expect(wrapper.findAll('h2 button').map((title) => title.attributes('aria-expanded'))).toEqual(['false', 'false'])
    const card = wrapper.get('section')
    expect(card.findAll('.needs li').map((need) => need.text().replace(/\s+/g, ' '))).toEqual([
      'Module Offertes aan', 'Module Werkorders uit Aanzetten', 'Recht Nacalculatie & winst heb je niet', 'Uurtarief ingevuld.',
    ])
    expect(card.findAll('ol li').map((step) => step.text())).toEqual(['Stap een', 'Stap twee'])
    expect(card.findAll('a').map((link) => link.attributes('href'))).toEqual(['/beheer/modules', '/offertes'])
  })

  it('offers no switch to whoever may not change the modules', async () => {
    await signIn(['offertes.inzien'])
    expect((await mountAt('/handleidingen')).text()).not.toContain('Aanzetten')
  })

  it('shows only the guides of the screen it was opened from, unfolded', async () => {
    const wrapper = await mountAt('/handleidingen?scherm=/offertes/123')
    expect(wrapper.findAll('h2 button').map((title) => [title.text(), title.attributes('aria-expanded')])).toEqual([['▾ Soort offerte', 'true']])
    expect(wrapper.text()).toContain('Toon alle handleidingen')
  })

  it('shows every guide for a screen without one', async () => {
    expect((await mountAt('/handleidingen?scherm=/planning')).findAll('h2')).toHaveLength(2)
  })

  it('says so outside the test environment', async () => {
    expect((await mountAt('/handleidingen', { 'GET /api/guides': [404, { message: 'Not found' }] })).text()).toContain('Handleidingen staan alleen op de testomgeving.')
  })
})
