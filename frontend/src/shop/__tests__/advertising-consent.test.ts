// Google Ads and Tag Manager in the shop (analytiek.js, Melding: TAK-0596): what loads for which choice, and that a purchase counts
// once. The real browser script runs in jsdom.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, describe, expect, it, vi } from 'vitest'

const script = readFileSync(resolve(__dirname, '../../../shop-assets/analytiek.js'), 'utf8')
const CONSENT = 'aquatech_shop_consent'
const GA = 'G-TEST1234'
const ADS = 'AW-123456789/AbC-dEf'
const GTM = 'GTM-TEST123'

interface Page { analytics?: string; clarity?: string; ads?: string; tagManager?: string; internal?: boolean; events?: { name: string; params: Record<string, unknown> }[] }
interface Win { dataLayer?: ArrayLike<unknown>[] }

const purchase = { name: 'purchase', params: { transaction_id: 'WEB-1', value: 121, currency: 'EUR', items: [] } }

/** What the script listens to on the document; removed before the next page, because jsdom keeps the same document. */
const listeners: Parameters<typeof document.addEventListener>[] = []

/** Opens a page of the shop with these services, as a new page load. */
function open(page: Page): void {
  delete (window as unknown as Win).dataLayer
  const fresh = document.implementation.createHTMLDocument('')
  document.documentElement.replaceChildren(...fresh.documentElement.childNodes)
  const values: Record<string, string | undefined> = {
    'data-shop-analytics': page.analytics, 'data-shop-clarity': page.clarity, 'data-shop-ads': page.ads, 'data-shop-tag-manager': page.tagManager,
    'data-internal': page.internal ? '1' : undefined, 'data-shop-events': page.events ? JSON.stringify(page.events) : undefined,
  }
  for (const [name, value] of Object.entries(values)) if (value) document.body.setAttribute(name, value)
  for (const [type, listener] of listeners.splice(0)) document.removeEventListener(type, listener)
  const listen = vi.spyOn(document, 'addEventListener')
  window.eval(script)
  listeners.push(...listen.mock.calls)
  listen.mockRestore()
}

/** Keeps an earlier choice, as the script writes it. */
function choose(choice: { analytics?: boolean; marketing?: boolean }): void {
  localStorage.setItem(CONSENT, JSON.stringify({ v: 1, ...choice, at: '2026-12-01T10:00:00.000Z' }))
}

const scripts = (): string[] => [...document.querySelectorAll('script[src]')].map((element) => (element as HTMLScriptElement).src.replace('https://www.googletagmanager.com/', ''))
const layer = (): unknown[][] => [...((window as unknown as Win).dataLayer ?? [])].map((entry) => Array.from(entry))
const events = (): [string, Record<string, unknown>][] => layer().filter((entry) => entry[0] === 'event').map((entry) => [entry[1] as string, entry[2] as Record<string, unknown>])
const lastConsent = (): unknown => layer().filter((entry) => entry[0] === 'consent' && entry[1] === 'update').pop()?.[2]
const button = (label: string): void => { [...document.querySelectorAll('button')].filter((element) => element.textContent === label).pop()?.click() }
/** Opens the settings window as the link in the footer does. */
const settings = (): void => {
  document.body.insertAdjacentHTML('beforeend', '<button type="button" data-consent-settings>Cookie-instellingen</button>')
  document.querySelector<HTMLElement>('[data-consent-settings]')?.click()
}
const banner = (): Element | null => document.querySelector('[data-consent-banner]')
const checked = (category: string): boolean | undefined => document.querySelector<HTMLInputElement>(`[data-consent-${category}]`)?.checked

