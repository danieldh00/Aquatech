// The "?" with an explanation behind a specification and its filter (Melding: TAK-0632): the markup of the two places, the
// script only where it is needed, and uitleg.js run for real (jsdom has no popover, so a small stand-in fires its events).
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createSSRApp, type Component } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { golden } from './golden'
import type { BrowsePageModel, ProductPageModel } from '../model'
import { browsePageHead } from '../pages/browse-head'
import BrowsePage from '../pages/BrowsePage.vue'
import { productPageHead } from '../pages/product-head'
import ProductPage from '../pages/ProductPage.vue'
import * as fixtures from './product-fixtures'

const browseModel = golden<[Record<string, unknown>], BrowsePageModel>('spec-filters', 'browseModel')
const productModel = golden<[fixtures.Scenario], ProductPageModel>('product-page', 'modelOf')
const scenarios = fixtures.scenarios({
  normalizePage: golden<[string, Record<string, unknown>], { page: unknown }>('product-page', 'normalizePage'),
  site: golden<[], Record<string, unknown>>('product-page', 'DEFAULT_SITE')(),
})
const draw = async (page: Component, model: unknown): Promise<void> => {
  document.body.innerHTML = await renderToString(createSSRApp(page, { model }))
}
const TEXT = 'Hoe hoog de pomp perst.\n10 meter is <b>1 bar</b>.'

describe('explanation of a specification', () => {
  it('stands behind the name in the table, as plain text, and only with a text', async () => {
    const model = structuredClone(productModel(Object.values(scenarios)[0] as fixtures.Scenario))
    model.details.specifications = [{ name: 'Opvoerhoogte', value: '57 m', help: TEXT }, { name: 'Gewicht', value: '12 kg' }]
    await draw(ProductPage, model)
    const heads = [...document.querySelectorAll('.product-specs th')]
    const button = heads[0]?.querySelector('button')
    expect(button?.getAttribute('aria-label')).toBe('Uitleg over Opvoerhoogte')
    expect(document.getElementById(button?.getAttribute('popovertarget') ?? '')?.textContent).toBe(TEXT)
    expect(heads[1]?.children).toHaveLength(0)
    expect(productPageHead(model).head).toContain('uitleg.js')
    model.details.specifications = [{ name: 'Gewicht', value: '12 kg' }]
    expect(productPageHead(model).head).not.toContain('uitleg.js')
  })

  it('stands behind the heading of the filter', async () => {
    const model = structuredClone(browseModel({ 'f-diameter-van': '21' }))
    expect(browsePageHead(model).head).not.toContain('uitleg.js')
    const group = model.specFilters?.groups[0]
    if (!group) throw new Error('the golden has no filters')
    group.help = TEXT
    await draw(BrowsePage, model)
    const buttons = document.querySelectorAll('.filter-form h2 .spec-help')
    expect(buttons).toHaveLength(1)
    expect(buttons[0]?.getAttribute('type')).toBe('button')
    expect(browsePageHead(model).head).toContain('uitleg.js')
  })
})

describe('uitleg.js', () => {
  const pointer = (element: Element, type: string, pointerType: string): void => {
    element.dispatchEvent(Object.assign(new Event(type), { pointerType }))
  }
  const toggled = (element: HTMLElement, newState: string): void => {
    element.dataset.state = newState
    for (const type of ['beforetoggle', 'toggle']) element.dispatchEvent(Object.assign(new Event(type), { newState }))
  }
  const button = (): HTMLElement => document.querySelector('.spec-help') as HTMLElement
  const text = (): HTMLElement => document.getElementById('uitleg') as HTMLElement

  beforeEach(() => {
    vi.useFakeTimers()
    document.body.innerHTML = '<button class="spec-help" popovertarget="uitleg">?</button><span id="uitleg" popover>Tekst</span>'
    text().showPopover = () => { toggled(text(), 'open') }
    text().hidePopover = () => { toggled(text(), 'closed') }
    window.eval(readFileSync(resolve(__dirname, '../../../shop-assets/uitleg.js'), 'utf8'))
  })
  afterEach(() => {
    vi.useRealTimers()
  })

  it('opens for a mouse, also while it is on the text, and closes when it leaves', () => {
    pointer(button(), 'pointerenter', 'mouse')
    expect(text().dataset.state).toBe('open')
    expect(text().style.left).toBe('16px')
    pointer(button(), 'pointerleave', 'mouse')
    pointer(text(), 'pointerenter', 'mouse')
    vi.advanceTimersByTime(500)
    expect(text().dataset.state).toBe('open')
    pointer(text(), 'pointerleave', 'mouse')
    vi.advanceTimersByTime(500)
    expect(text().dataset.state).toBe('closed')
  })

  it('leaves a tap to the browser', () => {
    pointer(button(), 'pointerenter', 'touch')
    expect(text().dataset.state).toBeUndefined()
    const click = new MouseEvent('click', { cancelable: true })
    button().dispatchEvent(click)
    expect(click.defaultPrevented).toBe(false)
  })

  it('stays open after a click with the mouse, and closes on scrolling', () => {
    pointer(button(), 'pointerenter', 'mouse')
    const click = new MouseEvent('click', { cancelable: true })
    button().dispatchEvent(click)
    expect(click.defaultPrevented).toBe(true)
    pointer(button(), 'pointerleave', 'mouse')
    vi.advanceTimersByTime(500)
    expect(text().dataset.state).toBe('open')
    document.dispatchEvent(new Event('scroll'))
    expect(text().dataset.state).toBe('closed')
  })
})
