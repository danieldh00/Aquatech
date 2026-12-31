// The "?" behind a lead time (Melding: TAK-0633): only behind working days, one text for the whole shop, never inside a link, and
// it follows the choice on a product card.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createSSRApp, h, type Component } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import HomeRow from '../components/HomeRow.vue'
import LeadTime from '../components/LeadTime.vue'
import ProductCard from '../components/ProductCard.vue'
import { provideShop } from '../context'
import { isLeadTime } from '../lead-time'
import type { LayoutModel } from '../model'

const layout = (leadHelp?: string): LayoutModel => ({ can: {}, shop: { ordering: true, business: false, exclVat: false }, ...(leadHelp === undefined ? {} : { leadHelp }) }) as unknown as LayoutModel
const draw = async (component: Component, props: Record<string, unknown>, leadHelp?: string): Promise<void> => {
  document.body.innerHTML = await renderToString(createSSRApp({
    setup() {
      provideShop({ layout: layout(leadHelp), root: './' })
      return () => h(component, props)
    },
  }))
}
const STANDARD = 'Dit is de verwachte levertijd in werkdagen onder normale omstandigheden.'
const item = (code: string, text: string): Record<string, unknown> => ({ code, name: code, slug: 'pomp', label: code, inStock: true, priceIncl: 1, priceExcl: 1, vatRate: 21, stockLabel: { text, state: 'in' } })

describe('lead time', () => {
  it('has the "?" with the standard or the own text, as plain text', async () => {
    await draw(LeadTime, { text: 'Leverbaar in 5-10 werkdagen' })
    const button = document.querySelector('button.spec-help')
    expect(button?.getAttribute('aria-label')).toBe('Uitleg over de levertijd')
    expect(document.getElementById(button?.getAttribute('popovertarget') ?? '')?.textContent).toBe(STANDARD)
    await draw(LeadTime, { text: 'Leverbaar in 1 werkdag' }, 'Bij drukte <b>langer</b>.')
    expect(document.querySelector('[popover]')?.textContent).toBe('Bij drukte <b>langer</b>.')
  })

  it('is only a text in working days', async () => {
    for (const text of ['Op voorraad', 'Direct beschikbaar', 'In nalevering', 'Verwacht 28-12-2026', 'Levertijd op aanvraag']) {
      expect(isLeadTime(text)).toBe(false)
      await draw(LeadTime, { text })
      expect(document.querySelector('button')).toBeNull()
    }
  })

  it('does not stand inside the link of a row on the home page', async () => {
    await draw(HomeRow, { product: item('A', 'Leverbaar in 5 werkdagen') })
    expect(document.querySelectorAll('.spec-help')).toHaveLength(1)
    expect(document.querySelector('a .spec-help')).toBeNull()
    expect(document.querySelectorAll('.stock')).toHaveLength(1)
  })

  it('comes and goes with the choice on a product card', async () => {
    await draw(ProductCard, { product: { ...item('G', 'Op voorraad'), attributeName: 'Maat', subItems: [item('20', '4 op voorraad'), item('25', 'Leverbaar in 5-10 werkdagen')] } })
    const help = document.querySelector<HTMLElement>('[data-stock-help]')
    expect(help?.hidden).toBe(true)
    window.eval(readFileSync(resolve(process.cwd(), 'shop-assets/subartikelen.js'), 'utf8'))
    const select = document.querySelector('select')
    if (!select) throw new Error('no choice')
    select.selectedIndex = 1
    select.dispatchEvent(new Event('change'))
    expect(help?.hidden).toBe(false)
    expect(document.querySelector('[data-stock-text]')?.textContent.replace('\u2060', '')).toBe('Leverbaar in 5-10 werkdagen')
    expect(document.querySelector('.stock .spec-help')).not.toBeNull()
    select.selectedIndex = 0
    select.dispatchEvent(new Event('change'))
    expect(help?.hidden).toBe(true)
  })
})
