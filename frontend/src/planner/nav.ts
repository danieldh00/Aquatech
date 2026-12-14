/**
 * Sidebar of the planner page, built like the one of the old app (shared/sidebar.js): the planner is its own page, so it
 * gets the same rail (icons only, folds out to the full menu) from the entries of `navigation`, and on a phone a drawer
 * behind the menu button of the top bar. Entries follow the rights and modules of the signed-in user.
 */
import './ui/sidebar.css'

import { createMemoryHistory, createRouter } from 'vue-router'

import { search } from '@/api/search'
import { NAV_ICONS } from '@/components/nav-icons'
import { blocksOf, navigation, visibleNavigation, type NavGroup, type NavItem } from '@/navigation'
import { routes } from '@/router/routes'

/** Only resolves paths (no guards, no browser history), so the planner page does not load the app's router. */
const resolver = createRouter({ history: createMemoryHistory(), routes })

const SEARCH_HTML = `<div class="at-nav-search" role="search"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input type="search" class="at-search-input" placeholder="Zoeken (Ctrl+K)" aria-label="Zoeken in klanten, offertes, werkorders, facturen en artikelen" autocomplete="off" spellcheck="false" maxlength="80" aria-controls="at-search-results" aria-expanded="false">
    <div class="at-search-results" id="at-search-results" role="listbox" hidden></div></div>`
const COMPACT_KEY = 'aquatech_nav_compact'
const LOGO = '/app/logo-white.png'
const LOGO_MARK = '/app/logo-icon.png'

/** What the planner page knows about the user (a part of /api/me). */
export interface NavUser {
  rights: string[]
  modules?: Record<string, boolean>
  news_unread?: number
}

/** Reads the remembered rail choice; storage can be blocked. */
function remembered(): string | null {
  try {
    return localStorage.getItem(COMPACT_KEY)
  } catch {
    return null
  }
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
 * Search field of the sidebar (same as in the app): types after a pause, groups per kind, Ctrl+K or / focuses it.
 * @param nav the sidebar element
 * @param expand opens the rail when the field is used while it is folded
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
    input.setAttribute('aria-expanded', 'true')
  }
  const hide = (): void => {
    panel.hidden = true
    input.setAttribute('aria-expanded', 'false')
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
    if (event.key === 'Escape') hide()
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
  })
}

/** The icon of an entry as inline SVG. */
function iconOf(name: string | undefined): string {
  const paths = NAV_ICONS[name ?? 'module'] ?? NAV_ICONS.module ?? ''
  return `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">${paths}</svg>`
}

/** One entry as a link; the planner itself is the current page. */
function linkOf(item: NavItem, user: NavUser): string {
  const href = hrefOf(item)
  const current = href === '/app/beregening/' ? ' aria-current="page"' : ''
  const badge = item.count === 'news_unread' && (user.news_unread ?? 0) > 0 ? `<span class="news-count">${String(user.news_unread)}</span>` : ''
  return `<a class="at-nav-item" href="${escapeHtml(href)}" title="${escapeHtml(item.label)}"${current}><span class="at-nav-ico">${iconOf(item.icon)}${badge}</span><span class="at-nav-label">${escapeHtml(item.label)}</span></a>`
}

/** A group with a head (icon, title, arrow) and its entries; the group of the planner is open. */
function sectionOf(group: NavGroup, user: NavUser): string {
  const hasPlanner = group.items.some((item) => item.href === '/app/beregening/')
  const body = blocksOf(group.items)
    .map((block) => `${block.section === null ? '' : `<div class="at-nav-subhead">${escapeHtml(block.section)}</div>`}${block.items.map((item) => linkOf(item, user)).join('')}`)
    .join('')
  return `<div class="at-nav-list"><div class="at-nav-sec${hasPlanner ? ' open has-active' : ''}">
    <button type="button" class="at-nav-sec-head" aria-expanded="${String(hasPlanner)}"><span class="at-nav-ico">${iconOf(group.icon)}</span><span class="at-nav-label">${escapeHtml(group.title ?? '')}</span><svg class="ico at-nav-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
    <div class="at-nav-list at-nav-sec-body">${body}</div></div></div>`
}

/**
 * Builds the sidebar and the menu button of the top bar. Does nothing for a customer (no sidebar in the old app either).
 * @param user rights, modules and news counter of the signed-in user
 */
