/**
 * Main menu of the planner page. The planner is its own page and the drawing gets the full width, so there is no sidebar
 * or icon rail: the button "Menu" in the top bar opens the complete menu, with text, as a panel over the drawing
 * (TAK-0352). The entries come from `navigation` and follow the rights and modules of the signed-in user.
 */
import './ui/sidebar.css'

import { createMemoryHistory, createRouter } from 'vue-router'

import { search } from '@/api/search'
import { NAV_ICONS } from '@/components/nav-icons'
import { blocksOf, forPart, navigation, partsIn, visibleNavigation, zonesOf, type NavGroup, type NavItem, type NavZone } from '@/navigation'
import { partOf, PARTS } from '@/part'
import { routes } from '@/router/routes'
import { meets } from '@/session'

/** Only resolves paths (no guards, no browser history), so the planner page does not load the app's router. */
const resolver = createRouter({ history: createMemoryHistory(), routes })

const SEARCH_HTML = `<div class="at-nav-search" role="search"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input type="search" class="at-search-input" placeholder="Zoeken (Ctrl+K)" aria-label="Zoeken in klanten, offertes, bestellingen, werkorders, facturen, artikelen en inkoop" autocomplete="off" spellcheck="false" maxlength="80" aria-controls="at-search-results">
    <div class="at-search-results" id="at-search-results" role="listbox" hidden></div></div>`
/** Address of the planner itself: its entry is the current page. */
const PLANNER = '/app/beregening/'

/** What the planner page knows about the user (a part of /api/me). */
export interface NavUser {
  id?: string
  rights: string[]
  modules?: Record<string, boolean>
  news_unread?: number
}

