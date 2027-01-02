import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'

import type { Article } from '@/api/articles'

import ArticlePackagings from '../ArticlePackagings.vue'
import { article, ids, recordFetch } from './fixtures'
import { signIn } from '@/__tests__/fake-api'

const packaging = (extra: Record<string, unknown> = {}) => ({
  id: ids.packaging,
  code: 'DOOS',
  name: 'Doos 12',
  parent_code: null,
  parent_qty: null,
  factor: 12,
  sale_price_cents: 2500,
  business_price_cents: null,
  ean: null,
  audience: 'iedereen',
  active: true,
  location: '',
  stock: 4,
  cost_price_cents: 3000,
  ...extra,
})

/** The saves only: the location datalist also reads the list of locations. */
const saves = (requests: { method: string }[]) => requests.filter((request) => request.method !== 'GET')

function mountIt(packagings: unknown[] = [], extra: Record<string, unknown> = {}) {
  return mount(ArticlePackagings, { props: { article: article({ packagings, ...extra }) as unknown as Article }, attachTo: document.body })
}

beforeEach(() => signIn())

describe('ArticlePackagings', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows existing packagings with factor and price', () => {
    const wrapper = mountIt([packaging()])
    expect((wrapper.get('input[aria-label="Code van de verpakking"]').element as HTMLInputElement).value).toBe('DOOS')
    expect((wrapper.get('input[aria-label="Aantal"]').element as HTMLInputElement).value).toBe('12')
    expect((wrapper.get('input[aria-label="Verkoopprijs van de verpakking"]').element as HTMLInputElement).value).toBe('25,00')
  })

  it('shows the parent quantity for a nested packaging', () => {
    const wrapper = mountIt([packaging(), packaging({ id: ids.packagingTwo, code: 'PALLET', name: 'Pallet', parent_code: 'DOOS', parent_qty: 40, factor: 480, ean: '123' })])
    const quantities = wrapper.findAll('input[aria-label="Aantal"]').map((input) => (input.element as HTMLInputElement).value)
    expect(quantities).toEqual(['12', '40'])
  })

  it('shows the derived stock and cost per packaging and the stock split', () => {
    const wrapper = mountIt([packaging()], { stock_split: [{ code: 'DOOS', name: 'Doos 12', qty: 4 }], stock_loose: 3 })
    expect(wrapper.text()).toMatch(/€\s30,00/)
    expect(wrapper.text()).toContain('Voorraad in verpakkingen: 4 × Doos 12 + 3 los')
  })

  it('shows dashes and no split without a stock figure', () => {
    const wrapper = mountIt([packaging({ stock: null, cost_price_cents: null })])
    expect(wrapper.text()).not.toContain('Voorraad in verpakkingen')
    expect(wrapper.findAll('td').filter((cell) => cell.text() === '–')).toHaveLength(2)
  })

  it('adds an empty row and removes one', async () => {
    const wrapper = mountIt()
    expect(wrapper.text()).toContain('Nog geen verpakkingen.')
    await wrapper.findAll('button').find((button) => button.text() === 'Verpakking toevoegen')?.trigger('click')
    expect(wrapper.findAll('input[aria-label="Code van de verpakking"]')).toHaveLength(1)
    await wrapper.findAll('button').find((button) => button.text() === 'Verwijderen')?.trigger('click')
    expect(wrapper.findAll('input[aria-label="Code van de verpakking"]')).toHaveLength(0)
  })

  it('offers the base unit and the other packaging codes as parent', () => {
    const wrapper = mountIt([packaging(), packaging({ id: ids.packagingTwo, code: 'PALLET', name: 'Pallet' })])
    const first = wrapper.findAll('select[aria-label="Bevat"]')[0]
    expect(first?.findAll('option').map((option) => option.text())).toEqual(['Basiseenheid (stuk)', 'PALLET'])
  })

  it('sends factor for a base packaging and parent_qty for a nested one', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt()
    const add = wrapper.findAll('button').find((button) => button.text() === 'Verpakking toevoegen')
    await add?.trigger('click')
    await add?.trigger('click')
    const codes = wrapper.findAll('input[aria-label="Code van de verpakking"]')
    const names = wrapper.findAll('input[aria-label="Naam van de verpakking"]')
    const quantities = wrapper.findAll('input[aria-label="Aantal"]')
    await codes[0]?.setValue(' DOOS ')
    await names[0]?.setValue('Doos 12')
    await quantities[0]?.setValue('12')
    await wrapper.findAll('input[aria-label="Verkoopprijs van de verpakking"]')[0]?.setValue('25,50')
    await wrapper.findAll('input[aria-label="EAN-code van de verpakking"]')[0]?.setValue(' 8712345678906 ')
    await wrapper.findAll('select[aria-label="Voor wie"]')[0]?.setValue('zakelijk')
    await codes[1]?.setValue('PALLET')
    await names[1]?.setValue('Pallet')
    await wrapper.findAll('select[aria-label="Bevat"]')[1]?.setValue('DOOS')
    await quantities[1]?.setValue('40')
    await wrapper.findAll('input[aria-label="Verpakking actief"]')[1]?.setValue(false)
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(saves(requests)).toEqual([{
      method: 'PUT',
      path: `/api/articles/${ids.article}/packagings`,
      body: {
        packagings: [
          { id: null, code: 'DOOS', name: 'Doos 12', parent_code: null, parent_qty: null, factor: 12, sale_price_cents: 2550, business_price_cents: null, ean: '8712345678906', audience: 'zakelijk', active: true, location: '' },
          { id: null, code: 'PALLET', name: 'Pallet', parent_code: 'DOOS', parent_qty: 40, factor: null, sale_price_cents: null, business_price_cents: null, ean: null, audience: 'iedereen', active: false, location: '' },
        ],
      },
    }])
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('sends the id of a stored packaging along with its new code', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt([packaging()])
    await wrapper.get('input[aria-label="Code van de verpakking"]').setValue('DOOS10')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(saves(requests)[0]).toMatchObject({ body: { packagings: [{ id: ids.packaging, code: 'DOOS10' }] } })
  })

  it('refuses an invalid amount, naming the packaging', async () => {
    const requests = recordFetch(200, article())
    const wrapper = mountIt([packaging()])
    await wrapper.get('input[aria-label="Zakelijke prijs van de verpakking"]').setValue('abc')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('DOOS: controleer de bedragen en het aantal.')
    expect(saves(requests)).toEqual([])
  })

  it('names a code-less row generically', async () => {
    const wrapper = mountIt()
    await wrapper.findAll('button').find((button) => button.text() === 'Verpakking toevoegen')?.trigger('click')
    await wrapper.get('input[aria-label="Aantal"]').setValue('x')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Een verpakking: controleer de bedragen en het aantal.')
  })

  it('shows 422 messages', async () => {
    recordFetch(422, { message: 'Ongeldig', errors: { 'packagings.0.code': ['Code is al in gebruik.'] } })
    const wrapper = mountIt([packaging()])
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Code is al in gebruik.')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })
})
