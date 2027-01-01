import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import type { Article } from '@/api/articles'

import ArticleSubItems from '../ArticleSubItems.vue'
import { article, ids, recordFetch } from './fixtures'

const subItem = (extra: Record<string, unknown> = {}) => ({
  id: ids.article,
  code: 'UD.KBI.20.12',
  name: 'Koppeling 20 mm',
  manufacturer_code: '',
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

describe('ArticleSubItems', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists sub-articles with values, price and status', async () => {
    const wrapper = await mountIt()
    const text = wrapper.text()
    expect(text).toContain('20 · ½"')
    expect(text).toContain('Actief')
    expect(text).toContain('Gearchiveerd')
    expect(wrapper.findAll('a').some((anchor) => anchor.attributes('href') === `/artikelen/artikel/${ids.article}`)).toBe(true)
  })

  it('edits the option value in place and saves on Enter (TAK-0157)', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    expect(wrapper.text()).toContain('Optiewaarde in dropdown')
    await wrapper.get('.value-edit:not(.name-edit)').trigger('click')
    const input = wrapper.get('input[data-value-input]')
    await input.setValue('20 mm')
    await input.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(requests[0]).toMatchObject({ method: 'PUT', path: `/api/articles/${ids.article}/sub-value` })
    expect(JSON.stringify(requests[0])).toContain('20 mm')
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect(wrapper.text()).toContain('Opgeslagen')
  })

  it('cancels an edit with Esc without a request and shows a refused value in Dutch (TAK-0157)', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.get('.value-edit:not(.name-edit)').trigger('click')
    await wrapper.get('input[data-value-input]').setValue('x')
    await wrapper.get('input[data-value-input]').trigger('keydown', { key: 'Escape' })
    await flushPromises()
    expect(requests).toHaveLength(0)
    expect(wrapper.find('input[data-value-input]').exists()).toBe(false)
    recordFetch(422, { message: 'x', errors: { value: ['Er is al een subartikel met deze waarde.'] } })
    await wrapper.get('.value-edit:not(.name-edit)').trigger('click')
    await wrapper.get('input[data-value-input]').setValue('25')
    await wrapper.get('input[data-value-input]').trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(wrapper.text()).toContain('Er is al een subartikel met deze waarde.')
  })

  it('edits the Naam of a row in place, exactly as typed, and saves on Enter (TAK-0325)', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.get('.name-edit').trigger('click')
    const input = wrapper.get('input[data-name-input]')
    expect((input.element as HTMLInputElement).value).toBe('Koppeling 20 mm')
    await input.setValue('  Knie 1 1/4" x 40 mm tyleen koppeling ')
    await input.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(requests[0]).toMatchObject({ method: 'PUT', path: `/api/articles/${ids.article}/name` })
    expect(requests[0]?.body).toEqual({ name: 'Knie 1 1/4" x 40 mm tyleen koppeling' })
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect(wrapper.text()).toContain('Opgeslagen')
  })

  it('keeps the old Naam on Esc and shows the Dutch refusal of an empty name (TAK-0325)', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.get('.name-edit').trigger('click')
    await wrapper.get('input[data-name-input]').setValue('x')
    await wrapper.get('input[data-name-input]').trigger('keydown', { key: 'Escape' })
    await flushPromises()
    expect(requests).toHaveLength(0)
    expect(wrapper.get('.name-edit').text()).toBe('Koppeling 20 mm')
    recordFetch(422, { message: 'x', errors: { name: ['Vul een naam in.'] } })
    await wrapper.get('.name-edit').trigger('click')
    await wrapper.get('input[data-name-input]').setValue(' ')
    await wrapper.get('input[data-name-input]').trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(wrapper.text()).toContain('Vul een naam in.')
    expect(wrapper.find('input[data-name-input]').exists()).toBe(true)
  })

  it('does not send an unchanged Naam, and Tab goes on to the option value of the row (TAK-0325)', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.get('.name-edit').trigger('click')
    await wrapper.get('input[data-name-input]').trigger('keydown', { key: 'Tab' })
    await flushPromises()
    expect(requests).toHaveLength(0)
    expect(wrapper.find('input[data-value-input]').exists()).toBe(true)
  })

  it('keeps Kopiëren, Verplaatsen and Losmaken in a ⋯ menu per row (TAK-0323)', async () => {
    const wrapper = await mountIt()
    const menus = wrapper.findAll('details.ui-row-menu')
    expect(menus).toHaveLength(2)
    expect(menus[0]?.get('summary').attributes('aria-label')).toBe('Acties voor UD.KBI.20.12')
    expect(menus[0]?.findAll('button').map((button) => button.text())).toEqual(['Omhoog', 'Omlaag', 'Kopiëren', 'Verplaatsen', 'Losmaken'])
    // The shared table and select of the app, not a table and select of its own (TAK-0339).
    expect(wrapper.find('table.ui-table').exists()).toBe(true)
    expect(wrapper.find('select.ui-select').exists()).toBe(true)
  })

  it('opens the new-article screen with the group as Hoofdproduct and has no inline form', async () => {
    const wrapper = await mountIt()
    expect(wrapper.find('form').exists()).toBe(false)
    const link = wrapper.findAll('a').find((anchor) => anchor.text().includes('Nieuw subartikel'))
    expect(link?.attributes('href')).toBe(`/artikelen/artikel/nieuw?groep=${ids.group}`)
  })

  it('saves a new order straight away when a row moves', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.get('button[aria-label="UD.KBI.20.12 omlaag"]').trigger('click')
    await flushPromises()
    expect(requests[0]).toMatchObject({ method: 'PUT', path: `/api/articles/${ids.group}/sub-items/order` })
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('moves the second of two sub-articles to the top by dropping it on the header (TAK-0143)', async () => {
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    const rows = wrapper.findAll('tbody tr')
    await rows[1]?.find('[draggable="true"]').trigger('dragstart')
    const header = wrapper.get('thead tr')
    await header.trigger('dragover')
    await header.trigger('drop')
    await flushPromises()
    expect(requests[0]).toMatchObject({ method: 'PUT', path: `/api/articles/${ids.group}/sub-items/order` })
    expect(JSON.stringify(requests[0])).toContain(`${ids.packaging}","${ids.article}`)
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
    // Only the group goes to the screen, never the loose article (Melding: TAK-0391).
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect(wrapper.emitted('saved')?.[0]?.[0]).toMatchObject({ id: ids.group })
  })

  it('shows the error when detaching fails and does not read the group again', async () => {
    const requests = recordFetch(500, { message: 'Kapot' })
    const wrapper = await mountIt()
    await wrapper.findAll('button').find((button) => button.text() === 'Losmaken')?.trigger('click')
    await flushPromises()
    expect(requests).toHaveLength(1)
    expect(wrapper.emitted('saved')).toBeUndefined()
    expect(wrapper.findAll('[role="alert"], .ui-alert').length).toBeGreaterThan(0)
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

  it('moves a sub-article to the chosen main product and reads the group again', async () => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
    const requests = recordFetch(200, group())
    const wrapper = await mountIt()
    await wrapper.findAll('button').find((button) => button.text() === 'Verplaatsen')?.trigger('click')
    await (wrapper.vm as unknown as { pickMoveGroup: (row: { id: string }) => Promise<void> }).pickMoveGroup({ id: ids.packaging })
    await flushPromises()
    const confirm = Array.from(document.body.querySelectorAll('button')).find((button) => button.textContent.trim() === 'Verplaatsen' && button.closest('dialog'))
    confirm?.click()
    await flushPromises()
    expect(requests.some((request) => request.method === 'POST' && request.path === `/api/articles/${ids.article}/regroup`)).toBe(true)
    expect(wrapper.emitted('saved')).toBeDefined()
  })

  it('shows the error when the chosen main product cannot be read', async () => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
    recordFetch(500, { message: 'Kapot' })
    const wrapper = await mountIt()
    await wrapper.findAll('button').find((button) => button.text() === 'Verplaatsen')?.trigger('click')
    await (wrapper.vm as unknown as { pickMoveGroup: (row: { id: string }) => Promise<void> }).pickMoveGroup({ id: ids.packaging })
    await flushPromises()
    expect(document.body.querySelector('dialog [role="alert"], dialog .ui-alert')).not.toBeNull()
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
