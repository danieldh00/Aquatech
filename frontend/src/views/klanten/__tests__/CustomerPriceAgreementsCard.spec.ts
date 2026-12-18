import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { parsePercent, splitCodes } from '@/api/price-agreements'

import CustomerPriceAgreementsCard from '../prijsafspraken/CustomerPriceAgreementsCard.vue'

const CUSTOMER = '0193a1c2-7d4e-7f00-8a00-00000000a001'
const LEIDINGEN = '0193a1c2-7d4e-7f00-8a00-00000000c001'
const GROUP_M = '0193a1c2-7d4e-7f00-8a00-00000000d001'

const catalogue = {
  categories: [{ id: LEIDINGEN, parent_id: null, level: 1, name: 'Leidingen', sort: 0, price_factor: null, archived: false, article_count: 0 }],
  brands: [], kinds: [], units: [], suppliers: [], vat_rates: [21],
  kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

const card = {
  price_group_id: GROUP_M,
  groups: [{ id: GROUP_M, name: 'Installateur M' }],
  agreements: [{
    id: '0193a1c2-7d4e-7f00-8a00-00000000e001', target: 'artikel', category_id: null, article_id: '0193a1c2-7d4e-7f00-8a00-00000000f001',
    article_code: 'WC-5915', article_name: 'Rainbird 5004+', kind: 'netto', value_bp: null, net_price_cents: 1250,
    project: 'Project Ede', valid_until: '2027-03-31', note: null, expired: false, group_bp: null, group_price_cents: 1442,
  }],
}

async function mountWith(routes: Routes) {
  stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], [`GET /api/customers/${CUSTOMER}/price-agreements`]: [200, card], ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(CustomerPriceAgreementsCard, { props: { customerId: CUSTOMER }, attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function bodyOf(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  return JSON.parse(call?.[1]?.body as string)
}

describe('customer price agreement helpers', () => {
  it('reads percentages and codes', () => {
    expect(parsePercent('12,5', 9000)).toBe(1250)
    expect(parsePercent('95', 9000)).toBeNull()
    expect(parsePercent('95', 10000)).toBe(9500)
    expect(parsePercent('', 9000)).toBeNull()
    expect(splitCodes('wc-5915, WC-5919\nwc-5915')).toEqual(['WC-5915', 'WC-5919'])
  })
})

describe('CustomerPriceAgreementsCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the agreement with the group comparison and saves a new category agreement', async () => {
    const { wrapper, fetchSpy } = await mountWith({ [`PUT /api/customers/${CUSTOMER}/price-agreements`]: [200, card] })
    expect(wrapper.text().replace(/\s/g, ' ')).toContain('€ 14,42')
    expect((wrapper.get('input[aria-label="Artikelcode"]').element as HTMLInputElement).value).toBe('WC-5915')
    await wrapper.findAll('button').find((button) => button.text() === '+ Afspraak')?.trigger('click')
    const selects = wrapper.findAll('select[aria-label="Categorie"]')
    await selects[selects.length - 1]?.setValue(LEIDINGEN)
    const values = wrapper.findAll('input[aria-label="Waarde"]')
    await values[values.length - 1]?.setValue('22')
    await wrapper.get('form.agreements').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'PUT')).toEqual({
      price_group_id: GROUP_M,
      agreements: [
        { category_id: null, article_code: 'WC-5915', kind: 'netto', value_bp: null, net_price_cents: 1250, project: 'Project Ede', valid_until: '2027-03-31', note: null },
        { category_id: LEIDINGEN, article_code: null, kind: 'korting', value_bp: 2200, net_price_cents: null, project: null, valid_until: null, note: null },
      ],
    })
    expect(wrapper.text()).toContain('opgeslagen')
  })

  it('refuses a missing value before saving', async () => {
    const { wrapper, fetchSpy } = await mountWith({})
    await wrapper.findAll('button').find((button) => button.text() === '+ Afspraak')?.trigger('click')
    await wrapper.get('form.agreements').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Een korting is 0,01 tot 90%')
    expect((fetchSpy.mock.calls as [string, RequestInit | undefined][]).some(([, init]) => init?.method === 'PUT')).toBe(false)
  })

  it('checks prices and marks a surcharge and a price below cost', async () => {
    const { wrapper } = await mountWith({
      [`POST /api/customers/${CUSTOMER}/price-check`]: [200, { lines: [
        { article_id: '0193a1c2-7d4e-7f00-8a00-00000000f002', code: 'WC-5919', name: 'Rainbird 1804', gross_cents: 329, price_cents: 362, source: 'prijsgroep', source_label: 'Prijsgroep (Overig +10%)', surcharge: true, cost_cents: 400, margin_bp: -1050, below_cost: true },
      ], missing: ['NOPE'] }],
    })
    await wrapper.get('form.check input').setValue('wc-5919 nope')
    await wrapper.get('form.check').trigger('submit')
    await flushPromises()
    expect(wrapper.text().replace(/\s+/g, ' ')).toContain('€ 3,62 (opslag)')
    expect(wrapper.text()).toContain('Prijsgroep (Overig +10%)')
    expect(wrapper.text()).toContain('onder kostprijs')
    expect(wrapper.text()).toContain('Niet gevonden: NOPE')
  })
})
