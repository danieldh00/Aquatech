// The browser scripts of the shop, run for real in jsdom (Melding: TAK-0533): the menu with the keyboard (menu.js), one order for
// a double click (afrekenen.js) and the wholesale list (groothandel.js); and the rules of winkel.css these depend on.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const asset = (name: string): string => readFileSync(resolve(__dirname, '../../../shop-assets', name), 'utf8')
const press = (element: Element, key: string): KeyboardEvent => {
  const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true })
  element.dispatchEvent(event)
  return event
}

/**
 * Runs a shop script on a page; its own scope, so the same script can run again in the next test.
 * @param name The file in shop-assets.
 * @param body The page.
 */
function run(name: string, body: string): void {
  document.body.innerHTML = body
  window.eval(`(() => {${asset(name)}})()`)
}

describe('menu.js', () => {
  const group = (name: string): string => `<li class="nav-group"><span class="nav-heading" tabindex="0">${name}</span><ul class="nav-drop"><li><a href="#${name}">${name} 1</a></li></ul></li>`
  beforeEach(() => {
    run('menu.js', `<ul class="nav-bar">${group('Pompen')}${group('Slangen')}</ul>`)
  })
  const groups = (): HTMLElement[] => [...document.querySelectorAll<HTMLElement>('.nav-group')]
  const heading = (index: number): HTMLElement => groups()[index]?.querySelector('.nav-heading') as HTMLElement

  it('says that a group opens, and opens it with Enter or space instead of by focus', () => {
    expect(document.querySelector('.nav-bar')?.classList.contains('by-button')).toBe(true)
    expect(heading(0).getAttribute('role')).toBe('button')
    heading(0).focus()
    expect(heading(0).getAttribute('aria-expanded')).toBe('false')
    expect(press(heading(0), 'Enter').defaultPrevented).toBe(true)
    expect(groups()[0]?.classList.contains('open')).toBe(true)
    expect(heading(0).getAttribute('aria-expanded')).toBe('true')
    press(heading(0), ' ')
    expect(groups()[0]?.classList.contains('open')).toBe(false)
  })

  it('closes with Escape and gives the focus back to the heading', () => {
    heading(0).focus()
    press(heading(0), 'Enter')
    const link = groups()[0]?.querySelector('a') as HTMLElement
    link.focus()
    press(link, 'Escape')
    expect(heading(0).getAttribute('aria-expanded')).toBe('false')
    expect(document.activeElement).toBe(heading(0))
  })

  it('closes when the focus goes to the next group', () => {
    heading(0).focus()
    heading(0).click()
    expect(groups()[0]?.classList.contains('open')).toBe(true)
    heading(1).focus()
    expect(groups()[0]?.classList.contains('open')).toBe(false)
  })
})

describe('afrekenen.js', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    run('afrekenen.js', '<form action="./" id="kassa"><button type="submit" hidden>Bestelling plaatsen</button><button class="update-totals" type="submit" value="update">Totaal bijwerken</button></form><button type="submit" form="kassa" id="plaats">Bestelling plaatsen</button>')
    return () => { vi.useRealTimers() }
  })
  const place = (): HTMLButtonElement => document.querySelector('#plaats') as HTMLButtonElement
  const submit = (submitter: Element | null, stopped = false): void => {
    const event = new SubmitEvent('submit', { bubbles: true, cancelable: true, submitter: submitter as HTMLElement })
    if (stopped) document.addEventListener('submit', (sent) => { sent.preventDefault() }, { once: true })
    document.querySelector('form')?.dispatchEvent(event)
    expect(place().disabled).toBe(false)
    vi.runAllTimers()
  }

  it('switches the order button off once the form is on its way, and on again after the back button', () => {
    submit(place())
    expect(place().disabled).toBe(true)
    window.dispatchEvent(new Event('pageshow'))
    expect(place().disabled).toBe(false)
  })

  it('leaves the button on when the form was stopped or only works out the total', () => {
    submit(place(), true)
    expect(place().disabled).toBe(false)
    submit(document.querySelector('.update-totals'))
    expect(place().disabled).toBe(false)
  })
})

describe('groothandel.js with a large catalogue', () => {
  const open = (...codes: string[]): void => {
    run('groothandel.js', `<form data-wholesale-form data-wholesale-paged>${codes.map((code) => `<input type="number" name="q:${code}" data-wholesale-qty data-pack="5" data-minimum="1">`).join('')}<span data-wholesale-summary></span></form>`)
  }
  const field = (code: string): HTMLInputElement => document.querySelector(`[name="q:${code}"]`) as HTMLInputElement
  const type = (code: string, value: string): void => {
    field(code).value = value
    field(code).dispatchEvent(new Event('change'))
  }
  const summary = (): string => document.querySelector('[data-wholesale-summary]')?.textContent ?? ''
  beforeEach(() => { sessionStorage.clear() })

  it('keeps the quantities of the other pages, shows them again and sends them along', () => {
    open('A', 'B')
    type('A', '7')
    expect(summary()).toBe('1 artikel, 10 stuks klaar om te bestellen')

    open('C')
    expect(summary()).toBe('1 artikel, 10 stuks klaar om te bestellen')
    type('C', '5')

    open('A', 'B')
    expect(field('A').value).toBe('10')
    expect(summary()).toBe('2 artikelen, 15 stuks klaar om te bestellen')
    const form = document.querySelector('form') as HTMLFormElement
    form.dispatchEvent(new Event('submit'))
    expect([...new FormData(form).entries()]).toEqual([['q:A', '10'], ['q:C', '5']])

    open('A', 'C')
    expect(field('A').value).toBe('')
    expect(summary()).toBe('Vul bij de artikelen een aantal in.')
  })

  it('forgets a quantity that was cleared', () => {
    open('A')
    type('A', '5')
    type('A', '')
    open('B')
    expect(summary()).toBe('Vul bij de artikelen een aantal in.')
  })
})

describe('winkel.css', () => {
  it('hides the wholesale rows that do not match on a phone too', () => {
    const css = asset('winkel.css')
    const cards = css.slice(css.indexOf('.cart-table tbody tr { display: grid;'))
    expect(cards.slice(0, cards.indexOf('\n}'))).toContain('.cart-table tbody tr[hidden] { display: none; }')
  })

  it('opens a group by focus only without script', () => {
    expect(asset('winkel.css')).not.toMatch(/(^|, )\.nav-group:focus-within > \.nav-drop/m)
  })
})
