import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import PrijsfactorView from '../PrijsfactorView.vue'

const ids = {
  category: '0193a1c2-7d4e-7f00-8a00-0000000000a1',
  sub: '0193a1c2-7d4e-7f00-8a00-0000000000a2',
  supplier: '0193a1c2-7d4e-7f00-8a00-0000000000e1',
  oldSupplier: '0193a1c2-7d4e-7f00-8a00-0000000000e2',
}

const catalogue = {
  categories: [
    { id: ids.category, parent_id: null, level: 1, name: 'Beregening', sort: 1, price_factor: null, archived: false, article_count: 7 },
    { id: ids.sub, parent_id: ids.category, level: 2, name: 'Sproeiers', sort: 1, price_factor: null, archived: false, article_count: 5 },
  ],
  brands: [],
  kinds: [],
  units: [],
  suppliers: [
    { id: ids.supplier, name: 'Leverancier A', archived: false },
    { id: ids.oldSupplier, name: 'Oude leverancier', archived: true },
  ],
  vat_rates: [21],
  kpis: { articles: 9, article_groups: 2, without_category: 0, following_factor: 3, archived: 1 },
  price_settings: { default_factor: '1.8500', rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

const settings = {
  default_factor: '1.8500',
  rounding_mode: 'cent',
  rounding_direction: 'dichtstbij',
  rounding_modes: [
    { value: 'cent', label: 'Op de cent' },
    { value: 'x.95', label: 'Op x,95' },
  ],
  rounding_directions: [
    { value: 'dichtstbij', label: 'Dichtstbij' },
    { value: 'omhoog', label: 'Omhoog' },
  ],
  categories: [{ id: ids.sub, factor: '2.1000' }],
  suppliers: [],
  factor_articles: 12,
  repriced: null,
}

const baseRoutes: Routes = {
  'GET /api/articles/price-settings': [200, settings],
  'GET /api/articles/catalogue': [200, catalogue],
  'GET /api/articles/price-overview': [
    200,
    {
      data: [
        { id: ids.sub, code: 'A1', name: 'Sproeier', unit: 'stuk', cost_price_cents: null, factor: '1.8500', source: 'standaard', sale_price_cents: 500, new_price_cents: null, margin_pct: null, new_margin_pct: null, problem: 'Geen inkoopprijs' },
        { id: ids.category, code: 'B2', name: 'Slang', unit: 'm', cost_price_cents: 100, factor: null, source: null, sale_price_cents: null, new_price_cents: 185, margin_pct: 20, new_margin_pct: 45.9, problem: '' },
      ],
    },
  ],
}

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ ...baseRoutes, ...routes })
  const wrapper = mount(PrijsfactorView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

describe('PrijsfactorView', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the settings, categories and suppliers', async () => {
    const { wrapper } = await mountWith()
    expect(wrapper.text()).toContain('12 artikelen volgen de factor')
    const defaultInput = wrapper.findAll('input')[0]
    expect((defaultInput?.element as HTMLInputElement).value).toBe('1,85')
    expect(wrapper.get('input[aria-label="Factor voor Beregening › Sproeiers"]').element).toHaveProperty('value', '2,1')
    expect(wrapper.get('input[aria-label="Factor voor Beregening"]').element).toHaveProperty('value', '')
    expect(wrapper.text()).toContain('Oude leverancier (gearchiveerd)')
    expect(wrapper.findAll('select')[0]?.findAll('option').map((option) => option.text())).toEqual(['Op de cent', 'Op x,95'])
  })

  it('saves only filled factors and points to the price proposals', async () => {
    const { wrapper, calls } = await mountWith({ 'PUT /api/articles/price-settings': [200, { ...settings, repriced: 4 }] })
    await wrapper.get('input[aria-label="Factor voor Leverancier A"]').setValue('1,5')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    // The server replaces the whole list, so the factor that was already there goes along.
    expect(calls.sent('PUT /api/articles/price-settings')).toMatchObject({ default_factor: '1.85', categories: [{ id: ids.sub, factor: '2.1' }], suppliers: [{ id: ids.supplier, factor: '1.5' }] })
    expect(wrapper.text()).toContain('Gewijzigde factorprijzen staan als voorstel bij Prijzen na te kijken.')
  })

  it('shows a refused default factor at the field', async () => {
    const { wrapper } = await mountWith({ 'PUT /api/articles/price-settings': [422, { message: 'x', errors: { default_factor: ['De factor moet groter dan 0 zijn.'] } }] })
    await wrapper.findAll('input')[0]?.setValue('0')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('De factor moet groter dan 0 zijn.')
  })

  it('shows an unmapped list error in general', async () => {
    const { wrapper } = await mountWith({ 'PUT /api/articles/price-settings': [422, { message: 'x', errors: { 'categories.0.factor': ['Ongeldige factor.'] } }] })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Ongeldige factor.')
  })

  it('disables saving without the right beheer', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['voorraad'] }] }))
    const { wrapper } = await mountWith()
    expect(wrapper.text()).toContain('Alleen een beheerder kan de factoren wijzigen.')
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined()
    expect(wrapper.findAll('input')[0]?.attributes('disabled')).toBeDefined()
  })

  it('lists the factor overview with margins and dashes', async () => {
    const { wrapper } = await mountWith()
    const text = wrapper.text()
    expect(text).toContain('Geen inkoopprijs')
    expect(text).toContain('45,9%')
    expect(text).toContain('–')
  })

  it('downloads the overview as Excel', async () => {
    const save = vi.fn()
    vi.doMock('@/utils/save-file', () => ({ saveFile: save }))
    const { wrapper, calls } = await mountWith({ 'GET /api/articles/price-overview/export': [200, 'x'] })
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Exporteer naar Excel')
    await button?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/articles/price-overview/export')
    vi.doUnmock('@/utils/save-file')
  })

  it('keeps the form when only the overview fails', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles/price-overview': [500, { message: 'stuk' }] })
    expect(wrapper.text()).toContain('12 artikelen volgen de factor')
    expect(wrapper.text()).toContain('Het overzicht kon niet worden geladen.')
    expect(wrapper.text()).not.toContain('Geen artikelen die de factor volgen.')
  })

  it('names and marks the row with a wrong factor (Melding: TAK-0525)', async () => {
    const { wrapper } = await mountWith({ 'PUT /api/articles/price-settings': [422, { message: 'x', errors: { 'categories.0.factor': ['Een factor is een getal van 0,1 tot en met 50.'] } }] })
    await wrapper.get('input[aria-label^="Factor voor Beregening > Sproeiers"], input[aria-label*="Sproeiers"]').setValue('185')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('input[aria-label*="Sproeiers"]').attributes('aria-invalid')).toBe('true')
    expect(wrapper.get('input[aria-label="Factor voor Leverancier A"]').attributes('aria-invalid')).not.toBe('true')
    expect(wrapper.text()).toMatch(/Sproeiers: Een factor is een getal/)
  })

  it('shows the factors somebody else saved meanwhile and keeps the typed ones (Melding: TAK-0525)', async () => {
    const { wrapper } = await mountWith()
    await wrapper.get('input[aria-label="Factor voor Leverancier A"]').setValue('1,6')
    const theirs = { ...settings, version: 'v2', categories: [{ id: ids.sub, factor: '2.4000' }] }
    stubFetch({ ...baseRoutes, 'PUT /api/articles/price-settings': [409, { message: 'De factoren zijn intussen gewijzigd.', code: 'changed' }], 'GET /api/articles/price-settings': [200, theirs] })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('intussen gewijzigd')
    expect((wrapper.get('input[aria-label*="Sproeiers"]').element as HTMLInputElement).value).toBe('2,4')
    expect((wrapper.get('input[aria-label="Factor voor Leverancier A"]').element as HTMLInputElement).value).toBe('1,6')

    stubFetch({ ...baseRoutes, 'PUT /api/articles/price-settings': [200, theirs] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    const put = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toMatchObject({ version: 'v2', categories: [{ id: ids.sub, factor: '2.4' }], suppliers: [{ id: ids.supplier, factor: '1.6' }] })
  })
})
