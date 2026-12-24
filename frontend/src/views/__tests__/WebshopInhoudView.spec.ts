import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn, stubFetch } from '@/__tests__/fake-api'

import WebshopInhoudView from '../webshop/WebshopInhoudView.vue'
import { bodyForServer, partStatus, startFields } from '../webshop/inhoud/content-model'

const defaults = JSON.parse(readFileSync(resolve(process.cwd(), '../backend/resources/webshop/shop-content-defaults.json'), 'utf8')) as {
  site: Record<string, unknown>, menu: { roots: unknown[] }, aboutBody: string, legal: Record<string, { slug: string, title: string, description: string, body: string }>,
  assets: string[], noticeColors: Record<string, string>, groups: Record<string, string>
}
const imageId = '0193a1c2-7d4e-7f00-8a00-0000000c0001'

/** A part of the content as the API returns it. */
function part(published: Record<string, unknown> | null) {
  return { draft: null, published, has_draft: false, can_revert: false, is_default: published === null, updated_at: null, published_at: published === null ? null : '2026-12-01T09:00:00Z' }
}

/** The content view with the real defaults, one own page and one picture. */
function contentView() {
  return {
    site: part(null),
    home: part(null),
    menu: part(null),
    pages: [{ slug: 'klantenservice', ...part({ title: 'Klantenservice', description: '', seoTitle: '', menu: true, footer: true, order: 10, blocks: [{ type: 'text', html: '<p>Bel ons.</p>' }] }) }],
    images: [{ id: imageId, name: 'voorjaar.webp', mime: 'image/webp', width: 1600, height: 900, size: 182000, created_at: '2026-12-01T09:00:00Z' }],
    notice_colors: defaults.noticeColors,
    groups: defaults.groups,
    defaults: { site: defaults.site, home: { seoTitle: '', description: '', blocks: [] }, menu: defaults.menu, about_body: defaults.aboutBody, legal: defaults.legal },
    assets: defaults.assets,
    unplaced: [{ name: 'Zwembadtechniek', count: 4, group: null }],
    limits: { pages: 30, images: 100, image_bytes: 4194304 },
  }
}

let restoreDialog: () => void
beforeEach(() => {
  restoreDialog = stubDialogMethods()
  return signIn()
})

/** The screen in a router, so that leaving it can be tested. */
let router: Router
async function mountView() {
  router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<p />' } }, { path: '/weg', component: { template: '<p />' } }, { path: '/beheer/webshop/inhoud/bewerken/:slug?', component: { template: '<p />' } }] })
  await router.push('/')
  return mount(WebshopInhoudView, { attachTo: document.body, global: { plugins: [router] } })
}

afterEach(() => {
  restoreDialog()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
  document.body.innerHTML = ''
})

describe('content model', () => {
  it('stores own pictures by their name, from the page as well as from Beheer', () => {
    const stored = `<p>Tuin</p><img src="media:${imageId}" alt="">`
    expect(bodyForServer(`<p>Tuin</p><img src="/media/${imageId}" alt="">`)).toBe(stored)
    expect(bodyForServer(`<p>Tuin</p><img src="/api/webshop/content/images/${imageId}" alt="">`)).toBe(stored)
    expect(bodyForServer(stored)).toBe(stored)
  })

  it('starts Over ons and the legal pages from the shop texts', () => {
    const view = contentView() as never
    expect(startFields(view, 'over-ons').title).toBe('Over ons')
    const legalSlug = Object.keys(defaults.legal)[0] ?? ''
    expect(startFields(view, legalSlug).title).toBe(defaults.legal[legalSlug]?.title)
  })

  it('describes the state of a part', () => {
    expect(partStatus({ has_draft: false, published_at: null, is_default: true })).toEqual({ live: true, text: 'Nog niet aangepast: de shop toont de standaardtekst' })
    expect(partStatus({ has_draft: true, published_at: '2026-12-01T09:00:00Z', is_default: false }).live).toBe(false)
  })
})

