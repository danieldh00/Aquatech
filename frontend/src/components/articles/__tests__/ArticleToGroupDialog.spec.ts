import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'
import type { Article } from '@/api/articles'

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
  beforeEach(async () => {
    await signIn()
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
    const names = () => wrapper.findAll('input[aria-label^="Optiewaarde"]').map((input) => (input.element as HTMLInputElement).value)
    expect(names()).toEqual(['20 mm', '25 mm'])
    await wrapper.findAll('button').find((button) => button.text() === 'Sorteer op prijs')?.trigger('click')
    expect(names()).toEqual(['25 mm', '20 mm'])
  })

  it('offers only an existing main product without the right to merge (TAK-0391)', async () => {
    await signIn(['artikelen.inzien', 'artikelen.bewerken'])
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    expect(wrapper.find('input[type="radio"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Hoofdproduct zoeken')
  })

  it('refuses a new main product without a name', async () => {
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').pop()?.trigger('click')
    expect(wrapper.text()).toContain('Vul de naam en de code')
  })

  it('creates the group in the chosen order', async () => {
    const calls = stubFetch({ 'POST /api/articles/merge': [200, article({ id: ids.group, is_group: true })] })
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    const name = wrapper.findAll('input').find((input) => input.element.value === '' && !input.attributes('aria-label'))
    await name?.setValue('Koppelingen')
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').pop()?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/merge')
    expect(wrapper.emitted('done')?.[0]?.[1]).toBe(ids.group)
  })

  it('says that a chosen sub-article leaves its main product, and asks the server to move it (TAK-0647)', async () => {
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', vi.fn((_path: string, init: RequestInit) => {
      bodies.push(JSON.parse(init.body as string))
      return Promise.resolve(Response.json({ id: ids.group, code: 'KOP' }, { status: 201 }))
    }))
    const wrapper = mount(ArticleToGroupDialog, { props: { articles: articles.map((row, index) => ({ ...row, group_id: index === 0 ? ids.group : null })), open: false }, attachTo: document.body })
    await wrapper.setProps({ open: true })
    expect(wrapper.text()).toContain('1 artikel is nu subartikel van een ander hoofdproduct en gaat daar weg.')
    await wrapper.findAll('input').find((input) => input.element.value === '' && !input.attributes('aria-label'))?.setValue('Koppelingen')
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').pop()?.trigger('click')
    await flushPromises()
    expect(bodies).toMatchObject([{ move: true }])
  })

  it('moves, sorts by name and removes rows', async () => {
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    const codes = () => wrapper.findAll('tbody tr').map((tr) => tr.findAll('td')[2]?.text())
    await wrapper.find('button[aria-label="UD.KBI.20 omlaag"]').trigger('click')
    expect(codes()).toEqual(['UD.KBI.25', 'UD.KBI.20'])
    await wrapper.find('button[aria-label="UD.KBI.20 omhoog"]').trigger('click')
    expect(codes()).toEqual(['UD.KBI.20', 'UD.KBI.25'])
    await wrapper.findAll('button').find((button) => button.text() === 'Sorteer op naam')?.trigger('click')
    expect(codes()).toEqual(['UD.KBI.20', 'UD.KBI.25'])
    await wrapper.find('button[aria-label="UD.KBI.25 weghalen"]').trigger('click')
    expect(codes()).toEqual(['UD.KBI.20'])
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').pop()?.trigger('click')
    expect(wrapper.text()).toContain('minstens twee artikelen')
  })

  it('links to the given group and shows a server refusal', async () => {
    const calls = stubFetch({ [`POST /api/articles/${ids.group}/link-items`]: [422, { message: 'Nee', errors: { values: ['De waarde bestaat al.'] } }] })
    const group = article({ id: ids.group, is_group: true, options: [{ name: 'Vermogen', values: ['1 kW'] }] }) as unknown as Article
    const wrapper = mount(ArticleToGroupDialog, { props: { articles, open: false, fixedGroup: group }, attachTo: document.body })
    await wrapper.setProps({ open: true })
    expect(wrapper.text()).toContain('1.')
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').pop()?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/articles/${ids.group}/link-items`)
    expect(wrapper.text()).toContain('De waarde bestaat al.')
    expect(wrapper.emitted('done')).toBeUndefined()
  })

  it('asks for a name for a new main product and an empty variant name', async () => {
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    await wrapper.find('input[aria-label="Optiewaarde van UD.KBI.20"]').setValue('')
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').pop()?.trigger('click')
    expect(wrapper.text()).toContain('variantnaam')
    await wrapper.find('input[value="existing"]').setValue(true)
    await wrapper.find('input[aria-label="Optiewaarde van UD.KBI.20"]').setValue('20 mm')
    await wrapper.findAll('button').filter((button) => button.text() === 'Onder hoofdproduct zetten').pop()?.trigger('click')
    expect(wrapper.text()).toContain('Kies een bestaand hoofdproduct.')
  })

  it('offers another main product to merge into the given group, never the group itself', async () => {
    const other = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
    const row = (id: string, code: string) => ({
      id, code, name: `Knie ${code}`, unit: 'st', ean: null, category_id: null, sub_group_id: null,
      is_group: true, group_id: null, sub_items_count: 2, cost_price_cents: null, sale_price_cents: null, price_mode: 'vast', archived: false,
    })
    vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response(JSON.stringify({ data: [row(ids.group, 'UD.KBI'), row(other, 'UD.KBI-2')], total: 2, page: 1, per_page: 25 }), { status: 200 }))))
    const group = article({ id: ids.group, code: 'UD.KBI', is_group: true }) as unknown as Article
    const wrapper = mount(ArticleToGroupDialog, { props: { articles: [], open: false, fixedGroup: group }, attachTo: document.body })
    await wrapper.setProps({ open: true })
    const field = wrapper.findAll('label').find((label) => label.text() === 'Ander hoofdartikel samenvoegen')
    expect(field).toBeDefined()
    const picker = field?.element.closest('.picker') as HTMLElement
    const input = wrapper.findAll('input').find((candidate) => picker.contains(candidate.element))
    await input?.setValue('knie')
    await wrapper.findAll('button').find((button) => picker.contains(button.element) && button.text() === 'Zoeken')?.trigger('click')
    await flushPromises()
    const choices = wrapper.findAll('.picker__choice').filter((choice) => picker.contains(choice.element))
    expect(choices.map((choice) => choice.text())).toEqual(['UD.KBI-2 Knie UD.KBI-2'])
    await choices[0]?.trigger('click')
    expect(wrapper.emitted('mergeGroup')?.[0]?.[0]).toMatchObject({ id: other })
    expect(wrapper.emitted('update:open')?.pop()).toEqual([false])
  })

  it('does not offer a main product to merge when no group is given', async () => {
    const wrapper = mountDialog()
    await wrapper.setProps({ open: true })
    expect(wrapper.text()).not.toContain('Ander hoofdartikel samenvoegen')
  })
})