describe('advertising in the shop', () => {
  afterEach(() => { localStorage.clear() })

  it('loads nothing before a choice and nothing after a refusal', () => {
    open({ analytics: GA, tagManager: GTM, events: [purchase] })
    expect(scripts()).toEqual([])
    expect(events()).toEqual([])
    expect(banner()?.textContent).toContain('advertenties')
    expect(banner()?.textContent).not.toMatch(/google|tag manager|clarity/i)
    button('Weigeren')
    expect(scripts()).toEqual([])
    expect(events()).toEqual([])
    expect(banner()).toBeNull()
  })

  it('never ticks Marketing beforehand and saves the choice per category', () => {
    open({ analytics: GA, ads: ADS })
    button('Instellingen')
    expect(checked('analytics')).toBe(true)
    expect(checked('marketing')).toBe(false)
    button('Keuze opslaan')
    expect(scripts()).toEqual([`gtag/js?id=${GA}`])
    expect(lastConsent()).toEqual({ analytics_storage: 'granted', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' })
    expect(JSON.parse(localStorage.getItem(CONSENT) ?? '{}')).toMatchObject({ analytics: true, marketing: false })
  })

  it('loads only Google Ads when only Marketing is allowed', () => {
    choose({ analytics: false, marketing: true })
    open({ analytics: GA, ads: ADS, events: [purchase] })
    expect(scripts()).toEqual(['gtag/js?id=AW-123456789'])
    expect(lastConsent()).toEqual({ analytics_storage: 'denied', ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted' })
    expect(events()).toEqual([['conversion', { send_to: ADS, value: 121, currency: 'EUR', transaction_id: 'WEB-1' }]])
  })

  it('counts a purchase once per service, also after a reload', () => {
    choose({ analytics: true, marketing: true })
    open({ analytics: GA, ads: ADS, events: [purchase] })
    expect(events()).toEqual([
      ['conversion', { send_to: ADS, value: 121, currency: 'EUR', transaction_id: 'WEB-1' }],
      ['purchase', { ...purchase.params, send_to: GA }],
    ])
    open({ analytics: GA, ads: ADS, events: [purchase] })
    expect(events()).toEqual([])
  })

  it('leaves the purchase to the container when Tag Manager is on', () => {
    choose({ analytics: true, marketing: true })
    open({ analytics: GA, tagManager: GTM, events: [purchase] })
    expect(scripts()).toEqual([`gtag/js?id=${GA}`, `gtm.js?id=${GTM}`])
    expect(events()).toEqual([['purchase', purchase.params]])
  })

  it('does not load the container for someone who only allows Analytisch', () => {
    choose({ analytics: true, marketing: false })
    open({ analytics: GA, tagManager: GTM, events: [purchase] })
    expect(scripts()).toEqual([`gtag/js?id=${GA}`])
  })

  it('asks again when Marketing is new, and leaves it off until there is an answer', () => {
    choose({ analytics: true })
    open({ analytics: GA, ads: ADS })
    expect(scripts()).toEqual([`gtag/js?id=${GA}`])
    expect(banner()).not.toBeNull()
    button('Accepteren')
    expect(events()).toEqual([])
    expect(lastConsent()).toMatchObject({ ad_storage: 'granted' })
    open({ analytics: GA, ads: ADS })
    expect(banner()).toBeNull()
  })

  it('asks only about the new category and keeps the earlier answer about the other', () => {
    choose({ analytics: false })
    open({ analytics: GA, ads: ADS })
    expect(banner()?.textContent).not.toContain('anoniem')
    button('Accepteren')
    expect(JSON.parse(localStorage.getItem(CONSENT) ?? '{}')).toMatchObject({ analytics: false, marketing: true })
    expect(scripts()).toEqual(['gtag/js?id=AW-123456789'])
  })

  it('still converts a purchase when Marketing is allowed on the thank-you page itself, once', () => {
    choose({ analytics: true })
    open({ analytics: GA, ads: ADS, events: [purchase] })
    expect(events()).toEqual([['purchase', purchase.params]])
    button('Accepteren')
    const conversion = ['conversion', { send_to: ADS, value: 121, currency: 'EUR', transaction_id: 'WEB-1' }]
    expect(events().slice(1)).toEqual([conversion])
    settings()
    button('Alles accepteren')
    expect(events().slice(1)).toEqual([conversion])
  })

  it('still measures a purchase when Analytisch is allowed after Marketing on the thank-you page', () => {
    choose({ analytics: false, marketing: true })
    open({ analytics: GA, ads: ADS, events: [purchase] })
    settings()
    button('Alles accepteren')
    settings()
    button('Alles accepteren')
    expect(events().map(([name, fields]) => [name, fields.send_to])).toEqual([['conversion', ADS], ['purchase', GA]])
  })

  it('does not lose the purchase when only Clarity was allowed before Marketing', () => {
    choose({ analytics: true })
    open({ clarity: 'k1l2m3n4o5', tagManager: GTM, events: [purchase] })
    expect(events()).toEqual([])
    button('Accepteren')
    expect(events()).toEqual([['purchase', purchase.params]])
  })

  it('does not ask again in a shop without advertising', () => {
    choose({ analytics: false })
    open({ analytics: GA })
    expect(banner()).toBeNull()
  })

  it('stops and removes the advertising cookies after a withdrawal', () => {
    document.cookie = '_gcl_au=1; path=/'
    choose({ analytics: false, marketing: true })
    open({ analytics: GA, ads: ADS })
    document.body.insertAdjacentHTML('beforeend', '<form data-item=\'{"item_id":"A","price":1}\'><input name="action" value="add"></form>')
    settings()
    expect(checked('marketing')).toBe(true)
    button('Alles weigeren')
    settings()
    button('Alles weigeren')
    document.querySelector('form')?.dispatchEvent(new Event('submit', { bubbles: true }))
    expect(lastConsent()).toMatchObject({ ad_storage: 'denied' })
    expect(events()).toEqual([])
    expect(document.cookie).not.toContain('_gcl_au')
  })

  it('tells Google that there is no user data before anything loads, so it does not look for e-mail addresses on the page', () => {
    choose({ analytics: true, marketing: true })
    open({ analytics: GA, ads: ADS, events: [purchase] })
    const calls = layer()
    const none = calls.findIndex((entry) => entry[0] === 'set' && entry[1] === 'user_data' && entry[2] === null)
    expect(none).toBeGreaterThan(-1)
    expect(none).toBeLessThan(calls.findIndex((entry) => entry[0] === 'config'))
  })

  it('never advertises to staff', () => {
    choose({ analytics: true, marketing: true })
    open({ analytics: GA, tagManager: GTM, internal: true, events: [purchase] })
    expect(scripts()).toEqual([`gtag/js?id=${GA}`])
    expect(lastConsent()).toMatchObject({ ad_storage: 'denied' })
  })
})