describe('WebshopInhoudView', () => {
  it('shows the shop texts and saves the site as a draft', async () => {
    const view = contentView()
    stubFetch({ 'GET /api/webshop/content': [200, view], 'PUT /api/webshop/content/site': [200, view] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = await mountView()
    await flushPromises()

    expect(wrapper.text()).toContain('Webshop-inhoud')
    const phone = (defaults.site.contact as { phone: string }).phone
    expect(wrapper.findAll('input').map((input) => input.element.value)).toContain(phone)
    const save = wrapper.findAll('button').find((button) => button.text() === 'Concept opslaan' && button.isVisible())
    await save?.trigger('click')
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('true')
    await flushPromises()
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('false')

    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([url, init]) => url.endsWith('/api/webshop/content/site') && init?.method === 'PUT')
    expect(call).toBeDefined()
    expect((JSON.parse(call?.[1]?.body as string) as { contact: { phone: string } }).contact.phone).toBe(phone)
  })

  it('lists the own pages', async () => {
    stubFetch({ 'GET /api/webshop/content': [200, contentView()] })
    const wrapper = await mountView()
    await flushPromises()
    const tab = wrapper.findAll('[role="tab"]').find((button) => button.text() === "Kennisbank & pagina's")
    await tab?.trigger('click')
    expect(wrapper.text()).toContain('Klantenservice')
  })

  it('filters pages on type, state and text', async () => {
    stubFetch({ 'GET /api/webshop/content': [200, contentView()] })
    const wrapper = await mountView()
    await flushPromises()
    await wrapper.findAll('[role="tab"]').find((button) => button.text() === "Kennisbank & pagina's")?.trigger('click')
    const selects = wrapper.findAll('select').filter((select) => select.isVisible())
    await selects[0]?.setValue('artikel')
    expect(wrapper.text()).not.toContain('Klantenservice')
    await selects[0]?.setValue('')
    await selects[1]?.setValue('draft')
    await wrapper.find('input[type="search"]').setValue('zzz')
    expect(wrapper.text()).toContain('Nog geen eigen')
    await wrapper.find('input[type="search"]').setValue('')
    await selects[1]?.setValue('')
  })

  it('edits the menu tree and saves it as a draft', async () => {
    const view = contentView()
    stubFetch({ 'GET /api/webshop/content': [200, view], 'PUT /api/webshop/content/menu': [200, view] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = await mountView()
    await flushPromises()
    await wrapper.findAll('[role="tab"]').find((button) => button.text() === 'Menu')?.trigger('click')

    const menu = wrapper.find('.mn-tree')
    expect(menu.findAll('input.mn-name').map((input) => (input.element as HTMLInputElement).value)).toContain('Beregening')
    expect(wrapper.text()).toContain('Zwembadtechniek')
    await wrapper.findAll('button').find((button) => button.text() === 'Toevoegen aan het menu')?.trigger('click')
    expect(wrapper.text()).not.toContain('Nog niet ingedeeld')
    const save = wrapper.findAll('button').filter((button) => button.text() === 'Concept opslaan' && button.isVisible())
    await save[0]?.trigger('click')
    await flushPromises()

    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([url, init]) => url.endsWith('/api/webshop/content/menu') && init?.method === 'PUT')
    const body = JSON.parse(call?.[1]?.body as string) as { roots: { name: string, children: { name: string, match: string[] }[] }[] }
    const added = body.roots[0]?.children ?? []
    expect(added[added.length - 1]).toMatchObject({ name: 'Zwembadtechniek', match: ['Zwembadtechniek'] })
  })

  it('makes a new page with an address from its title, refuses an existing one and opens the editor', async () => {
    const view = contentView()
    stubFetch({ 'GET /api/webshop/content': [200, view], 'PUT /api/webshop/content/pages/tuin-en-zomer': [200, view] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const saves = () => (fetchSpy.mock.calls as [string, RequestInit | undefined][]).filter(([, init]) => init?.method === 'PUT')
    const wrapper = await mountView()
    await flushPromises()
    const button = (name: string) => wrapper.findAll('button').find((entry) => entry.text().startsWith(name) && entry.isVisible())
    await wrapper.findAll('[role="tab"]').find((tab) => tab.text() === "Kennisbank & pagina's")?.trigger('click')
    await button('+ Nieuw artikel')?.trigger('click')
    const [title, address] = wrapper.findAll('dialog input')
    await title?.setValue('Klantenservice')
    await button('Pagina maken')?.trigger('click')
    expect(wrapper.text()).toContain('Er bestaat al een pagina met deze naam')
    expect(saves()).toHaveLength(0)

    await title?.setValue('Tuin & zomér')
    expect((address?.element as HTMLInputElement).value).toBe('tuin-en-zomer')
    await button('Pagina maken')?.trigger('click')
    await flushPromises()
    expect(JSON.parse(saves()[0]?.[1]?.body as string)).toMatchObject({ title: 'Tuin & zomér', type: 'artikel', column: 'niet', blocks: [] })
    expect(router.currentRoute.value.path).toBe('/beheer/webshop/inhoud/bewerken/tuin-en-zomer')
  })

  it('opens the start page in the editor', async () => {
    stubFetch({ 'GET /api/webshop/content': [200, contentView()] })
    const wrapper = await mountView()
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Startpagina bewerken')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/beheer/webshop/inhoud/bewerken')
  })

  it('keeps unsaved shop details on another tab, also when the menu is saved there, and asks before leaving', async () => {
    const view = contentView()
    stubFetch({ 'GET /api/webshop/content': [200, view], 'PUT /api/webshop/content/menu': [200, { ...view, menu: { ...view.menu, updated_at: '2026-12-02T09:00:00Z' } }], 'PUT /api/webshop/content/site': [200, view] })
    const wrapper = await mountView()
    await flushPromises()
    const tab = (name: string) => wrapper.findAll('[role="tab"]').find((button) => button.text() === name)
    const save = () => wrapper.findAll('button').find((button) => button.text() === 'Concept opslaan' && button.isVisible())
    const phoneInput = wrapper.findAll('input').find((input) => input.isVisible() && input.element.type === 'text')
    await phoneInput?.setValue('0341 11 22 33')

    await tab('Menu')?.trigger('click')
    await save()?.trigger('click')
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('true')
    await flushPromises()
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('false')
    await tab('Startpagina en gegevens')?.trigger('click')
    expect(phoneInput?.isVisible()).toBe(true)
    expect(phoneInput?.element.value).toBe('0341 11 22 33')

    void router.push('/weg')
    await flushPromises()
    expect(document.body.textContent).toContain('Je hebt niet-opgeslagen wijzigingen in: Gegevens van de winkel.')
    ;[...document.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Blijven')?.click()
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/')

    await save()?.trigger('click')
    await flushPromises()
    await router.push('/weg')
    expect(router.currentRoute.value.path).toBe('/weg')
  })
})
