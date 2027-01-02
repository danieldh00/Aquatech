import { mount } from '@vue/test-utils'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner as everything, stubFetch, type Routes } from '@/__tests__/fake-api'
import { openTasks } from '@/api/tasks'
import { pausePush } from '@/pwa/push'
import { choosePart } from '@/part'
import { forgetUser, refreshSession, resetSessionForTests } from '@/session'

import { useBeheerTrail } from '@/composables/useSubmit'

import AppHeader from '../AppHeader.vue'

vi.mock('@/pwa/push', () => ({ pausePush: vi.fn(() => Promise.resolve()) }))

/** A role without the domains of the warehouse, so the menu stays small. */
const HIDDEN = ['artikelen', 'voorraad', 'inkoop', 'magazijn', 'rapportages']
const owner = { ...everything, rights: everything.rights.filter((right) => !HIDDEN.includes(right.split('.')[0] ?? '')) }

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/beveiliging', name: 'security', component: { template: '<div />' } },
      { path: '/handleidingen', name: 'guides', component: { template: '<div />' } },
      { path: '/nieuws', name: 'news', component: { template: '<div />' } },
      { path: '/klanten', name: 'customers', component: { template: '<div />' } },
      { path: '/klantdossiers', name: 'klantdossiers', component: { template: '<div />' } },
      { path: '/klanten/notities', name: 'customer-notes', component: { template: '<div />' } },
      { path: '/installatie', name: 'installation', component: { template: '<div />' } },
      { path: '/aanvragen/aquatechshop', name: 'inquiries-shop', component: { template: '<div />' } },
      { path: '/aanvragen/geleerd', name: 'lessons', component: { template: '<div />' } },
      { path: '/aanvragen/aquatechservice', name: 'inquiries-service', component: { template: '<div />' } },
      { path: '/website/:part?/:id?/:tool?', name: 'website', component: { template: '<div />' } },
      { path: '/debiteuren', name: 'debtors', component: { template: '<div />' } },
      { path: '/bestellingen', name: 'orders', component: { template: '<div />' } },
      { path: '/retouren', name: 'returns', component: { template: '<div />' } },
      { path: '/offertes', name: 'quotes', component: { template: '<div />' } },
      { path: '/facturen', name: 'invoices', component: { template: '<div />' } },
      { path: '/facturen/:id', name: 'invoice', component: { template: '<div />' } },
      { path: '/ai-koppeling', name: 'ai-connector', component: { template: '<div />' } },
      { path: '/inloggen', name: 'login', component: { template: '<div />' } },
      { path: '/beheer/aanvragen', name: 'plan-requests', component: { template: '<div />' } },
      { path: '/beheer/gebruikers', name: 'users', component: { template: '<div />' } },
      { path: '/beheer/rollen', name: 'roles', component: { template: '<div />' } },
      { path: '/beheer/instellingen', name: 'settings', component: { template: '<div />' } },
      { path: '/beheer/modules', name: 'modules', component: { template: '<div />' } },
      { path: '/beheer/kpis', name: 'kpis', component: { template: '<div />' } },
      { path: '/beheer/kleuren', name: 'theme', component: { template: '<div />' } },
      { path: '/beheer/documentopmaak', name: 'document-layout', component: { template: '<div />' } },
      { path: '/beheer/mailopmaak', name: 'mail-layout', component: { template: '<div />' } },
      { path: '/beheer/koppelingen/dpd', name: 'dpd', component: { template: '<div />' } },
      { path: '/beheer/etiketten', name: 'label-templates', component: { template: '<div />' } },
      { path: '/beheer/systeem/back-ups', name: 'backups', component: { template: '<div />' } },
      { path: '/beheer/systeem/ai-kosten', name: 'ai-usage', component: { template: '<div />' } },
      { path: '/beheer/beveiliging/auditlog', name: 'audit', component: { template: '<div />' } },
      { path: '/beheer/systeem/archief', name: 'archive', component: { template: '<div />' } },
      { path: '/beheer/systeem/logboek', name: 'logboek', component: { template: '<div />' } },
      { path: '/beheer/systeem/bewaking', name: 'monitoring', component: { template: '<div />' } },
      { path: '/beheer/instellingen/offerte-opvolging', name: 'quote-follow-up', component: { template: '<div />' } },
      { path: '/beheer/captcha', name: 'captcha', component: { template: '<div />' } },
      { path: '/beheer/webshop/inhoud', name: 'webshop-content', component: { template: '<div />' } },
      { path: '/beheer/webshop/levermethodes', name: 'webshop-delivery-rules', component: { template: '<div />' } },
      { path: '/beheer/webshop/verzenden', name: 'webshop-shipping', component: { template: '<div />' } },
      { path: '/beheer/webshop/betalen', name: 'webshop-payment', component: { template: '<div />' } },
      { path: '/beheer/webshop/zoekmachines', name: 'webshop-seo', component: { template: '<div />' } },
      { path: '/werkorders', name: 'workorders', component: { template: '<div />' } },
      { path: '/planning', name: 'planning', component: { template: '<div />' } },
      { path: '/werkorders/urenstaat', name: 'timesheet', component: { template: '<div />' } },
      { path: '/werkorders/resultaten', name: 'project-results', component: { template: '<div />' } },
      { path: '/meldingen', name: 'meldingen', component: { template: '<div />' } },
      { path: '/orderpick', name: 'orderpick', component: { template: '<div />' } },
      { path: '/beheer', name: 'beheer', component: { template: '<div />' } },
      { path: '/plannen', name: 'plans', component: { template: '<div />' } },
      { path: '/beheer/sproeiers', name: 'sprinklers', component: { template: '<div />' } },
      { path: '/facturen/visma', name: 'visma', component: { template: '<div />' } },
      { path: '/beheer/koppelingen/visma', name: 'visma-settings', component: { template: '<div />' } },
    ],
  })
}

