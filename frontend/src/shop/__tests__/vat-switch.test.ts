// The price switch without reload (btw-wissel.js): runs the real browser script in jsdom with a mocked server.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const script = readFileSync(resolve(__dirname, '../../../../hub/backend/src/webshop/storefront-vat-switch.js'), 'utf8')

const page = (excl: boolean, extra = ''): string => `<body><nav class="vat-switch"><a href="btw/incl/" ${excl ? '' : 'aria-current="true"'}>Incl.</a><a href="btw/excl/" ${excl ? 'aria-current="true"' : ''}>Excl.</a></nav><main><p class="price">${excl ? '10,00' : '12,10'}</p><input name="q"><select data-sub-item-select><option value="a" data-price="${excl ? '10,00' : '12,10'}" selected>A</option></select>${extra}</main></body>`

/**
 * Loads the script into the current jsdom page and lets the mocked server answer.
 * @param answers The responses for the switch call and the page call, in order.
 */
function install(answers: Array<{ ok: boolean; url: string; text: string }>): ReturnType<typeof vi.fn> {
  const fetchMock = vi.fn(() => {
    const answer = answers.shift() ?? { ok: true, url: window.location.href, text: '' }
    return Promise.resolve({ ok: answer.ok, url: answer.url, text: () => Promise.resolve(answer.text) })
  })
  vi.stubGlobal('fetch', fetchMock)
  window.eval(script)
  return fetchMock
}

const settle = async (): Promise<void> => {
  for (let round = 0; round < 6; round += 1) await Promise.resolve()
  await new Promise((done) => setTimeout(done, 0))
}

describe('btw-wissel.js', () => {
  beforeEach(() => {
    document.documentElement.innerHTML = `<head></head>${page(false)}`
  })
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('updates prices in place and keeps nodes, typed input and the choice', async () => {
    const here = window.location.href
    const fetchMock = install([{ ok: true, url: here, text: '' }, { ok: true, url: here, text: `<html><head></head>${page(true)}</html>` }])
    const price = document.querySelector('.price') as HTMLElement
    const input = document.querySelector('input') as HTMLInputElement
    input.value = 'getypt'
    let changed = 0
    document.querySelector('select')?.addEventListener('change', () => { changed += 1 })
    const click = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(click)
    await settle()
    expect(click.defaultPrevented).toBe(true)
    expect(fetchMock.mock.calls[0]?.[1]).toMatchObject({ redirect: 'manual', credentials: 'same-origin' })
    expect(document.querySelector('.price')).toBe(price)
    expect(price.textContent).toBe('10,00')
    expect(input.value).toBe('getypt')
    expect(document.querySelector('option')?.getAttribute('data-price')).toBe('10,00')
    expect(document.querySelectorAll('.vat-switch a')[1]?.getAttribute('aria-current')).toBe('true')
    expect(document.querySelectorAll('.vat-switch a')[0]?.hasAttribute('aria-current')).toBe(false)
    expect(changed).toBe(1)
  })

  it('keeps nodes that other scripts added and their listeners', async () => {
    const here = window.location.href
    install([{ ok: true, url: here, text: '' }, { ok: true, url: here, text: `<html><head></head>${page(true)}</html>` }])
    const banner = document.createElement('div')
    banner.className = 'cookie-banner'
    let clicked = 0
    banner.addEventListener('click', () => { clicked += 1 })
    document.body.insertBefore(banner, document.body.firstChild)
    document.body.appendChild(document.createElement('script'))
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
    await settle()
    banner.click()
    expect(document.body.firstChild).toBe(banner)
    expect(clicked).toBe(1)
    expect(document.querySelector('.price')?.textContent).toBe('10,00')
  })

  it('pairs nodes whose classes other scripts changed, without duplicates', async () => {
    const here = window.location.href
    const menu = (side: string, stock: string): string => `<ul class="nav-drop${side}"><li>x</li></ul><span class="stock ${stock}">op voorraad</span>`
    document.body.querySelector('main')?.insertAdjacentHTML('beforeend', menu(' drop-left', 'out'))
    install([{ ok: true, url: here, text: '' }, { ok: true, url: here, text: `<html><head></head>${page(true, menu('', 'in'))}</html>` }])
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
    await settle()
    expect(document.querySelectorAll('.nav-drop')).toHaveLength(1)
    expect(document.querySelectorAll('.stock')).toHaveLength(1)
  })

  it('leaves the checkout to the link, because its summary depends on the form', async () => {
    const fetchMock = install([])
    document.body.insertAdjacentHTML('beforeend', '<form><div class="checkout-summary">totaal</div></form>')
    const click = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(click)
    await settle()
    expect(click.defaultPrevented).toBe(false)
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('ignores a second click while a switch is running', async () => {
    const here = window.location.href
    const fetchMock = install([{ ok: true, url: here, text: '' }, { ok: true, url: here, text: `<html><head></head>${page(true)}</html>` }])
    const link = document.querySelectorAll('.vat-switch a')[1] as HTMLElement
    link.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
    link.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
    await settle()
    expect(fetchMock).toHaveBeenCalledTimes(2)
  })

  it('adds new parts, removes vanished VAT parts and keeps other nodes', async () => {
    const here = window.location.href
    install([{ ok: true, url: here, text: '' }, { ok: true, url: here, text: `<html><head></head>${page(true, '<p class="price-vat">excl. btw</p>')}</html>` }])
    const note = document.createElement('p')
    note.className = 'price-incl'
    note.textContent = 'incl. btw 12,10'
    document.querySelector('main')?.appendChild(note)
    const foreign = document.createElement('div')
    foreign.className = 'injected'
    document.querySelector('main')?.appendChild(foreign)
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
    await settle()
    expect(document.querySelector('.price-vat')?.textContent).toBe('excl. btw')
    expect(document.querySelector('.price-incl')).toBeNull()
    expect(document.querySelector('.injected')).toBe(foreign)
  })

  it('does nothing on the choice that is already active and leaves modified clicks to the browser', async () => {
    const fetchMock = install([])
    const active = document.querySelectorAll('.vat-switch a')[0] as HTMLElement
    const same = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })
    active.dispatchEvent(same)
    const modified = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ctrlKey: true })
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(modified)
    await settle()
    expect(same.defaultPrevented).toBe(true)
    expect(modified.defaultPrevented).toBe(false)
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('leaves the page alone when the server answers with another page', async () => {
    install([{ ok: true, url: window.location.href, text: '' }, { ok: true, url: 'http://elders.test/', text: `<html><head></head>${page(true)}</html>` }])
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
    await settle()
    expect(document.querySelector('.price')?.textContent).toBe('12,10')
  })

  it('does not duplicate the quantity field that the card script wrapped in buttons', async () => {
    const here = window.location.href
    const card = (wrapped: boolean): string => `<article class="product-card"><form class="card-order" method="post"><input type="hidden" name="code" value="X">${wrapped ? '<div class="qty-group"><button type="button" class="qty-step">-</button><input type="number" name="qty" value="1" data-qty-ready="1"><button type="button" class="qty-step">+</button></div>' : '<input type="number" name="qty" value="1">'}<button class="button" type="submit">In winkelwagen</button></form></article>`
    document.documentElement.innerHTML = `<head></head>${page(false, card(true))}`
    install([{ ok: true, url: here, text: '' }, { ok: true, url: here, text: `<html><head></head>${page(true, card(false))}</html>` }])
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
    await settle()
    expect(document.querySelectorAll('input[name="qty"]')).toHaveLength(1)
    expect(document.querySelector('.qty-group input[name="qty"]')).not.toBeNull()
  })
})