/** Escapes text for use in HTML. */
function escapeHtml(text: string): string {
  return text.replace(/[&<>"]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[char] ?? char)
}

/** The address of an entry: its own page address, or the path of its route in the app. */
function hrefOf(item: NavItem): string {
  if (item.href !== undefined) return item.href
  return item.to === undefined ? '#' : import.meta.env.BASE_URL.replace(/\/$/, '') + resolver.resolve(item.to).href
}

/**
 * Search field of the menu (same as in the app): types after a pause, groups per kind, Ctrl+K or / focuses it.
 * @param nav the menu element
 * @param expand opens the menu when the field is used while it is closed
 */
function mountSearch(nav: HTMLElement, expand: () => void): void {
  const input = nav.querySelector<HTMLInputElement>('.at-search-input')
  const panel = nav.querySelector<HTMLElement>('.at-search-results')
  if (input === null || panel === null) return
  const base = import.meta.env.BASE_URL.replace(/\/$/, '')
  let timer: ReturnType<typeof setTimeout> | undefined
  let controller: AbortController | undefined
  const show = (html: string): void => {
    panel.innerHTML = html
    panel.hidden = false
  }
  const hide = (): void => {
    panel.hidden = true
  }
  const run = async (): Promise<void> => {
    controller?.abort()
    const text = input.value.trim()
    if (text.length < 2) {
      hide()
      return
    }
    controller = new AbortController()
    try {
      const groups = await search(text, controller.signal)
      show(groups.map((group) => `<div class="at-search-group" role="group" aria-label="${escapeHtml(group.title)}"><div class="at-search-title">${escapeHtml(group.title)}</div>${group.items.map((entry) => `<a class="at-search-item" href="${escapeHtml(base + entry.href)}"><span class="at-search-main">${escapeHtml(entry.title)}</span>${entry.subtitle === '' ? '' : `<span class="at-search-sub">${escapeHtml(entry.subtitle)}</span>`}</a>`).join('')}</div>`).join('') || '<div class="at-search-empty">Niets gevonden.</div>')
    } catch (error) {
      if (error instanceof DOMException && error.name === 'AbortError') return
      show('<div class="at-search-empty">Zoeken lukt nu niet.</div>')
    }
  }
  input.addEventListener('input', () => {
    clearTimeout(timer)
    timer = setTimeout(() => void run(), 250)
  })
  input.addEventListener('keydown', (event) => {
    // The first Escape closes the results, the next one the menu.
    if (event.key === 'Escape' && !panel.hidden) {
      hide()
      event.stopPropagation()
    }
  })
  document.addEventListener('click', (event) => {
    if (event.target instanceof Node && !nav.querySelector('.at-nav-search')?.contains(event.target)) hide()
  })
  document.addEventListener('keydown', (event) => {
    const target = event.target
    const typing = target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))
    const ctrlK = (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k'
    if (ctrlK || (event.key === '/' && !typing)) {
      event.preventDefault()
      expand()
      input.focus()
    }
  }, true)
}

/** The icon of an entry as inline SVG. */
function iconOf(name: string | undefined): string {
  const paths = NAV_ICONS[name ?? 'module'] ?? NAV_ICONS.module ?? ''
  return `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">${paths}</svg>`
}

/** One entry as a link; the planner itself is the current page. */
function linkOf(item: NavItem, user: NavUser): string {
  const href = hrefOf(item)
  const current = href === PLANNER ? ' aria-current="page"' : ''
  const badge = item.count === 'news_unread' && (user.news_unread ?? 0) > 0 ? `<span class="news-count">${String(user.news_unread)}</span>` : ''
  return `<a class="at-nav-item" href="${escapeHtml(href)}" title="${escapeHtml(item.label)}"${current}><span class="at-nav-ico">${iconOf(item.icon)}${badge}</span><span class="at-nav-label">${escapeHtml(item.label)}</span></a>`
}

/** A group with a head (icon, title, arrow) and its entries; the group of the planner is open. A head with a start page is a link to it. */
function sectionOf(group: NavGroup, user: NavUser): string {
  const hasPlanner = group.items.some((item) => item.href === PLANNER)
  const body = blocksOf(group.items)
    .map((block) => `${block.section === null ? '' : `<div class="at-nav-subhead">${escapeHtml(block.section)}</div>`}${block.items.map((item) => linkOf(item, user)).join('')}`)
    .join('')
  const [open, close] = group.to === undefined
    ? ['button type="button"', 'button']
    : [`a href="${escapeHtml(hrefOf({ label: group.title ?? '', to: group.to }))}"`, 'a']
  return `<div class="at-nav-list"><div class="at-nav-sec${hasPlanner ? ' open has-active' : ''}">
    <${open} class="at-nav-sec-head" aria-expanded="${String(hasPlanner)}"><span class="at-nav-ico">${iconOf(group.icon)}</span><span class="at-nav-label">${escapeHtml(group.title ?? '')}</span><svg class="ico at-nav-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></${close}>
    <div class="at-nav-list at-nav-sec-body">${body}</div></div></div>`
}

/** The groups of one part of the company with its title, as in the app (Melding: TAK-0621). */
function zoneOf(zone: NavZone, user: NavUser, bothParts: boolean): string {
  const part = PARTS.find((item) => item.key === zone.part)
  const label = part?.label ?? (zone.part === 'both' && bothParts ? 'Voor allebei' : '')
  const title = label === '' ? '' : `<div class="at-nav-zone-title">${part ? iconOf(part.icon) : ''}<span class="at-nav-label">${label}</span></div>`
  const groups = zone.groups.map((group) => (group.place === 'single'
    ? `<div class="at-nav-list at-nav-single">${group.items.map((item) => linkOf(item, user)).join('')}</div>`
    : sectionOf(group, user)))
  return `<div class="at-nav-zone" data-part="${zone.part ?? ''}">${title}${groups.join('')}</div>`
}

/**
 * Builds the menu panel and its button in the top bar. Does nothing for a customer (no sidebar in the old app either).
 * @param user rights, modules and news counter of the signed-in user
 */
export function mountPlannerNav(user: NavUser): void {
  const all = visibleNavigation(navigation, (right) => meets(user.rights, right), (module) => user.modules?.[module] !== false)
  const bothParts = partsIn(all).size === PARTS.length
  const groups = bothParts && user.id !== undefined ? forPart(all, partOf(user.id)) : all
  const top = groups.filter((group) => group.place === 'top')
  const footer = groups.filter((group) => group.place === 'footer')
  const body = document.body
  const nav = document.createElement('nav')
  nav.className = 'at-nav'
  nav.id = 'at-nav'
  nav.setAttribute('aria-label', 'Hoofdmenu')
  nav.innerHTML = `<div class="at-nav-head">
    <a class="at-nav-brand" href="/app/" title="Overzicht"><span class="hub-logo at-nav-logo">AquaTech Hub</span></a>
    <button type="button" class="at-nav-close" aria-label="Menu sluiten" title="Menu sluiten">✕</button></div>
    ${SEARCH_HTML}
    ${top.map((group) => `<div class="at-nav-list at-nav-top">${group.items.map((item) => linkOf(item, user)).join('')}</div>`).join('')}
    ${zonesOf(groups).map((zone) => zoneOf(zone, user, bothParts)).join('')}
    <div class="at-nav-list at-nav-foot">${footer.map((group) => group.items.map((item) => linkOf(item, user)).join('')).join('')}</div>`
  const backdrop = document.createElement('div')
  backdrop.className = 'at-nav-backdrop'
  body.append(nav, backdrop)

  const toggle = document.createElement('button')
  toggle.type = 'button'
  toggle.className = 'at-nav-toggle'
  toggle.title = 'Hoofdmenu'
  toggle.setAttribute('aria-controls', 'at-nav')
  toggle.setAttribute('aria-expanded', 'false')
  toggle.innerHTML = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg><span>Menu</span>'
  document.querySelector('.topbar')?.prepend(toggle)

  const closeButton = nav.querySelector<HTMLElement>('.at-nav-close')
  const isOpen = (): boolean => body.classList.contains('nav-open')
  /** Opens or closes the panel; the focus goes along, so the keyboard never works on something out of sight. */
  const setOpen = (open: boolean): void => {
    if (open === isOpen()) return
    body.classList.toggle('nav-open', open)
    toggle.setAttribute('aria-expanded', String(open))
    if (open) closeButton?.focus()
    else toggle.focus()
  }
  toggle.addEventListener('click', () => { setOpen(!isOpen()) })
  backdrop.addEventListener('click', () => { setOpen(false) })
  closeButton?.addEventListener('click', () => { setOpen(false) })
  // The planner listens on the window (Escape drops a line being drawn, Delete removes the selection): while the menu is
  // open its keys stay here, so opening and closing it never changes the plan.
  document.addEventListener('keydown', (event) => {
    if (!isOpen()) return
    event.stopPropagation()
    if (event.key === 'Escape') setOpen(false)
  })
  for (const head of nav.querySelectorAll<HTMLElement>('button.at-nav-sec-head')) {
    head.addEventListener('click', () => {
      const section = head.parentElement
      const open = section?.classList.toggle('open') ?? false
      head.setAttribute('aria-expanded', String(open))
    })
  }
  // The entry of the planner itself only closes the menu; loading the page again would start the plan over.
  nav.querySelector('[aria-current="page"]')?.addEventListener('click', (event) => {
    event.preventDefault()
    setOpen(false)
  })

  mountSearch(nav, () => { setOpen(true) })

  // The top bar height sets the height of the menu head, so the line under the logo meets the top bar.
  const bar = document.querySelector('.topbar')
  const measure = (): void => {
    if (bar !== null) document.documentElement.style.setProperty('--at-topbar-h', `${String(bar.getBoundingClientRect().height)}px`)
  }
  measure()
  window.addEventListener('resize', measure)

  body.classList.add('has-nav')
}