describe('AppHeader', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('hides the navigation for guests', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [401, {}] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    expect(wrapper.find('nav').exists()).toBe(false)
  })

  it('gives a customer only the top bar with "Mijn portaal", no sidebar', async () => {
    const customer = { ...owner, role: { key: 'klant', name: 'Klant', kind: 'klant' }, rights: ['portaal'] }
    await refreshSession(fakeApi({ 'GET /api/me': [200, customer] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    expect(wrapper.find('nav').exists()).toBe(false)
    expect(wrapper.find('.at-nav-toggle').exists()).toBe(false)
    expect(wrapper.get('.brand-name').text()).toBe('Mijn portaal')
    expect(wrapper.text()).not.toContain('AI-koppeling')
    expect(document.body.classList.contains('has-nav')).toBe(false)
  })

  it('renders a labelled main navigation with the active page marked', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    expect(wrapper.get('nav').attributes('aria-label')).toBe('Hoofdmenu')
    const active = wrapper.get('[aria-current="page"]')
    expect(active.text()).toBe('Overzicht')
    expect(wrapper.text()).toContain('Uitloggen')
  })

  it('has a button to the guides on the test environment only, with the number for the open screen (Melding: TAK-0401)', async () => {
    const button = async (guides: string[][] | undefined, path: string) => {
      await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, guides }] }))
      const router = makeRouter()
      await router.push(path)
      return mount(AppHeader, { global: { plugins: [router] } }).find('a[href^="/handleidingen"]')
    }
    expect((await button(undefined, '/facturen')).exists()).toBe(false)
    expect((await button([], '/facturen')).exists()).toBe(false)

    const guides = [['/facturen'], ['/klanten', '/facturen'], ['/planning']]
    const here = await button(guides, '/facturen/abc')
    expect(here.attributes('aria-label')).toBe('Handleidingen bij dit scherm: 2')
    expect(here.attributes('href')).toBe('/handleidingen?scherm=/facturen/abc')
    expect(here.text()).toBe('2')

    const elsewhere = await button(guides, '/meldingen')
    expect(elsewhere.attributes('href')).toBe('/handleidingen')
    expect(elsewhere.text()).toBe('')
  })

  it('shows a trail of clickable crumbs with the record name last', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/facturen/abc')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    const trail = wrapper.get('[aria-label="Kruimelpad"]')
    expect(trail.findAll('li').map((item) => item.text())).toEqual(['Verkoop', 'Facturen', 'Details'])
    expect(trail.findAll('a').map((link) => link.text())).toEqual(['Verkoop', 'Facturen'])
    expect(trail.get('[aria-current="page"]').text()).toBe('Details')
  })

  it('shows Beheer, group and page for a Beheer screen once the menu names them', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/beheer/koppelingen/dpd')
    const menu = defineComponent({ setup() { useBeheerTrail(() => ({ group: 'Koppelingen', page: 'DPD verzendlabels' })); return () => null } })
    const menuWrapper = mount(menu)
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    const labels = wrapper.get('[aria-label="Kruimelpad"]').findAll('li').map((item) => item.text())
    expect(labels).toEqual(['Beheer', 'Koppelingen', 'DPD verzendlabels'])
    menuWrapper.unmount()
  })

  it('goes to the sign-in page after the server ended the session', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    stubFetch({ 'POST /api/auth/logout': [204] })
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    await wrapper.findAll('button').find((b) => b.text() === 'Uitloggen')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('login')
    // The mobile app on this phone gets no notifications for this user any more.
    expect(pausePush).toHaveBeenCalledWith(owner.id)
  })

  it('stays and says so when signing out fails', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    stubFetch({ 'POST /api/auth/logout': [500, {}] })
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    await wrapper.findAll('button').find((b) => b.text() === 'Uitloggen')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('home')
    expect(wrapper.get('[role="alert"]').text()).toContain('Uitloggen mislukt')
  })
})

