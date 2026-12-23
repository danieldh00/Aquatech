import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn } from '@/__tests__/fake-api'

import SpecificatiesView from '../SpecificatiesView.vue'

const first = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const second = '0193a1c2-7d4e-7f00-8a00-0000000000c2'
const attributeId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const newId = '0193a1c2-7d4e-7f00-8a00-0000000000b2'

const category = (id: string, name: string) => ({ id, parent_id: null, level: 2, name, sort: 1, price_factor: null, archived: false, article_count: 0 })
const catalogue = {
  categories: [category(first, 'Pompen'), category(second, 'Sproeiers')],
  brands: [], kinds: [], units: [], suppliers: [], vat_rates: [21],
  kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}
const attribute = (id: string, name: string) => ({ id, name, type: 'getal', unit: '', choices: [], multiple: false })
const specRow = (categoryId: string, name: string) => ({
  ...attribute(attributeId, name), position: 0, required: false, filter: false, filter_position: 0, filter_mode: 'range', filter_step: null, own: true, source_category_id: categoryId,
})
const json = (data: unknown): Response => new Response(JSON.stringify(data), { status: 200 })

async function choose(wrapper: VueWrapper, id: string): Promise<void> {
  await wrapper.findAll('select')[0]?.setValue(id)
}

const press = async (wrapper: VueWrapper, label: string): Promise<void> => {
  await wrapper.findAll('button').filter((candidate) => candidate.text() === label).pop()?.trigger('click')
  await flushPromises()
}

describe('SpecificatiesView', () => {
  beforeEach(async () => {
    await signIn()
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
    document.cookie = 'XSRF-TOKEN=test'
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('ignores a slow answer for the category that was chosen before (TAK-0391)', async () => {
    let answerFirst: (response: Response) => void = () => undefined
    vi.stubGlobal('fetch', (url: string) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json(catalogue))
      if (url.endsWith('/spec-attributes')) return Promise.resolve(json({ attributes: [] }))
      if (url.includes(first)) return new Promise<Response>((resolve) => { answerFirst = resolve })
      return Promise.resolve(json({ category_id: second, attributes: [specRow(second, 'Straal')] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    expect(wrapper.findAll('button').find((candidate) => candidate.text() === 'Opslaan')?.attributes('disabled')).toBeDefined()
    await choose(wrapper, second)
    await flushPromises()
    answerFirst(json({ category_id: first, attributes: [specRow(first, 'Toerental')] }))
    await flushPromises()
    expect(wrapper.text()).toContain('Straal')
    expect(wrapper.text()).not.toContain('Toerental')
  })

  it('keeps unsaved rows of the category when a new kenmerk is made (TAK-0391)', async () => {
    let made = false
    vi.stubGlobal('fetch', (url: string, init?: RequestInit) => {
      if (url.endsWith('/catalogue')) return Promise.resolve(json(catalogue))
      if (url.endsWith('/spec-attributes')) {
        if (init?.method === 'POST') {
          made = true
          return Promise.resolve(json(attribute(newId, 'Druk')))
        }
        const usage = { categories: 0, articles: 0 }
        return Promise.resolve(json({ attributes: [{ ...attribute(attributeId, 'Vermogen'), ...usage }, ...(made ? [{ ...attribute(newId, 'Druk'), ...usage }] : [])] }))
      }
      return Promise.resolve(json({ category_id: first, attributes: [specRow(first, 'Vermogen')] }))
    })
    const wrapper = mount(SpecificatiesView, { attachTo: document.body })
    await flushPromises()
    await choose(wrapper, first)
    await flushPromises()
    const required = () => wrapper.get('.specs__row input[type="checkbox"]')
    await required().setValue(true)
    await press(wrapper, '+ Kenmerk')
    await wrapper.get('dialog input').setValue('Druk')
    await wrapper.get('dialog form').trigger('submit')
    await flushPromises()
    expect(made).toBe(true)
    expect((required().element as HTMLInputElement).checked).toBe(true)
  })
})
