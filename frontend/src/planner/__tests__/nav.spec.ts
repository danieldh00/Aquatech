// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { mountPlannerNav } from '../nav'

vi.mock('@/api/search', () => ({
  search: vi.fn(() =>
    Promise.resolve([{ key: 'customers', title: 'Klanten', items: [{ id: '1', title: 'Jansen', subtitle: 'Nunspeet', href: '/klanten/1' }] }]),
  ),
}))

describe('planner menu', () => {
  // The page mounts the menu once; here every test mounts it again, so its listeners on the document go afterwards.
  const added: Parameters<Document['addEventListener']>[] = []
  beforeEach(() => {
    const add = document.addEventListener.bind(document)
    vi.spyOn(document, 'addEventListener').mockImplementation((...args: Parameters<Document['addEventListener']>) => {
      added.push(args)
      add(...args)
    })
    document.body.innerHTML = '<div class="topbar"></div>'
    document.body.className = ''
  })
  afterEach(() => {
    vi.restoreAllMocks()
    for (const [type, listener, options] of added.splice(0)) document.removeEventListener(type, listener, options)
  })

  it('has a search field that lists hits as links into the app', async () => {
    mountPlannerNav({ rights: ['plannen'] })
    const input = document.querySelector<HTMLInputElement>('.at-search-input')
    expect(input).not.toBeNull()
    if (input === null) return
    input.value = 'jans'
    input.dispatchEvent(new Event('input'))
    await vi.waitFor(() => {
      expect(document.querySelector('.at-search-item')?.getAttribute('href')).toMatch(/\/klanten\/1$/)
    })
    expect(document.querySelector('.at-search-results')?.hasAttribute('hidden')).toBe(false)
  })

  it('Ctrl+K opens the menu and focuses the field', () => {
    mountPlannerNav({ rights: ['plannen'] })
    expect(document.body.classList.contains('nav-open')).toBe(false)
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true }))
    expect(document.body.classList.contains('nav-open')).toBe(true)
    expect(document.activeElement).toBe(document.querySelector('.at-search-input'))
  })

  /** Mounts the menu for an employee and gives the button of the top bar. */
  function menuButton(): HTMLElement {
    mountPlannerNav({ rights: ['plannen.inzien', 'werkorders.inzien', 'planning.inzien'] })
    const button = document.querySelector<HTMLElement>('.topbar .at-nav-toggle')
    if (button === null) throw new Error('no menu button')
    return button
  }
  const isOpen = (): boolean => document.body.classList.contains('nav-open')

  it('has no rail: a button with the text Menu opens the complete menu in the order of the app', () => {
    const button = menuButton()
    expect(button.textContent).toBe('Menu')
    expect(document.querySelector('.at-nav-collapse')).toBeNull()
    expect(isOpen()).toBe(false)
    button.click()
    expect(isOpen()).toBe(true)
    expect(button.getAttribute('aria-expanded')).toBe('true')
    const group = [...document.querySelectorAll('.at-nav-sec')].find((section) => section.querySelector('.at-nav-sec-head')?.textContent.trim() === 'Installatie')
    expect(group?.querySelector('.at-nav-sec-head')?.getAttribute('href')).toMatch(/\/installatie$/)
    expect([...(group?.querySelectorAll('.at-nav-item') ?? [])].map((item) => item.textContent.trim())).toEqual(['Werkorders', 'Planning', 'Beregeningsplanner', 'Plannen', 'Urenstaat', 'Klantdossiers', 'Meldingen'])
  })

  it('shows the part of the company that was chosen in the app', () => {
    localStorage.setItem('aquatech_part_u1', 'aquatechservice')
    const rights = ['plannen.inzien', 'klanten.inzien', 'verkooporders.inzien']
    mountPlannerNav({ id: 'u1', rights })
    const titles = () => [...document.querySelectorAll('.at-nav-zone-title')].map((title) => title.textContent.trim())
    expect(titles()).toEqual(['Aquatechservice', 'Voor allebei'])
    document.querySelector('.at-nav')?.remove()
    mountPlannerNav({ id: 'u2', rights })
    expect(titles()).toEqual(['Aquatechshop', 'Aquatechservice', 'Voor allebei'])
  })

  it('knows a demand of several rights, so Beheer and Vracht are there as in the rest of the app', () => {
    mountPlannerNav({ rights: ['plannen.inzien', 'instellingen.inzien', 'voorraad.inzien', 'gegevens.inkoopprijzen'] })
    const labels = [...document.querySelectorAll('.at-nav-item')].map((item) => item.textContent.trim())
    expect(labels).toContain('Beheer')
    expect(labels).toContain('Vracht')
    expect(labels).not.toContain('Facturen')
  })

  it.each([
    ['the close button', () => { document.querySelector<HTMLElement>('.at-nav-close')?.click() }],
    ['a click outside', () => { document.querySelector<HTMLElement>('.at-nav-backdrop')?.click() }],
    ['Escape', () => { document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })) }],
    ['the entry of the planner itself', () => { document.querySelector<HTMLElement>('.at-nav-item[aria-current="page"]')?.click() }],
  ])('closes with %s and gives the focus back', (_name, close) => {
    const button = menuButton()
    button.click()
    close()
    expect(isOpen()).toBe(false)
    expect(document.activeElement).toBe(button)
  })

  it('keeps its keys away from the plan while it is open', () => {
    const planner = vi.fn()
    window.addEventListener('keydown', planner)
    const button = menuButton()
    button.click()
    for (const key of ['Delete', 'Escape']) document.activeElement?.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }))
    expect(planner).not.toHaveBeenCalled()
    document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'Delete', bubbles: true }))
    expect(planner).toHaveBeenCalledOnce()
    window.removeEventListener('keydown', planner)
  })
})
