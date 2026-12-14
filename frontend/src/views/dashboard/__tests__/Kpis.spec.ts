import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { kpiValue, type KpiTile } from '@/api/kpis'

import KpiBlok from '../KpiBlok.vue'
import KpiInstellingenView from '../KpiInstellingenView.vue'

const tile = (values: Partial<KpiTile>): KpiTile => ({ key: 'openstaand', title: 'Openstaand bedrag', value: 30250, unit: 'cents', detail: '3 open facturen (incl. btw)', route: '/facturen', ...values })

const settings = {
  items: [
    { key: 'openstaand', title: 'Openstaand bedrag', description: 'Totaal van alle definitieve facturen.', enabled: true, available: true, periodic: false },
    { key: 'omzet', title: 'Gefactureerd', description: 'Omzet excl. btw.', enabled: true, available: true, periodic: true },
    { key: 'webshop_nieuw', title: 'Te verzenden bestellingen', description: 'Webshopbestellingen met status Nieuw.', enabled: false, available: false, periodic: false },
  ],
  period: 'maand',
  periods: { week: 'Deze week', maand: 'Deze maand', jaar: 'Dit jaar' },
}

function router() {
  return createRouter({ history: createMemoryHistory(), routes: [{ path: '/facturen', component: { template: '<p />' } }, { path: '/', component: { template: '<p />' } }] })
}

describe('KPI values', () => {
  it('shows an amount in euros from whole cents and a count as a plain number', () => {
    expect(kpiValue(tile({}))).toMatch(/302,50/)
    expect(kpiValue(tile({ unit: 'count', value: 7 }))).toBe('7')
    expect(kpiValue(tile({ unit: 'percent', value: 6000 }))).toBe('60,0 %')
  })
})

describe('KpiBlok', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  async function mountBlock(routes: Routes) {
    stubFetch(routes)
    const wrapper = mount(KpiBlok, { attachTo: document.body, global: { plugins: [router()] } })
    await flushPromises()
    return wrapper
  }

  it('shows a tile per KPI with a link to its screen', async () => {
    const wrapper = await mountBlock({ 'GET /api/kpis': [200, { kpis: [tile({}), tile({ key: 'vervallen', title: 'Vervallen facturen', value: 2, unit: 'count', detail: '€ 121,00 voorbij de vervaldatum' })] }] })
    expect(wrapper.text()).toContain("KPI's")
    const tiles = wrapper.findAll('[data-kpi]')
    expect(tiles).toHaveLength(2)
    expect(tiles[0]?.text()).toContain('Openstaand bedrag')
    expect(tiles[0]?.attributes('href')).toBe('/facturen')
    expect(tiles[1]?.text()).toContain('€ 121,00 voorbij de vervaldatum')
  })

  it('stays away without tiles and when they cannot be loaded', async () => {
    expect((await mountBlock({ 'GET /api/kpis': [200, { kpis: [] }] })).find('section').exists()).toBe(false)
    expect((await mountBlock({ 'GET /api/kpis': [500, { message: 'Fout' }] })).find('section').exists()).toBe(false)
  })
})

describe('KpiInstellingenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  async function mountScreen(routes: Routes) {
    stubFetch(routes)
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(KpiInstellingenView, { attachTo: document.body })
    await flushPromises()
    return { wrapper, fetchSpy }
  }

  function putBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    return JSON.parse(call?.[1]?.body as string)
  }

  it('lists every KPI, marks a module that is off and disables its checkbox', async () => {
    const { wrapper } = await mountScreen({ 'GET /api/admin/dashboard-kpis': [200, settings] })
    expect(wrapper.findAll('[data-key]')).toHaveLength(3)
    expect(wrapper.get('[data-key="omzet"]').text()).toContain('periode')
    expect(wrapper.get('[data-key="webshop_nieuw"]').text()).toContain('module uit')
    expect((wrapper.get('input[name="webshop_nieuw"]').element as HTMLInputElement).disabled).toBe(true)
  })

  it('saves the choice, the order and the period at once', async () => {
    const { wrapper, fetchSpy } = await mountScreen({ 'GET /api/admin/dashboard-kpis': [200, settings], 'PUT /api/admin/dashboard-kpis': [200, settings] })
    await wrapper.get('input[name="openstaand"]').setValue(false)
    await wrapper.get('button[aria-label="Gefactureerd omhoog"]').trigger('click')
    await wrapper.get('select').setValue('jaar')
    await wrapper.get('#kpi-form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({
      items: [{ key: 'omzet', enabled: true }, { key: 'openstaand', enabled: false }, { key: 'webshop_nieuw', enabled: false }],
      period: 'jaar',
    })
    expect(wrapper.text()).toContain("De KPI's zijn opgeslagen.")
  })

  it('cannot move the first KPI up or the last one down', async () => {
    const { wrapper } = await mountScreen({ 'GET /api/admin/dashboard-kpis': [200, settings] })
    expect((wrapper.get('button[aria-label="Openstaand bedrag omhoog"]').element as HTMLButtonElement).disabled).toBe(true)
    expect((wrapper.get('button[aria-label="Te verzenden bestellingen omlaag"]').element as HTMLButtonElement).disabled).toBe(true)
  })

  it('says so when the KPIs cannot be loaded', async () => {
    const { wrapper } = await mountScreen({ 'GET /api/admin/dashboard-kpis': [403, { message: 'Geen toegang.' }] })
    expect(wrapper.text()).toContain("De KPI's konden niet worden geladen")
    expect(wrapper.find('form').exists()).toBe(false)
  })
})
