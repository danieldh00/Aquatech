import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import type { Article } from '@/api/articles'

import ArticleSubItems from '../ArticleSubItems.vue'
import { article, ids, recordFetch } from './fixtures'

const subItem = (extra: Record<string, unknown> = {}) => ({
  id: ids.article,
  code: 'UD.KBI.20.12',
  name: 'Koppeling 20 mm',
  sub_values: { Diameter: '20', Draad: '½"' },
  sale_price_cents: 250,
  archived: false,
  ...extra,
})

function group(extra: Record<string, unknown> = {}) {
  return article({
    id: ids.group,
    code: 'UD.KBI',
    name: 'Koppelingen',
    is_group: true,
    options: [{ name: 'Diameter', values: ['20', '25'] }, { name: 'Draad', values: [] }],
    sub_items: [subItem(), subItem({ id: ids.packaging, code: 'UD.KBI.25', archived: true, sale_price_cents: null })],
    ...extra,
  }) as unknown as Article
}

async function mountIt(value: Article = group()) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/artikelen/artikel/:id', name: 'article', component: { template: '<div />' } }] })
  await router.push({ name: 'article', params: { id: ids.group } })
  await router.isReady()
  return mount(ArticleSubItems, { props: { group: value }, attachTo: document.body, global: { plugins: [router] } })
}

function field(wrapper: VueWrapper, label: string) {
  const forId = wrapper.findAll('label').find((candidate) => candidate.text().startsWith(label))?.attributes('for') ?? ''
  return wrapper.get(`[id="${forId}"]`)
}

describe('ArticleSubItems', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists sub-articles with values, price and status', async () => {
    const wrapper = await mountIt()
    const text = wrapper.text()
    expect(text).toContain('Diameter 20 · Draad ½"')
    expect(text).toContain('Actief')
    expect(text).toContain('Gearchiveerd')
    expect(wrapper.get('a').attributes('href')).toBe(`/artikelen/artikel/${ids.article}`)
  })

  it('sends values keyed by option name and resets the form after saving', async () => {
    const saved = group()
    const requests = recordFetch(200, saved)
    const wrapper = await mountIt()
    await wrapper.get('input[autocomplete="off"]').setValue(' 25 ')
    const inputs = wrapper.findAll('input')
    await field(wrapper, 'Draad').setValue('1"')
    await field(wrapper, 'Code').setValue('UD.KBI.25.1')
    await field(wrapper, 'Inkoopprijs').setValue('1,50')
    await field(wrapper, 'Verkoopprijs').setValue('3,00')
    expect(inputs.length).toBeGreaterThan(5)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(requests).toEqual([{
      method: 'POST',
      path: `/api/articles/${ids.group}/sub-items`,
      body: { values: { Diameter: '25', Draad: '1"' }, name: null, code: 'UD.KBI.25.1', diameter: null, thread: null, cost_price_cents: 150, sale_price_cents: 300 },
    }])
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect((wrapper.get('input[autocomplete="off"]').element as HTMLInputElement).value).toBe('')
  })

  it('leaves out the code field and sends null when the group has a kind', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt(group({ sub_group_id: '0193a1c2-7d4e-7f00-8a00-0000000000b1' }))
    expect(wrapper.findAll('label').some((label) => label.text().startsWith('Code'))).toBe(false)
    await field(wrapper, 'Diameter').setValue('20')
    await field(wrapper, 'Draadmaat').setValue('12')
    await field(wrapper, 'Naam').setValue('Eigen naam')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(requests[0]?.body).toMatchObject({ code: null, thread: '12', name: 'Eigen naam', cost_price_cents: null })
  })

  it('rejects an invalid amount before sending', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await field(wrapper, 'Verkoopprijs').setValue('abc')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Geen geldig bedrag')
    expect(requests).toEqual([])
  })

  it('shows the 422 error under the field and keeps the form', async () => {
    recordFetch(422, { message: 'Ongeldig', errors: { 'values.Diameter': ['Waarde ontbreekt.'] } })
    const wrapper = await mountIt()
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Waarde ontbreekt.')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('works for a group without options', async () => {
    const wrapper = await mountIt(group({ options: null, sub_items: [] }))
    expect(wrapper.text()).toContain('Nog geen subartikelen.')
  })

  it('saves a new order straight away when a row moves', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.get('button[aria-label="UD.KBI.20.12 omlaag"]').trigger('click')
    await flushPromises()
    expect(requests[0]).toMatchObject({ method: 'PUT', path: `/api/articles/${ids.group}/sub-items/order` })
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('shows an error when saving the order fails', async () => {
    recordFetch(500, { message: 'Stuk' })
    const wrapper = await mountIt()
    await wrapper.get('button[aria-label="UD.KBI.20.12 omlaag"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Er ging iets mis')
  })

  it('detaches a sub-article and reads the group again', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.findAll('button').find((button) => button.text() === 'Losmaken')?.trigger('click')
    await flushPromises()
    expect(requests[0]).toMatchObject({ method: 'POST', path: `/api/articles/${ids.article}/regroup` })
    expect(requests[1]).toMatchObject({ method: 'GET', path: `/api/articles/${ids.group}` })
    expect(wrapper.emitted('saved')).toHaveLength(2)
  })

  it('refuses a move without a chosen main product and keeps the dialog', async () => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.findAll('button').find((button) => button.text() === 'Verplaatsen')?.trigger('click')
    await flushPromises()
    const confirm = Array.from(document.body.querySelectorAll('button')).find((button) => button.textContent.trim() === 'Verplaatsen' && button.closest('dialog'))
    confirm?.click()
    await flushPromises()
    expect(document.body.textContent).toContain('Kies het hoofdproduct')
    expect(requests).toEqual([])
  })

  it('opens the copy dialog from a row and posts the copy to the copy route', async () => {
    const requests = recordFetch(200, article({ id: ids.packaging, code: 'UD.KBI.25', name: 'Koppeling 25 mm' }))
    const wrapper = await mountIt()
    const copyButton = wrapper.findAll('button').find((button) => button.text() === 'Kopiëren')
    expect(copyButton).toBeDefined()
    await copyButton?.trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain('Kopie van UD.KBI.20.12')
    expect(requests[0]).toMatchObject({ method: 'GET', path: `/api/articles/${ids.article}` })
    const save = Array.from(document.body.querySelectorAll('button')).find((button) => button.textContent.trim() === 'Opslaan en nog een kopie')
    const code = Array.from(document.body.querySelectorAll('label')).find((label) => label.textContent.startsWith('Code'))
    const codeInput = document.body.querySelector<HTMLInputElement>(`[id="${code?.getAttribute('for') ?? ''}"]`)
    expect(save).toBeDefined()
    expect(codeInput).not.toBeNull()
    if (codeInput === null || save === undefined) return
    codeInput.value = 'UD.KBI.20.34'
    codeInput.dispatchEvent(new Event('input'))
    save.click()
    await flushPromises()
    const post = requests.find((request) => request.method === 'POST')
    expect(post?.path).toBe(`/api/articles/${ids.article}/copy`)
    expect(post?.body).toMatchObject({ code: 'UD.KBI.20.34', values: { Diameter: '20', Draad: '½"' } })
  })
})
