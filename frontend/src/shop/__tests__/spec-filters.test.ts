// Filters on specifications in the new shop (Melding: TAK-0162): the shared Node filter (storefront-spec-filters.js),
// its place in the category and search view models, and the Vue markup. The old pages never get filters, so the
// DOM-parity tests (browse-page, search-page) keep comparing pages without them; here the new markup is checked on its own.
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { golden } from './golden'
import BrowsePage from '../pages/BrowsePage.vue'
import SearchPage from '../pages/SearchPage.vue'
import { stripVueMarkers } from '../render'
import type { BrowsePageModel, SearchPageModel } from '../model'

const browseModel = golden<[Record<string, unknown>], BrowsePageModel>('spec-filters', 'browseModel')
const plainModel = golden<[], BrowsePageModel>('spec-filters', 'plainModel')
const searchModel = golden<[Record<string, unknown>], SearchPageModel>('spec-filters', 'searchModel')

describe('category page with specification filters', () => {
  it('keeps the filters in every link and form, and gives chips and Wis filters', () => {
    const model = browseModel({ 'f-kleur': 'Bruin', 'f-diameter-tot': '20' })
    expect(model.list?.resultText).toBe('Resultaat 1–15 van de 15 resultaten')
    expect(model.list?.stockHref).toBe('./?voorraad=1&f-kleur=Bruin&f-diameter-tot=20')
    expect(model.priceForm?.hidden).toEqual([{ name: 'f-kleur', value: 'Bruin' }, { name: 'f-diameter-tot', value: '20' }])
    expect(model.specFilters?.chips).toEqual([{ label: 'Bruin', href: './?f-diameter-tot=20' }, { label: 'Diameter tot 20 mm', href: './?f-kleur=Bruin' }])
    expect(model.specFilters?.clearHref).toBe('./')
  })

  it('draws the blocks in the side bar with the price-filter style', async () => {
    const model = browseModel({ 'f-diameter-van': '21' })
    const html = stripVueMarkers(await renderToString(createSSRApp(BrowsePage, { model })))
    expect(html).toContain('<h2>Diameter (mm)</h2><div class="price-filter spec-filter" role="group" aria-label="Diameter">')
    expect(html).toContain('name="f-diameter-van" inputmode="decimal" value="21"')
    expect(html).toContain('Diameter vanaf 21 mm ✕')
    expect(html).toContain('<span id="filters"></span>')
  })

  it('asks what the customer needs for a range (TAK-0640)', async () => {
    const model = browseModel({ 'f-diameter-van': '21' })
    if (!model.specFilters) throw new Error('the golden has no filters')
    model.specFilters.groups = [{ key: 'debiet', name: 'Min - max debiet', unit: 'liter per uur', kind: 'contains', fieldName: 'f-debiet', value: '3000', min: '500', max: '9.000' }]
    model.specFilters.params = [{ name: 'f-debiet', value: '3000' }]
    document.body.innerHTML = await renderToString(createSSRApp(BrowsePage, { model }))
    const field = document.querySelector<HTMLInputElement>('.spec-filter input')
    expect([field?.name, field?.value, field?.placeholder, field?.closest('label')?.textContent.trim()]).toEqual(['f-debiet', '3000', '500 tot 9.000', 'Nodig'])
    expect(document.querySelectorAll('.filter-form [name="f-debiet"]')).toHaveLength(1)
  })

  it('sends the price and every specification in one form with one button (TAK-0546)', async () => {
    const model = browseModel({ 'f-kleur': 'Bruin', 'f-diameter-tot': '20' })
    if (!model.specFilters) throw new Error('the golden has no filters')
    // A choice without a group on this page and the other filters stay in the form; the shown price does not come twice.
    model.specFilters.params.push({ name: 'f-merk', value: 'Eigen' })
    model.specFilters.hidden = [{ name: 'min', value: '1' }, { name: 'sorteer', value: 'prijs-laag' }]
    if (model.priceForm) model.priceForm.min = '1'
    document.body.innerHTML = await renderToString(createSSRApp(BrowsePage, { model }))
    const forms = document.querySelectorAll<HTMLFormElement>('.browse-side form')
    expect(forms).toHaveLength(1)
    const form = forms[0] as HTMLFormElement
    expect(form.querySelectorAll('button')).toHaveLength(1)
    const filled = [...new FormData(form).entries()].filter(([, value]) => value !== '')
    expect(filled).toEqual([['min', '1'], ['f-kleur', 'Bruin'], ['f-diameter-tot', '20'], ['sorteer', 'prijs-laag'], ['f-merk', 'Eigen']])
  })

  it('shows each fitting subartikel as the ordinary product card, linking to ?v=<code> (TAK-0340)', async () => {
    const model = browseModel({ 'f-diameter-van': '21' })
    expect(model.list?.cards).toHaveLength(1)
    const html = stripVueMarkers(await renderToString(createSSRApp(BrowsePage, { model })))
    expect(html).toContain('href="../../product/pe-buis/?v=PE.25"')
    expect(html).toContain('PE-buis &quot;&lt;groot&gt;&quot; 25 mm')
    expect(html).toContain('Artikelnr. PE.25')
    expect(html).not.toContain('data-sub-item-select')
    expect(html).not.toContain('passen')
  })

  it('keeps the grouped card with its subartikel select when no filter is active', async () => {
    const model = structuredClone(browseModel({ 'f-diameter-van': '21' }))
    const card = model.list?.cards[0]
    if (!model.list || !card) throw new Error('the golden has no card')
    model.list.cards = [{ ...card, variantCode: undefined, code: 'PE', name: 'PE-buis', subItems: [card] }]
    const html = stripVueMarkers(await renderToString(createSSRApp(BrowsePage, { model })))
    expect(html).toContain('data-sub-item-select')
    expect(html).toContain('1 subartikelen')
  })

  it('adds nothing to the page without specification filters', async () => {
    const plain = plainModel()
    expect(plain.specFilters).toBeNull()
    const html = stripVueMarkers(await renderToString(createSSRApp(BrowsePage, { model: plain })))
    expect(html).not.toContain('spec-filter')
    expect(html).not.toContain('id="filters"')
  })
})

describe('search page with specification filters', () => {
  it('filters the matches and keeps the search term in the forms and links', async () => {
    const model = searchModel({ 'f-kleur': 'Zwart' })
    expect(model.cards).toHaveLength(16)
    expect(model.stockFilter?.stockHref).toBe('./?q=slang&voorraad=1&f-kleur=Zwart')
    expect(model.specFilters?.hidden).toEqual([{ name: 'q', value: 'slang' }])
    expect(model.specFilters?.chips[0]).toEqual({ label: 'Zwart', href: './?q=slang' })
    const html = stripVueMarkers(await renderToString(createSSRApp(SearchPage, { model })))
    expect(html).toContain('<div class="browse search-browse"><aside class="browse-side">')
    expect(html).toContain('<input type="hidden" name="q" value="slang">')
  })
})
