import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { ArticleSummary, Catalogue } from '@/api/articles'

import ArticleBulkBar from '../ArticleBulkBar.vue'

const ids = ['0193a1c2-7d4e-7f00-8a00-0000000000d1', '0193a1c2-7d4e-7f00-8a00-0000000000d2', '0193a1c2-7d4e-7f00-8a00-0000000000d3']
const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000000e1'

function row(id: string, isGroup = false): ArticleSummary {
  return {
    id,
    code: `A-${id.slice(-1)}`,
    name: 'Artikel',
    unit: 'stuk',
    ean: null,
    category_id: null,
    sub_group_id: null,
    is_group: isGroup,
    group_id: null,
    sub_items_count: 0,
    cost_price_cents: null,
    sale_price_cents: null,
    price_mode: 'fixed',
    archived: false,
  }
}

const catalogue: Catalogue = {
  categories: [{ id: categoryId, parent_id: null, level: 2, name: 'Sproeiers', sort: 1, price_factor: null, archived: false, article_count: 0 }],
  brands: [],
  kinds: [],
  units: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000f1', name: 'meter' }],
  suppliers: [],
  vat_rates: [21],
  kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'nearest' },
}

function button(wrapper: VueWrapper, label: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === label)
  if (!found) throw new Error(`Geen knop "${label}"`)
  return found
}

describe('ArticleBulkBar', () => {
  beforeEach(() => {
    // jsdom has no modal dialog support.
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows nothing without a selection and does not count article groups as articles', async () => {
    const wrapper = mount(ArticleBulkBar, { props: { selected: [], catalogue }, attachTo: document.body })
    expect(wrapper.find('.article-bulk').exists()).toBe(false)
    await wrapper.setProps({ selected: [row(ids[0] ?? ''), row(ids[1] ?? '', true)] })
    expect(wrapper.text()).toContain('1 artikel gekozen (+ 1 artikelgroep)')
  })

  it('archives the selection and reports what was left alone', async () => {
    const calls = stubFetch({ 'POST /api/articles/bulk': [200, { action: 'archive', done: 1, blocked: [{ id: ids[1], code: 'A-2', name: 'Artikel', reason: 'Nog actieve subartikelen.' }] }] })
    const wrapper = mount(ArticleBulkBar, { props: { selected: [row(ids[0] ?? ''), row(ids[1] ?? '')], catalogue }, attachTo: document.body })
    await button(wrapper, 'Archiveren').trigger('click')
    await flushPromises()
    expect(calls).toEqual(['POST /api/articles/bulk'])
    expect(wrapper.text()).toContain('1 artikel aangepast.')
    expect(wrapper.text()).toContain('Nog actieve subartikelen.')
    expect(wrapper.emitted('done')).toHaveLength(1)
  })

  it('restores articles and shows an error from the server', async () => {
    stubFetch({ 'POST /api/articles/bulk': [422, { message: 'Mislukt.' }] })
    const wrapper = mount(ArticleBulkBar, { props: { selected: [row(ids[0] ?? '')], catalogue }, attachTo: document.body })
    await button(wrapper, 'Uit archief halen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Er ging iets mis')
    expect(wrapper.emitted('done')).toBeUndefined()
  })

  it('sends only the fields changed in the edit dialog', async () => {
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', (_url: string, init?: RequestInit) => {
      bodies.push(JSON.parse(init?.body as string))
      return Promise.resolve(new Response(JSON.stringify({ action: 'set', done: 1, blocked: [] }), { status: 200 }))
    })
    document.cookie = 'XSRF-TOKEN=test'
    const wrapper = mount(ArticleBulkBar, { props: { selected: [row(ids[0] ?? '')], catalogue }, attachTo: document.body })
    await button(wrapper, 'Bulk bewerken').trigger('click')
    const selects = document.body.querySelectorAll('select')
    expect(selects.length).toBeGreaterThanOrEqual(3)
    const [categorySelect, unitSelect, stockSelect] = Array.from(selects)
    if (!categorySelect || !unitSelect || !stockSelect) throw new Error('selects missing')
    categorySelect.value = categoryId
    categorySelect.dispatchEvent(new Event('change'))
    unitSelect.value = 'meter'
    unitSelect.dispatchEvent(new Event('change'))
    stockSelect.value = 'no'
    stockSelect.dispatchEvent(new Event('change'))
    await flushPromises()
    const save = Array.from(document.body.querySelectorAll('button')).find((candidate) => candidate.textContent.trim() === 'Doorvoeren')
    if (!save) throw new Error('save missing')
    save.click()
    await flushPromises()
    expect(bodies[0]).toMatchObject({ action: 'set', category_id: categoryId, unit: 'meter', stock_managed: false })
  })
})