describe('AppHeader menu on a narrow screen', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  it('opens the drawer with the menu button and closes it with the backdrop and after navigating', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    const toggle = wrapper.get('button[aria-controls="app-sidebar"]')

    expect(toggle.attributes('aria-expanded')).toBe('false')
    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    expect(wrapper.get('nav').classes()).toContain('open')

    await wrapper.get('button[aria-label="Menu sluiten"]').trigger('click')
    expect(wrapper.get('nav').classes()).not.toContain('open')

    await toggle.trigger('click')
    await router.push('/beveiliging')
    await flushPromises()
    expect(wrapper.get('nav').classes()).not.toContain('open')
  })

  it('shows the group titles of the sidebar', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    expect(wrapper.get('.at-nav-sec-head').text()).toBe('Aanvragen')
  })
})

describe('AppHeader rights', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  it('shows the single entry Beheer only with the right beheer, without its screens', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    expect(wrapper.findAll('.at-nav-sec-head').map((title) => title.text())).toEqual(['Aanvragen', 'Installatie', 'Verkoop'])
    expect(wrapper.findAll('.at-nav-single a').map((link) => link.text())).toEqual(['Bestellingen', 'Website', 'Beheer'])
    expect(wrapper.text()).not.toContain('Gebruikers')
    expect(wrapper.text()).not.toContain('Rollen')

    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['plannen.inzien'] }] }))
    await flushPromises()
    expect(wrapper.findAll('.at-nav-sec-head').map((title) => title.text())).toEqual(['Installatie'])
    expect(wrapper.findAll('.at-nav-single a')).toHaveLength(0)
  })
})

describe('AppHeader parts of the company', () => {
  beforeEach(() => {
    resetSessionForTests()
    localStorage.clear()
  })

  const heads = (wrapper: ReturnType<typeof mount>) => wrapper.findAll('.at-nav-sec-head').map((title) => title.text())

  it('hides the other part after a choice, remembers it per user, and keeps the trail of a screen of the other part', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/bestellingen')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    expect(wrapper.findAll('.at-nav-zone-title').map((title) => title.text())).toEqual(['Aquatechshop', 'Aquatechservice', 'Voor allebei'])

    await wrapper.get('.topbar .part-switch [data-part="aquatechservice"]').trigger('click')
    expect(wrapper.get('.topbar').attributes('data-part')).toBe('aquatechservice')
    expect(wrapper.findAll('.at-nav-zone-title').map((title) => title.text())).toEqual(['Aquatechservice', 'Voor allebei'])
    expect(heads(wrapper)).toEqual(['Aanvragen', 'Installatie', 'Verkoop'])
    expect(wrapper.text()).toContain('Webshopbestellingen')
    expect(localStorage.getItem(`aquatech_part_${owner.id}`)).toBe('aquatechservice')

    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, id: '0193a1c2-7d4e-7f00-8a00-00000000ffff' }] }))
    await flushPromises()
    expect(wrapper.get('.topbar').attributes('data-part')).toBe('both')
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    choosePart('')
  })

  it('shows no bar or menu around the sign-in screens, and keeps the choice of a part', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    choosePart('aquatechshop')
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/wachtwoord-instellen', name: 'set-password', component: { template: '<div />' } }] })
    await router.push('/wachtwoord-instellen')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.find('.topbar').exists()).toBe(false)
    expect(wrapper.find('.at-nav').exists()).toBe(false)
    expect(localStorage.getItem(`aquatech_part_${owner.id}`)).toBe('aquatechshop')
    wrapper.unmount()
    choosePart('')
  })

  it('has no switch, and no choice left, for somebody who sees one part', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    choosePart('aquatechshop')
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['werkorders.inzien'] }] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.find('.part-switch').exists()).toBe(false)
    expect(heads(wrapper)).toEqual(['Installatie'])
  })
})

