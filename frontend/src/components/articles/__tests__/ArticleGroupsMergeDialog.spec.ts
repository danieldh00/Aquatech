import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import ArticleGroupsMergeDialog from '../ArticleGroupsMergeDialog.vue'
import { article, ids } from './fixtures'

const small = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const second = '0193a1c2-7d4e-7f00-8a00-0000000000b2'
const third = '0193a1c2-7d4e-7f00-8a00-0000000000b3'

const groups = [
  { id: ids.group, code: 'WC-64-2', name: 'Knie x tyleen' },
  { id: ids.article, code: 'WC-64', name: 'Knie \\" x tyleen' },
]

const sub = (id: string, code: string, value: string) => ({ id, code, name: `Sub ${code}`, manufacturer_code: '', sub_values: { Variant: value }, sale_price_cents: 100, archived: false })

const answers: Routes = {
  [`GET /api/articles/${ids.group}`]: [200, article({ id: ids.group, code: 'WC-64-2', is_group: true, sub_items: [sub(third, 'WC-64-2-25', '25')] })],
  [`GET /api/articles/${ids.article}`]: [200, article({ id: ids.article, code: 'WC-64', is_group: true, sub_items: [sub(small, 'WC-64-16', '16'), sub(second, 'WC-64-20', '20')] })],
}

async function mountOpen() {
  const wrapper = mount(ArticleGroupsMergeDialog, { props: { groups, open: false }, attachTo: document.body })
  await wrapper.setProps({ open: true })
  await flushPromises()
  return wrapper
}

const values = (wrapper: Awaited<ReturnType<typeof mountOpen>>) => wrapper.findAll('input[aria-label^="Optiewaarde"]').map((input) => (input.element as HTMLInputElement).value)

describe('ArticleGroupsMergeDialog', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('keeps the group with most sub-articles by default and lists its sub-articles first', async () => {
    stubFetch({ ...answers })
    const wrapper = await mountOpen()
    expect((wrapper.find('input[type="radio"]:checked').element.closest('label') as HTMLElement).textContent).toContain('WC-64 ')
    expect(values(wrapper)).toEqual(['16', '20', '25'])
    expect(wrapper.text()).toContain('1 subartikel gaat naar WC-64')
  })

  it('keeps the given group by default, even with fewer sub-articles', async () => {
    stubFetch({ ...answers })
    const wrapper = mount(ArticleGroupsMergeDialog, { props: { groups, preferredKeepId: ids.group, open: false }, attachTo: document.body })
    await wrapper.setProps({ open: true })
    await flushPromises()
    expect((wrapper.find('input[type="radio"]:checked').element.closest('label') as HTMLElement).textContent).toContain('WC-64-2 ')
    expect(values(wrapper)).toEqual(['25', '16', '20'])
  })

  it('puts the sub-articles of the other group first when that group is chosen', async () => {
    stubFetch({ ...answers })
    const wrapper = await mountOpen()
    await wrapper.findAll('input[type="radio"]')[0]?.setValue(true)
    expect(values(wrapper)).toEqual(['25', '16', '20'])
  })

  it('blocks a duplicate option value until it is changed', async () => {
    stubFetch({ ...answers })
    const wrapper = await mountOpen()
    const inputs = wrapper.findAll('input[aria-label^="Optiewaarde"]')
    await inputs[2]?.setValue('16')
    expect(wrapper.text()).toContain('komt dubbel voor')
    const merge = wrapper.findAll('button').filter((button) => button.text() === 'Samenvoegen').pop()
    expect(merge?.attributes('disabled')).toBeDefined()
    await inputs[2]?.setValue('25')
    expect(merge?.attributes('disabled')).toBeUndefined()
  })

  it('sends the order and values and reports the result', async () => {
    const calls = stubFetch({ ...answers, 'POST /api/articles/merge-groups': [200, { id: ids.article, code: 'WC-64', moved: 1, archived: ['WC-64-2'] }] })
    const wrapper = await mountOpen()
    await wrapper.findAll('button').filter((button) => button.text() === 'Samenvoegen').pop()?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/merge-groups')
    expect(wrapper.emitted('done')?.[0]?.[0]).toBe('1 subartikel toegevoegd aan WC-64. WC-64-2 is gearchiveerd.')
  })

  it('shows the server message when merging is refused', async () => {
    stubFetch({ ...answers, 'POST /api/articles/merge-groups': [422, { message: 'x', errors: { values: ['De optiewaarde 16 komt twee keer voor.'] } }] })
    const wrapper = await mountOpen()
    await wrapper.findAll('button').filter((button) => button.text() === 'Samenvoegen').pop()?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De optiewaarde 16 komt twee keer voor.')
    expect(wrapper.emitted('done')).toBeUndefined()
  })
})
