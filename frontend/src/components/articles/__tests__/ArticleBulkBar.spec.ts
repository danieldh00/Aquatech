import { mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import type { ArticleSummary, Catalogue } from '@/api/articles'

import ArticleBulkBar from '../ArticleBulkBar.vue'
import { signIn } from '@/__tests__/fake-api'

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

beforeEach(() => signIn())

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

  it('has one Bulk bewerken button plus labels and clear, and no separate price or archive buttons', () => {
    const wrapper = mount(ArticleBulkBar, { props: { selected: [row(ids[0] ?? '')], catalogue }, attachTo: document.body })
    const labels = wrapper.findAll('.article-bulk button').map((candidate) => candidate.text())
    expect(labels).toEqual(['Bulk bewerken', 'Etiketten printen', 'Voorraad boeken', 'Onder hoofdproduct zetten', 'Groepen samenvoegen', 'Selectie wissen'])
  })

  it('hides Groepen samenvoegen without the right for it (TAK-0391)', async () => {
    await signIn(['artikelen.inzien', 'artikelen.bewerken'])
    const wrapper = mount(ArticleBulkBar, { props: { selected: [row(ids[0] ?? '')], catalogue }, attachTo: document.body })
    const labels = wrapper.findAll('.article-bulk button').map((candidate) => candidate.text())
    expect(labels).toEqual(['Etiketten printen', 'Onder hoofdproduct zetten', 'Selectie wissen'])
  })

  it('emits clear', async () => {
    const wrapper = mount(ArticleBulkBar, { props: { selected: [row(ids[0] ?? '')], catalogue }, attachTo: document.body })
    await button(wrapper, 'Selectie wissen').trigger('click')
    expect(wrapper.emitted('clear')).toHaveLength(1)
  })

  it('can merge groups only when at least two article groups are chosen', async () => {
    const wrapper = mount(ArticleBulkBar, { props: { selected: [row(ids[0] ?? '', true), row(ids[1] ?? '')], catalogue }, attachTo: document.body })
    expect(button(wrapper, 'Groepen samenvoegen').attributes('disabled')).toBeDefined()
    await wrapper.setProps({ selected: [row(ids[0] ?? '', true), row(ids[1] ?? '', true)] })
    expect(button(wrapper, 'Groepen samenvoegen').attributes('disabled')).toBeUndefined()
  })

  it('cannot print labels for article groups only', () => {
    const wrapper = mount(ArticleBulkBar, { props: { selected: [row(ids[0] ?? '', true)], catalogue }, attachTo: document.body })
    expect(button(wrapper, 'Etiketten printen').attributes('disabled')).toBeDefined()
  })
})