describe('AppHeader sub-headings and badges', () => {
  beforeEach(() => {
    resetSessionForTests()
    localStorage.removeItem('aquatech_nav_groups')
  })

  it('opens the start page from the head of Installatie and unfolds the group, which a second click leaves open', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/klanten')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    const head = () => wrapper.get('a.at-nav-sec-head')
    expect(head().text()).toBe('Installatie')
    expect(head().attributes('aria-expanded')).toBe('false')

    await head().trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/installatie')
    expect(head().attributes('aria-expanded')).toBe('true')
    expect(wrapper.get('.brand-name').text()).toBe('Installatie')

    await head().trigger('click')
    await flushPromises()
    expect(head().attributes('aria-expanded')).toBe('true')
    expect(router.currentRoute.value.path).toBe('/installatie')
  })

  it('opens only the group that holds the current page and marks Beheer on its screens', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/beheer/kleuren')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    expect(wrapper.findAll('.at-nav-single a').find((link) => link.text() === 'Beheer')?.attributes('aria-current')).toBe('page')
    const open = () => wrapper.findAll('.at-nav-sec').filter((group) => group.classes().includes('open')).map((group) => group.get('.at-nav-sec-head').text())
    expect(open()).toEqual([])

    await router.push('/offertes')
    await flushPromises()
    expect(open()).toEqual(['Verkoop'])

    // A page without a group leaves the menu as it was.
    await router.push('/')
    await flushPromises()
    expect(open()).toEqual(['Verkoop'])
    wrapper.unmount()
  })

  it('leaves a closed Installatie closed when Beheer or a page below it opens (TAK-0681)', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    // Opened in an earlier visit, on a page without a group.
    localStorage.setItem('aquatech_nav_groups', 'Installatie')
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    const open = () => wrapper.findAll('.at-nav-sec.open').map((group) => group.get('.at-nav-sec-head').text())
    expect(open()).toEqual(['Installatie'])

    await router.push('/offertes')
    await flushPromises()
    expect(open()).toEqual(['Verkoop'])
    await wrapper.findAll('.at-nav-sec-head').find((head) => head.text() === 'Verkoop')?.trigger('click')
    expect(open()).toEqual([])

    await wrapper.findAll('.at-nav-single a').find((link) => link.text() === 'Beheer')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.path).toContain('/beheer')
    expect(open()).toEqual([])
    await router.push('/beheer/kleuren')
    await flushPromises()
    expect(open()).toEqual([])
    // Also after loading the page again.
    wrapper.unmount()
    const again = mount(AppHeader, { global: { plugins: [router] } })
    expect(again.findAll('.at-nav-sec.open')).toHaveLength(0)
    again.unmount()
  })

  it('shows the number of unread news next to Nieuws, and nothing at 0', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, news_unread: 3 }] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    const news = wrapper.findAll('a').find((link) => link.text().startsWith('Nieuws') && link.attributes('role') === 'menuitem')
    expect(wrapper.get('.news-count').text()).toBe('3 nieuw')
    expect(news?.get('.at-count').text()).toBe('3 nieuw')

    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, news_unread: 0 }] }))
    await flushPromises()
    expect(wrapper.find('.news-count').exists()).toBe(false)
    expect(wrapper.find('.at-count').exists()).toBe(false)
  })

  it('fills the bell for the user who signs in later, and empties it for the next one', async () => {
    const task = { key: 'a', title: 'Werkorders in te plannen', count: 2, route: '/werkorders', items: [] }
    const routes: Routes = { 'GET /api/me': [401, {}], 'GET /api/tasks': [200, { tasks: [task] }], 'GET /api/news': [200, {}] }
    const calls = stubFetch(routes)
    await refreshSession()
    const router = makeRouter()
    await router.push('/inloggen')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    await flushPromises()
    expect(calls).not.toContain('GET /api/tasks')

    routes['GET /api/me'] = [200, owner]
    await refreshSession()
    await flushPromises()
    expect(calls).toContain('GET /api/tasks')
    expect(openTasks.tasks).toHaveLength(1)

    forgetUser()
    await flushPromises()
    expect(openTasks.tasks).toEqual([])
    wrapper.unmount()
  })
})
