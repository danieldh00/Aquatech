import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { cellText, horsepowerFromKw, isHorsepower } from '@/api/specifications'
import { stubFetch } from '@/__tests__/fake-api'

import ArticleSpecifications from '../ArticleSpecifications.vue'

const groupId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const subId = '0193a1c2-7d4e-7f00-8a00-0000000a0002'
const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const kwId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const pkId = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const voltId = '0193a1c2-7d4e-7f00-8a00-0000000e0003'

/** A category row as the server sends it. */
function attribute(id: string, name: string, unit: string, extra: Record<string, unknown> = {}) {
  return {
    id, name, type: 'getal', unit, choices: [], multiple: false, position: 0, required: false, filter: false, filter_position: 0,
    filter_mode: 'range', filter_step: null, own: true, source_category_id: categoryId, ...extra,
  }
}

const grid = (subValues: Record<string, string[]> = {}, groupValues: Record<string, string[]> = { [voltId]: ['230'] }) => ({
  category_id: categoryId,
  attributes: [attribute(kwId, 'Vermogen', 'kW'), attribute(pkId, 'Vermogen', 'pk'), attribute(voltId, 'Spanning', 'V', { required: true })],
  group: { id: groupId, code: 'EB.DW', name: 'Ebara DW', label: '', values: groupValues },
  rows: [{ id: subId, code: 'EB.DW.1', name: 'Ebara DW 0,37', label: '0,37 kW', values: subValues }],
})

describe('specification helpers', () => {
  it('turns kW into pk with two decimals and a Dutch comma', () => {
    expect(horsepowerFromKw('0,37')).toBe('0,5')
    expect(horsepowerFromKw('0,55')).toBe('0,75')
    expect(horsepowerFromKw('abc')).toBe('')
    expect(isHorsepower({ type: 'getal', unit: 'PK' })).toBe(true)
  })

  it('shows stored values the Dutch way', () => {
    expect(cellText({ type: 'getal' }, ['0.37'])).toBe('0,37')
    expect(cellText({ type: 'janee' }, ['ja'])).toBe('Ja')
    expect(cellText({ type: 'keuzelijst' }, ['1"', '5/4"'])).toBe('1"; 5/4"')
  })
})

describe('ArticleSpecifications', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the group row as placeholder, fills pk from kW and sends only changed cells', async () => {
    stubFetch({
      [`GET /api/articles/${groupId}/specs`]: [200, grid()],
      [`PUT /api/articles/${groupId}/specs`]: [200, grid({ [kwId]: ['0.37'], [pkId]: ['0.5'] })],
    })
    const bodies: unknown[] = []
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return realFetch(input, init)
    })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Gelijk voor alle varianten')
    const subVolt = wrapper.get(`#spec-${subId}-${voltId}`)
    expect(subVolt.attributes('placeholder')).toBe('230')
    expect(subVolt.classes()).not.toContain('spec-grid__input--missing')

    const subKw = wrapper.get(`#spec-${subId}-${kwId}`)
    await subKw.setValue('0,37')
    await subKw.trigger('change')
    expect((wrapper.get(`#spec-${subId}-${pkId}`).element as HTMLInputElement).value).toBe('0,5')

    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toEqual({ cells: { [subId]: { [kwId]: '0,37', [pkId]: '0,5' } } })
    expect(wrapper.text()).toContain('De specificaties zijn opgeslagen.')
  })

  it('marks a required cell that is empty and inherits nothing', async () => {
    const data = grid({}, {})
    stubFetch({ [`GET /api/articles/${groupId}/specs`]: [200, data] })
    const wrapper = mount(ArticleSpecifications, { props: { articleId: groupId } })
    await flushPromises()
    expect(wrapper.get(`#spec-${subId}-${voltId}`).classes()).toContain('spec-grid__input--missing')
  })
})
