import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import type { Category } from '@/api/articles'

import CategoryMergeDialog from '../CategoryMergeDialog.vue'

const id = (suffix: number) => `0193a1c2-7d4e-7f00-8a00-00000000010${String(suffix)}`

const category = (number: number, name: string, parent: number | null, level: number): Category => ({
  id: id(number), parent_id: parent === null ? null : id(parent), level, name, sort: number, price_factor: null, archived: false, article_count: 0,
})

const all = [category(1, 'Unidelta', null, 1), category(2, 'Unidelta tyleenkoppelingen', 1, 2), category(3, 'Knie', 1, 2), category(4, 'T-stuk', 1, 2), category(5, 'Knie 90', 3, 3)]

const preview = {
  target: { id: id(2), name: 'Unidelta tyleenkoppelingen' },
  removed: [{ id: id(3), name: 'Knie' }, { id: id(4), name: 'T-stuk' }],
  moved: [{ id: id(5), name: 'Knie 90' }],
  groups: 3,
  articles: 1,
  rules: 2,
}

async function mountOpen() {
  const wrapper = mount(CategoryMergeDialog, { props: { selected: all.filter((row) => row.name === 'Knie' || row.name === 'T-stuk'), categories: all, open: false }, attachTo: document.body })
  await wrapper.setProps({ open: true })
  await flushPromises()
  return wrapper
}

describe('CategoryMergeDialog', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('does not offer the chosen categories or their subcategories as target', async () => {
    stubFetch({})
    const wrapper = await mountOpen()
    const options = wrapper.findAll('option').map((option) => option.text())
    expect(options).toContain('Unidelta › Unidelta tyleenkoppelingen')
    expect(options.some((label) => label.endsWith('› Knie') || label.endsWith('› T-stuk') || label.endsWith('› Knie 90'))).toBe(false)
  })

  it('starts with the common parent and shows the preview', async () => {
    const calls = stubFetch({ 'POST /api/articles/categories/merge/preview': [200, preview] })
    const wrapper = await mountOpen()
    // The common parent "Unidelta" is the proposal.
    expect((wrapper.find('select').element as HTMLSelectElement).value).toBe(id(1))
    await wrapper.find('select').setValue(id(2))
    await flushPromises()
    expect(calls).toContain('POST /api/articles/categories/merge/preview')
    expect(wrapper.text()).toContain('3 hoofdproducten en 1 artikel gaan naar Unidelta tyleenkoppelingen')
    expect(wrapper.text()).toContain('Knie 90')
    expect(wrapper.text()).toContain('2 regels')
  })

  it('merges and reports what moved', async () => {
    const calls = stubFetch({
      'POST /api/articles/categories/merge/preview': [200, preview],
      'POST /api/articles/categories/merge': [200, { removed: 2, groups: 3, articles: 1, target: 'Unidelta tyleenkoppelingen' }],
    })
    const wrapper = await mountOpen()
    await wrapper.find('select').setValue(id(2))
    await flushPromises()
    await wrapper.findAll('button').filter((button) => button.text() === 'Samenvoegen').pop()?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/categories/merge')
    expect(wrapper.emitted('done')?.[0]?.[0]).toBe('2 categorieën zijn samengevoegd met Unidelta tyleenkoppelingen: 3 hoofdproducten en 1 artikel verplaatst.')
  })

  it('shows the refusal of the preview at the target field and keeps merging disabled', async () => {
    stubFetch({ 'POST /api/articles/categories/merge/preview': [422, { message: 'x', errors: { target: ['Artikelen horen bij een categorie van niveau 2 of dieper. Kies een diepere categorie als doel.'] } }] })
    const wrapper = await mountOpen()
    await wrapper.find('select').setValue(id(1))
    await flushPromises()
    expect(wrapper.text()).toContain('niveau 2 of dieper')
    expect(wrapper.findAll('button').filter((button) => button.text() === 'Samenvoegen').pop()?.attributes('disabled')).toBeDefined()
  })
})