export function mountPlannerNav(user: NavUser): void {
  const rights = new Set(user.rights)
  const groups = visibleNavigation(navigation, (right) => rights.has(right), (module) => user.modules?.[module] !== false)
  const top = groups.filter((group) => group.place === 'top')
  const single = groups.filter((group) => group.place === 'single')
  const footer = groups.filter((group) => group.place === 'footer')
  const sections = groups.filter((group) => group.place === undefined)
  const body = document.body
  const nav = document.createElement('nav')
  nav.className = 'at-nav'
  nav.id = 'at-nav'
  nav.setAttribute('aria-label', 'Hoofdmenu')
  nav.innerHTML = `<div class="at-nav-head">
    <a class="at-nav-brand" href="/app/" title="Overzicht"><img class="at-nav-logo" src="${LOGO}" alt="AquaTech Service"><img class="at-nav-mark" src="${LOGO_MARK}" alt="AquaTech Service"></a>
    <button type="button" class="at-nav-close" aria-label="Menu sluiten" title="Menu sluiten">✕</button></div>
    ${SEARCH_HTML}
    ${top.map((group) => `<div class="at-nav-list at-nav-top">${group.items.map((item) => linkOf(item, user)).join('')}</div>`).join('')}
    ${sections.map((group) => sectionOf(group, user)).join('')}
    ${single.map((group) => `<div class="at-nav-list at-nav-single">${group.items.map((item) => linkOf(item, user)).join('')}</div>`).join('')}
    <div class="at-nav-list at-nav-foot">${footer.map((group) => group.items.map((item) => linkOf(item, user)).join('')).join('')}</div>
    <button type="button" class="at-nav-collapse" title="Zijbalk in- of uitklappen" aria-label="Zijbalk in- of uitklappen"><span class="at-nav-ico"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></span><span class="at-nav-label">Inklappen</span></button>`
  const backdrop = document.createElement('div')
  backdrop.className = 'at-nav-backdrop'
  body.append(nav, backdrop)

  const toggle = document.createElement('button')
  toggle.type = 'button'
  toggle.className = 'at-nav-toggle'
  toggle.title = 'Modules'
  toggle.setAttribute('aria-label', 'Modules')
  toggle.setAttribute('aria-controls', 'at-nav')
  toggle.setAttribute('aria-expanded', 'false')
  toggle.innerHTML = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>'
  document.querySelector('.topbar')?.prepend(toggle)

  /** Opens or closes the drawer (narrow screen). */
  const setOpen = (open: boolean): void => {
    body.classList.toggle('nav-open', open)
    toggle.setAttribute('aria-expanded', String(open))
  }
  toggle.addEventListener('click', () => { setOpen(!body.classList.contains('nav-open')) })
  backdrop.addEventListener('click', () => { setOpen(false) })
  nav.querySelector('.at-nav-close')?.addEventListener('click', () => { setOpen(false) })
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') setOpen(false)
  })
  for (const head of nav.querySelectorAll<HTMLElement>('.at-nav-sec-head')) {
    head.addEventListener('click', () => {
      const section = head.parentElement
      const open = section?.classList.toggle('open') ?? false
      head.setAttribute('aria-expanded', String(open))
    })
  }
  nav.querySelector('.at-nav-collapse')?.addEventListener('click', () => {
    const next = !body.classList.contains('nav-compact')
    body.classList.toggle('nav-compact', next)
    try {
      localStorage.setItem(COMPACT_KEY, next ? '1' : '0')
    } catch {
      // No storage: the choice does not survive a reload.
    }
    window.dispatchEvent(new Event('resize'))
  })

  mountSearch(nav, () => {
    if (body.classList.contains('nav-compact') && window.innerWidth >= 900) body.classList.remove('nav-compact')
  })

  // The top bar height sets the height of the sidebar head, so the line under the logo meets the top bar.
  const bar = document.querySelector('.topbar')
  const measure = (): void => {
    if (bar !== null) document.documentElement.style.setProperty('--at-topbar-h', `${String(bar.getBoundingClientRect().height)}px`)
  }
  measure()
  window.addEventListener('resize', measure)

  body.classList.add('has-nav')
  // The planner starts with the rail, unless the user chose otherwise (same remembered choice as the rest of the app).
  const saved = remembered()
  body.classList.toggle('nav-compact', saved === null ? true : saved === '1')
}
