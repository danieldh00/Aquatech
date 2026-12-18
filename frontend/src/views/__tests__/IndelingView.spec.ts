import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import IndelingView from '../IndelingView.vue'

const ids = {
  main: '0193a1c2-7d4e-7f00-8a00-0000000000a1',
  middle: '0193a1c2-7d4e-7f00-8a00-0000000000a2',
  leaf: '0193a1c2-7d4e-7f00-8a00-0000000000a3',
  brand: '0193a1c2-7d4e-7f00-8a00-0000000000b1',
  brandUsed: '0193a1c2-7d4e-7f00-8a00-0000000000b2',
  kind: '0193a1c2-7d4e-7f00-8a00-0000000000c1',
  unit: '0193a1c2-7d4e-7f00-8a00-0000000000d1',
  supplier: '0193a1c2-7d4e-7f00-8a00-0000000000e1',
}

const catalogue = {
  categories: [
    { id: ids.main, parent_id: null, level: 1, name: 'Beregening', sort: 1, price_factor: null, archived: false, article_count: 7 },
    { id: ids.middle, parent_id: ids.main, level: 2, name: 'Sproeiers', sort: 1, price_factor: null, archived: false, article_count: 5 },
    { id: ids.leaf, parent_id: ids.middle, level: 3, name: 'Rotors', sort: 1, price_factor: null, archived: true, article_count: 2 },
  ],
  brands: [
    { id: ids.brand, code: 'UD', name: 'Unidelta', sort: 1, archived: false, in_use: false },
    { id: ids.brandUsed, code: 'RB', name: 'Rain Bird', sort: 2, archived: false, in_use: true },
  ],
  kinds: [{ id: ids.kind, brand_id: null, code: 'KBI', name: 'Knie binnendraad', sort: 1, archived: false, in_use: false }],
  units: [{ id: ids.unit, name: 'stuk' }],
  suppliers: [{ id: ids.supplier, name: 'Leverancier A', archived: false }],
  vat_rates: [21],
  kpis: { articles: 9, article_groups: 2, without_category: 0, following_factor: 3, archived: 1 },
  price_settings: { default_factor: '1.8500', rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

const baseRoutes: Routes = { 'GET /api/articles/catalogue': [200, catalogue] }

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ ...baseRoutes, ...routes })
  const wrapper = mount(IndelingView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

/** Looks in the open dialog first, so "Verwijderen" of a unit is not mistaken for the one in the dialog. */
function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = [...wrapper.findAll('dialog[open] button'), ...wrapper.findAll('button')].find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('IndelingView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('shows categories by level, brands, kinds and units', async () => {
    const { wrapper } = await mountWith()
    const rows = wrapper.findAll('table')[0]?.findAll('tbody tr') ?? []
    expect(rows).toHaveLength(3)
    expect(rows[1]?.find('.level-2').text()).toBe('Sproeiers')
    expect(rows[2]?.find('.level-3').exists()).toBe(true)
    expect(rows[2]?.text()).toContain('Gearchiveerd')
    expect(rows[0]?.text()).toContain('Actief')
    expect(wrapper.text()).toContain('MERK.SOORT.DIAMETER.DRAADMAAT')
    expect(wrapper.findAll('table')[1]?.text()).toContain('Unidelta')
    expect(wrapper.findAll('table')[2]?.text()).toContain('Zonder merk')
    expect(wrapper.get('ul[aria-label="Eenheden"]').text()).toContain('stuk')
  })

  it('adds a category and reloads the catalogue', async () => {
    const { wrapper, calls } = await mountWith({ 'POST /api/articles/categories': [201, { id: ids.main }] })
    await button(wrapper, '+ Categorie').trigger('click')
    await wrapper.get('#category-form input').setValue('Pompen')
    await wrapper.get('#category-form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/categories')
    expect(calls.filter((call) => call === 'GET /api/articles/catalogue')).toHaveLength(2)
    expect(wrapper.text()).toContain('Categorie Pompen is toegevoegd.')
  })

  it('shows a refused category at the field', async () => {
    const { wrapper } = await mountWith({ 'POST /api/articles/categories': [422, { message: 'x', errors: { name: ['De naam is al in gebruik.'] } }] })
    await button(wrapper, '+ Categorie').trigger('click')
    await wrapper.get('#category-form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('#category-form').text()).toContain('De naam is al in gebruik.')
  })

  it('asks a second click before deleting a category', async () => {
    const { wrapper, calls } = await mountWith({ [`DELETE /api/articles/categories/${ids.leaf}`]: [204] })
    await wrapper.get('button[aria-label="Rotors bewerken"]').trigger('click')
    await button(wrapper, 'Verwijderen').trigger('click')
    expect(calls.some((call) => call.startsWith('DELETE'))).toBe(false)
    await button(wrapper, 'Ja, verwijderen').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/articles/categories/${ids.leaf}`)
  })

  it('creates a brand with its code and edits it without the code', async () => {
    const { wrapper } = await mountWith({
      'POST /api/articles/brands': [201, { id: ids.brand }],
      [`PUT /api/articles/brands/${ids.brand}`]: [200, { id: ids.brand }],
    })
    await button(wrapper, '+ Merk').trigger('click')
    const inputs = wrapper.get('#brand-form').findAll('input')
    await inputs[0]?.setValue('XX')
    await inputs[1]?.setValue('Nieuw merk')
    await wrapper.get('#brand-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Merk Nieuw merk is toegevoegd.')

    await wrapper.get('button[aria-label="Merk Unidelta bewerken"]').trigger('click')
    expect(wrapper.get('#brand-form').text()).toContain('UD')
    await wrapper.get('#brand-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Merk Unidelta is opgeslagen.')
  })

  it('offers no delete for a brand in use', async () => {
    const { wrapper } = await mountWith()
    await wrapper.get('button[aria-label="Merk Rain Bird bewerken"]').trigger('click')
    expect(wrapper.text()).toContain('In gebruik: archiveren kan wel.')
    expect(wrapper.findAll('dialog[open] button').some((candidate) => candidate.text() === 'Verwijderen')).toBe(false)
  })

  it('creates a kind without a brand', async () => {
    const { wrapper, calls } = await mountWith({ 'POST /api/articles/kinds': [201, { id: ids.kind }] })
    await button(wrapper, '+ Soort').trigger('click')
    const inputs = wrapper.get('#kind-form').findAll('input')
    await inputs[0]?.setValue('TEE')
    await inputs[1]?.setValue('T-stuk')
    await wrapper.get('#kind-form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/kinds')
    expect(wrapper.text()).toContain('Soort T-stuk is toegevoegd.')
  })

  it('adds a unit and removes one after a second click', async () => {
    const { wrapper, calls } = await mountWith({
      'POST /api/articles/units': [201, { id: ids.supplier, name: 'meter' }],
      [`DELETE /api/articles/units/${ids.unit}`]: [204],
    })
    await wrapper.get('.unit-form input').setValue('meter')
    await wrapper.get('.unit-form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/units')
    await wrapper.get('button[aria-label="Eenheid stuk verwijderen"]').trigger('click')
    expect(calls.some((call) => call.startsWith('DELETE'))).toBe(false)
    await wrapper.get('button[aria-label="Eenheid stuk definitief verwijderen"]').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/articles/units/${ids.unit}`)
  })

  it('says when the catalogue cannot be loaded', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles/catalogue': [500, {}] })
    expect(wrapper.get('[role="alert"]').text()).toContain('De indeling kon niet worden geladen')
  })

  it('merges ticked categories into a target after a preview', async () => {
    const preview = { target: { id: ids.main, name: 'Beregening' }, removed: [{ id: ids.leaf, name: 'Rotors' }], moved: [], groups: 1, articles: 2, rules: 0 }
    const { wrapper, calls } = await mountWith({
      'POST /api/articles/categories/merge/preview': [200, preview],
      'POST /api/articles/categories/merge': [200, { removed: 1, groups: 1, articles: 2, target: 'Beregening' }],
    })
    expect(button(wrapper, 'Samenvoegen…').attributes('disabled')).toBeDefined()
    await wrapper.find('input[aria-label="Rotors kiezen om samen te voegen"]').setValue(true)
    await button(wrapper, 'Samenvoegen… (1)').trigger('click')
    await flushPromises()
    await wrapper.find('dialog select').setValue(ids.main)
    await flushPromises()
    await button(wrapper, 'Samenvoegen').trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/categories/merge')
    expect(wrapper.text()).toContain('1 categorie is samengevoegd met Beregening')
  })

  it('merges one category from its own button', async () => {
    const { wrapper } = await mountWith()
    await wrapper.find('button[aria-label="Rotors samenvoegen"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('dialog[open]').text()).toContain('1 categorie gaat op in één categorie: Rotors')
  })
})
