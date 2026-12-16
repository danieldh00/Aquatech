import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleToGroupDialog from '../ArticleToGroupDialog.vue'
import { article, ids } from './fixtures'

const articles = [
  { id: ids.article, code: 'UD.KBI.20', name: 'Koppeling 20 mm', sale_price_cents: 250 },
  { id: ids.packaging, code: 'UD.KBI.25', name: 'Koppeling 25 mm', sale_price_cents: 150 },
]

function mountDialog() {
  return mount(ArticleToGroupDialog, { props: { articles, open: false }, attachTo: document.body })
}

describe('ArticleToGroupDialog', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('proposes variant names and sorts by price', async () => {
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    const names = () => wrapper.findAll('input[aria-label^="Variantnaam"]').map((input) => (input.element as HTMLInputElement).value)
    expect(names()).toEqual(['20 mm', '25 mm'])
    await wrapper.findAll('button').find((button) => button.text() === 'Sorteer op prijs')?.trigger('click')
    expect(names()).toEqual(['25 mm', '20 mm'])
  })

  it('refuses a new main product without a name', async () => {
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').at(-1)?.trigger('click')
    expect(wrapper.text()).toContain('Vul de naam en de code')
  })

  it('creates the group in the chosen order', async () => {
    const calls = stubFetch({ 'POST /api/articles/merge': [200, article({ id: ids.group, is_group: true })] })
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    const name = wrapper.findAll('input').find((input) => input.element.value === '' && !input.attributes('aria-label'))
    await name?.setValue('Koppelingen')
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').at(-1)?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/merge')
    expect(wrapper.emitted('done')?.[0]?.[1]).toBe(ids.group)
  })
})
