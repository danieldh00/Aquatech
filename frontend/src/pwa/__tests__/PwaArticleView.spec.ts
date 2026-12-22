import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, routeFetcher, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import { pwaRoutes } from '../router'
import PwaArticleView from '../views/PwaArticleView.vue'
import PwaStartView from '../views/PwaStartView.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const orderId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'

/** An article as /api/articles/{id} gives it, with stock and a preferred supplier. */
const article = {
  id: articleId, code: '073018', name: 'Druppelslang 16mm 100m', unit: 'rol', ean: null, category_id: null, sub_group_id: null,
  is_group: false, group_id: null, sub_items_count: 0, cost_price_cents: 1420, sale_price_cents: 3302, price_mode: 'vast', archived: false,
  stock: { on_hand: '412', reserved: '0', available: '412', min_qty: '0', location: 'A-03-2', below_minimum: false },
  shop_published: true,
  description: null, notes: null, main_group_id: null, options: null, sub_values: {}, vat_rate: 21, revenue_group: null, business_price_cents: null,
  price_factor: null, weight_grams: null, unit_content: null, stock_managed: true, stock_display: 'auto', stock_display_days: null, specifications: null,
  price: { factor: null, source: null, factor_price_cents: null, margin_pct: null }, group: null, aliases: [],
  suppliers: [{ supplier_id: supplierId, supplier_name: 'Irriplast CY', supplier_sku: null, cost_price_cents: 1420, order_qty: null, lead_days: null, lead_days_min: null, preferred: true, supplier_product_name: '', supplier_note: '', packs: [] }],
  packagings: [], stock_split: [], stock_loose: null, sub_items: [],
}

async function signIn(rights: string[], routes: Routes) {
  resetSessionForTests()
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights.filter((right) => !right.startsWith('mobiel.')), ...rights], modules: {} }] }))
  const calls: string[] = []
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', routeFetcher(routes, calls))
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push('/')
  await router.isReady()
  return { router, calls }
}

describe('PwaArticleView', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('says so and asks nothing without the right Mobiele app: artikel', async () => {
    const { router, calls } = await signIn(['mobiel.app'], {})
    const wrapper = mount(PwaArticleView, { props: { id: articleId }, global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('geen toegang tot het artikelscherm')
    expect(calls).toEqual([])
  })

  it('shows stock, what is on the way, prices, supplier and location', async () => {
    const { router } = await signIn(['mobiel.app', 'mobiel.artikelen', 'mobiel.inkoop'], {
      [`GET /api/articles/${articleId}`]: [200, article],
      [`GET /api/purchasing/articles/${articleId}/incoming`]: [200, { open: '120', orders: [{ id: orderId, number: 'IO2026-0041', expected_on: '2027-01-06', open: '120' }] }],
    })
    const wrapper = mount(PwaArticleView, { props: { id: articleId }, global: { plugins: [router] } })
    await flushPromises()
    const text = wrapper.text()
    expect(text).toContain('073018')
    expect(text).toContain('412')
    expect(text).toContain('onderweg · IO2026-0041')
    expect(text).toContain('Irriplast CY')
    expect(text).toContain('A-03-2')
    expect(text).toContain('14,20')
    // Only screens of the mobile app: nothing opens the pc or the webshop.
    expect(wrapper.findAll('a').some((link) => (link.attributes('href') ?? '').startsWith('/app') || (link.attributes('href') ?? '').startsWith('/zoeken'))).toBe(false)
  })
})

describe('PwaStartView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists Aandacht nodig and Recent vastgelegd for a role with Mobiele app: inkoop', async () => {
    const { router } = await signIn(['mobiel.app', 'mobiel.inkoop'], {
      'GET /api/purchasing/attention': [200, {
        attention: [{ kind: 'not_confirmed', title: 'Leverdatum nog niet bevestigd', meta: 'IO2026-0044 · Irriplast · besteld 05-12 · 8 dagen geen reactie', order_id: orderId, shipment_id: null }],
        recent: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000d1', kind: 'gesprek', topic: 'nieuwe_datum', channel: 'whatsapp', body: 'goods ready 18/12', occurred_at: '2026-12-13T13:02:00Z', by: 'Justin', supplier: 'Irriplast', order_id: orderId, order_number: 'IO2026-0041' }],
      }],
    })
    const wrapper = mount(PwaStartView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Aandacht nodig')
    expect(wrapper.text()).toContain('Leverdatum nog niet bevestigd')
    expect(wrapper.text()).toContain('Irriplast – "goods ready 18/12"')
    expect(wrapper.find(`a[href="/inkooporders/${orderId}"]`).exists()).toBe(true)
  })

  it('asks nothing about purchasing without that part', async () => {
    const { router, calls } = await signIn(['mobiel.app'], {})
    mount(PwaStartView, { global: { plugins: [router] } })
    await flushPromises()
    expect(calls).toEqual([])
  })
})
