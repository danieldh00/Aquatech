import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn } from '@/__tests__/fake-api'
import type { Article } from '@/api/articles'

import ArticlePicker from '../ArticlePicker.vue'
import ArticleSubItemsMoveDialog from '../ArticleSubItemsMoveDialog.vue'
import { article, ids } from './fixtures'

const sub = (id: string, code: string, value: string) => ({ id, code, name: `Pomp ${value}`, manufacturer_code: '', sub_values: { Type: value }, sale_price_cents: 100, archived: false })
const rows = [sub(ids.article, 'P.9', '4/9'), sub(ids.packaging, 'P.15', '4/15')]
const group = article({ id: ids.group, code: 'P', name: 'Pomp', is_group: true, options: [{ name: 'Type', values: [] }], sub_items: rows }) as unknown as Article
const otherId = '00000000-0000-4000-8000-000000000031'

function server(refuse = false) {
  const posts: { path: string; body: unknown }[] = []
  vi.stubGlobal('fetch', vi.fn((path: string, init: RequestInit = {}) => {
    if (init.method === 'POST') {
      posts.push({ path, body: JSON.parse(init.body as string) })
      if (refuse) return Promise.resolve(Response.json({ message: 'x', errors: { values: ['De waarde 4/9 komt twee keer voor.'] } }, { status: 422 }))
    }
    return Promise.resolve(Response.json(article({ id: otherId, code: 'Q', is_group: true, options: [{ name: 'Uitvoering', values: [] }] })))
  }))
  return posts
}

async function mountIt(chosen = rows): Promise<VueWrapper> {
  const wrapper = mount(ArticleSubItemsMoveDialog, { props: { group, rows: chosen, open: false }, attachTo: document.body })
  await wrapper.setProps({ open: true })
  return wrapper
}

const press = async (wrapper: VueWrapper) => {
  await wrapper.findAll('button').find((button) => button.text() === 'Verplaatsen')?.trigger('click')
  await flushPromises()
}

describe('ArticleSubItemsMoveDialog (TAK-0647)', () => {
  beforeEach(async () => {
    document.cookie = 'XSRF-TOKEN=test'
    await signIn()
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('moves the rows with their option values to an existing main product', async () => {
    const posts = server()
    const wrapper = await mountIt()
    expect(wrapper.text()).toContain('2 subartikelen verplaatsen')
    expect(wrapper.text()).toContain('houdt geen subartikelen over')
    await press(wrapper)
    expect(wrapper.text()).toContain('Kies het hoofdartikel')
    wrapper.findComponent(ArticlePicker).vm.$emit('pick', { id: otherId, code: 'Q', name: 'Andere pomp' })
    await flushPromises()
    expect(wrapper.text()).toContain('Q Andere pomp')
    await wrapper.get('input[aria-label="Optiewaarde van P.15"]').setValue(' 4/16 ')
    await press(wrapper)
    expect(posts).toEqual([{ path: `/api/articles/${otherId}/link-items`, body: { ids: [ids.article, ids.packaging], attribute_name: 'Uitvoering', values: { [ids.article]: '4/9', [ids.packaging]: '4/16' }, move: true } }])
    expect(wrapper.emitted('done')).toHaveLength(1)
  })

  it('moves one row to a new main product', async () => {
    const posts = server()
    const wrapper = await mountIt(rows.slice(0, 1))
    await wrapper.get('input[value="new"]').setValue(true)
    await press(wrapper)
    expect(wrapper.text()).toContain('Vul de naam en de code')
    const [name, code] = wrapper.findAll('input:not([type="radio"])')
    await name?.setValue('Nieuwe pomp')
    await code?.setValue('NP')
    await press(wrapper)
    expect(posts).toMatchObject([{ path: '/api/articles/merge', body: { ids: [ids.article], code: 'NP', name: 'Nieuwe pomp', attribute_name: 'Type', move: true } }])
  })

  it('stays open with the message when the server refuses, and asks for an empty value', async () => {
    server(true)
    const wrapper = await mountIt()
    wrapper.findComponent(ArticlePicker).vm.$emit('pick', { id: otherId, code: 'Q', name: 'Andere pomp' })
    await flushPromises()
    await press(wrapper)
    expect(wrapper.text()).toContain('De waarde 4/9 komt twee keer voor.')
    expect(wrapper.emitted('done')).toBeUndefined()
    await wrapper.get('input[aria-label="Optiewaarde van P.9"]').setValue('')
    await press(wrapper)
    expect(wrapper.text()).toContain('Vul de optiewaarde van P.9 in.')
  })

  it('offers only an existing main product without the full right', async () => {
    await signIn(['artikelen.inzien', 'artikelen.bewerken'])
    const wrapper = await mountIt()
    expect(wrapper.find('input[type="radio"]').exists()).toBe(false)
  })
})
