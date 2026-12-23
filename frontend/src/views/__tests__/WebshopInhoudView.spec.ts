import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn, stubFetch } from '@/__tests__/fake-api'

import WebshopInhoudView from '../webshop/WebshopInhoudView.vue'
import { bodyForEditor, bodyForServer, pageForServer, partStatus, startFields } from '../webshop/inhoud/content-model'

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
    menu: part(null),
    pages: [{ slug: 'klantenservice', ...part({ title: 'Klantenservice', description: '', seoTitle: '', menu: true, footer: true, order: 10, blocks: [{ type: 'text', html: '<p>Bel ons.</p>' }] }) }],
    images: [{ id: imageId, name: 'voorjaar.webp', mime: 'image/webp', width: 1600, height: 900, size: 182000, created_at: '2026-12-01T09:00:00Z' }],
    notice_colors: defaults.noticeColors,
    groups: defaults.groups,
    defaults: { site: defaults.site, menu: defaults.menu, about_body: defaults.aboutBody, legal: defaults.legal },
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
  router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<p />' } }, { path: '/weg', component: { template: '<p />' } }] })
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
  it('turns media references into addresses and back', () => {
    const stored = `<p>Tuin</p><img src="media:${imageId}" alt="">`
    const shown = bodyForEditor(stored)
    expect(shown).toContain(`/api/webshop/content/images/${imageId}`)
    expect(bodyForServer(shown)).toBe(stored)
    const page = pageForServer({ ...startFields(contentView(), 'nieuw'), blocks: [{ type: 'text', html: shown }] })
    expect(page.blocks).toEqual([{ type: 'text', html: stored }])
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
    const hero = (defaults.site.hero as { title: string }).title
    expect(wrapper.findAll('input').map((input) => input.element.value)).toContain(hero)
    const save = wrapper.findAll('button').find((button) => button.text() === 'Concept opslaan' && button.isVisible())
    await save?.trigger('click')
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('true')
    await flushPromises()
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('false')

    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([url, init]) => url.endsWith('/api/webshop/content/site') && init?.method === 'PUT')
    expect(call).toBeDefined()
    expect((JSON.parse(call?.[1]?.body as string) as { hero: { title: string } }).hero.title).toBe(hero)
  })

  it('lists the own pages', async () => {
    stubFetch({ 'GET /api/webshop/content': [200, contentView()] })
    const wrapper = await mountView()
    await flushPromises()
    const tab = wrapper.findAll('[role="tab"]').find((button) => button.text() === "Kennisbank & pagina's")
    await tab?.trigger('click')
    expect(wrapper.text()).toContain('Klantenservice')
  })

  it('filters pages on type and opens a new article with its own fields', async () => {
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

    await wrapper.findAll('button').find((button) => button.text() === '+ Nieuw artikel')?.trigger('click')
    expect(wrapper.text()).toContain('Rubriek')
    expect(wrapper.text()).toContain('Publicatiedatum')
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

  it('keeps a new page in the editor after its first save and refuses the name of an existing page', async () => {
    const view = contentView()
    const saved = { ...view, pages: [...view.pages, { slug: 'retour', ...part({ title: 'Retourneren', description: '', seoTitle: '', menu: false, footer: true, order: 100, blocks: [] }) }] }
    stubFetch({ 'GET /api/webshop/content': [200, view], 'PUT /api/webshop/content/pages/retour': [200, saved] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = await mountView()
    await flushPromises()
    const tab = (name: string) => wrapper.findAll('[role="tab"]').find((button) => button.text() === name)
    const button = (name: string) => wrapper.findAll('button').find((entry) => entry.text().startsWith(name) && entry.isVisible())
    const titleInput = () => wrapper.findAll('input').find((input) => input.isVisible() && input.element.getAttribute('maxlength') === '120')
    await tab("Kennisbank & pagina's")?.trigger('click')

    await button('+ Nieuwe informatiepagina')?.trigger('click')
    await wrapper.find('input[placeholder="bijv. klantenservice"]').setValue('klantenservice')
    await button('Concept opslaan')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Er bestaat al een pagina met deze naam')
    expect((fetchSpy.mock.calls as [string, RequestInit | undefined][]).some(([, init]) => init?.method === 'PUT')).toBe(false)

    await wrapper.find('input[placeholder="bijv. klantenservice"]').setValue('retour')
    await titleInput()?.setValue('Retourneren')
    await button('Concept opslaan')?.trigger('click')
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('true')
    await flushPromises()
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('false')
    expect((titleInput()?.element)?.value).toBe('Retourneren')
    expect(wrapper.find('input[placeholder="bijv. klantenservice"]').attributes('readonly')).toBeDefined()
  })

  it('keeps unsaved texts of the start page on another tab, also when the menu is saved there, and asks before leaving', async () => {
    const view = contentView()
    stubFetch({ 'GET /api/webshop/content': [200, view], 'PUT /api/webshop/content/menu': [200, { ...view, menu: { ...view.menu, updated_at: '2026-12-02T09:00:00Z' } }], 'PUT /api/webshop/content/site': [200, view] })
    const wrapper = await mountView()
    await flushPromises()
    const tab = (name: string) => wrapper.findAll('[role="tab"]').find((button) => button.text() === name)
    const save = () => wrapper.findAll('button').find((button) => button.text() === 'Concept opslaan' && button.isVisible())
    const heroInput = wrapper.findAll('input').find((input) => input.isVisible() && input.element.type === 'text')
    await heroInput?.setValue('Nieuwe kop')

    await tab('Menu')?.trigger('click')
    await save()?.trigger('click')
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('true')
    await flushPromises()
    expect(wrapper.findAll('.sc-form').find((form) => form.isVisible())?.attributes('inert')).toBe('false')
    await tab('Startpagina en gegevens')?.trigger('click')
    expect(heroInput?.isVisible()).toBe(true)
    expect(heroInput?.element.value).toBe('Nieuwe kop')

    void router.push('/weg')
    await flushPromises()
    expect(document.body.textContent).toContain('Je hebt niet-opgeslagen wijzigingen in: Startpagina en gegevens.')
    ;[...document.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Blijven')?.click()
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/')

    await save()?.trigger('click')
    await flushPromises()
    await router.push('/weg')
    expect(router.currentRoute.value.path).toBe('/weg')
  })

  it('asks before going back to the list with an unsaved page', async () => {
    stubFetch({ 'GET /api/webshop/content': [200, contentView()] })
    const restore = stubDialogMethods()
    const question = () => document.querySelector('dialog[open]')
    const wrapper = await mountView()
    await flushPromises()
    const button = (name: string) => wrapper.findAll('button').find((entry) => entry.text().includes(name) && entry.isVisible())
    await button("Kennisbank & pagina's")?.trigger('click')
    await button('Bewerken')?.trigger('click')
    await button("Alle pagina's")?.trigger('click')
    expect(question()).toBeNull()

    await button('Bewerken')?.trigger('click')
    const title = wrapper.findAll('input').find((input) => input.element.value === 'Klantenservice')
    await title?.setValue('Klantenservice en contact')
    await button("Alle pagina's")?.trigger('click')
    expect(question()?.textContent).toContain('niet-opgeslagen wijzigingen')
    question()?.querySelectorAll('button').forEach((entry) => { if (entry.textContent.trim() === 'Annuleren') entry.click() })
    await flushPromises()
    expect(question()).toBeNull()
    expect(title?.element.isConnected).toBe(true)
    restore()
  })
})
