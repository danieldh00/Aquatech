import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import PriceListImportCard from '../PriceListImportCard.vue'

const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const suppliers = 'GET /api/suppliers?page=1&per_page=200'
const supplierPage = { data: [{ id: supplierId, name: 'Groothandel Noord', code: null, contact_name: null, email: null, phone: null, city: null, archived: false }], total: 1, page: 1, per_page: 200 }

function result(line: number, status: string, manual = false) {
  return {
    line, code: `GN-${String(line)}`, name: `Artikel ${String(line)}`, status, manual, problems: status === 'fout' ? ['Geen geldige prijs.'] : [], warnings: [], changes: [],
    article_id: null, article_code: status === 'onbekend' ? null : `A-${String(line)}`,
    old_cost_price_cents: 100, new_cost_price_cents: 120, old_sale_price_cents: 200, new_sale_price_cents: 240,
  }
}

const preview = {
  mapping: { sku: 'Artikelnummer', price: 'Prijs' },
  discount_pct: '0',
  results: [result(2, 'wijzigt'), result(3, 'wijzigt', true), result(4, 'fout')],
  counts: { nieuw: 0, wijzigt: 2, ongewijzigd: 0, onbekend: 0, fout: 1 },
}

function button(wrapper: VueWrapper, label: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === label)
  if (!found) throw new Error(`Geen knop "${label}"`)
  return found
}

async function chooseFile(wrapper: VueWrapper): Promise<void> {
  await wrapper.get('select').setValue(supplierId)
  const input = wrapper.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'prijslijst.xlsx')] })
  await input.trigger('change')
}

describe('PriceListImportCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('checks the file and keeps hand-changed prices unless asked', async () => {
    const calls = stubFetch({ [suppliers]: [200, supplierPage], [`POST /api/purchasing/price-lists/${supplierId}/preview`]: [200, preview] })
    const wrapper = mount(PriceListImportCard, { attachTo: document.body })
    await flushPromises()
    expect(button(wrapper, 'Prijslijst controleren').attributes('disabled')).toBeDefined()

    await chooseFile(wrapper)
    await button(wrapper, 'Prijslijst controleren').trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/price-lists/${supplierId}/preview`)
    expect(wrapper.text()).toContain('Geen geldige prijs.')
    expect(wrapper.text()).toContain('Prijs is met de hand aangepast.')
    expect(wrapper.text()).toMatch(/1,00 → €\s1,20/)
    button(wrapper, '1 prijzen opslaan')
    await wrapper.get('.check input').setValue(true)
    button(wrapper, '2 prijzen opslaan')
  })

  it('says that a column Fabrikantcode is not read, and why a list is refused (Melding: TAK-0676)', async () => {
    const path = `POST /api/purchasing/price-lists/${supplierId}/preview`
    for (const [answer, text] of [
      [[200, { ...preview, ignores_manufacturer_code: true }], 'De kolom "Fabrikantcode" wordt niet gelezen.'],
      [[422, { message: 'x', errors: { mapping: ['Noem de kolom dan "Leverancierscode".'] } }], 'Noem de kolom dan "Leverancierscode".'],
    ] as [[number, unknown], string][]) {
      stubFetch({ [suppliers]: [200, supplierPage], [path]: answer })
      const wrapper = mount(PriceListImportCard, { attachTo: document.body })
      await flushPromises()
      await chooseFile(wrapper)
      await button(wrapper, 'Prijslijst controleren').trigger('click')
      await flushPromises()
      expect(wrapper.text()).toContain(text)
      wrapper.unmount()
    }
  })

  it('sends the file with the lines to overwrite and shows the result', async () => {
    let sent: FormData | null = null
    stubFetch({ [suppliers]: [200, supplierPage], [`POST /api/purchasing/price-lists/${supplierId}/preview`]: [200, preview] })
    const wrapper = mount(PriceListImportCard, { attachTo: document.body })
    await flushPromises()
    await chooseFile(wrapper)
    await button(wrapper, 'Prijslijst controleren').trigger('click')
    await flushPromises()
    await wrapper.get('.check input').setValue(true)

    vi.stubGlobal('fetch', (_input: unknown, init?: RequestInit) => {
      if (init?.method !== 'POST') return Promise.resolve(new Response(JSON.stringify({ changes: [] }), { status: 200 }))
      sent = init.body instanceof FormData ? init.body : null
      return Promise.resolve(new Response(JSON.stringify({ changed: 2, added: 0, unchanged: 0, skipped: 1, failed: [] }), { status: 200 }))
    })
    await button(wrapper, '2 prijzen opslaan').trigger('click')
    await flushPromises()

    expect((sent as FormData | null)?.getAll('overwrite[]')).toEqual(['3'])
    expect((sent as FormData | null)?.get('file')).toBeInstanceOf(File)
    expect(wrapper.text()).toContain('0 nieuw, 2 bijgewerkt, 0 ongewijzigd, 1 overgeslagen.')
  })

  it('saves a list without new prices when it withdraws a waiting price (Melding: TAK-0388)', async () => {
    const same = { ...result(2, 'ongewijzigd'), warnings: ['De klaarstaande prijs van 19,00 per 01-02-2027 vervalt.'], drops_waiting: true }
    const calls = stubFetch({
      [suppliers]: [200, supplierPage],
      [`POST /api/purchasing/price-lists/${supplierId}/preview`]: [200, { ...preview, results: [same], counts: { nieuw: 0, wijzigt: 0, ongewijzigd: 1, onbekend: 0, fout: 0 } }],
      [`POST /api/purchasing/price-lists/${supplierId}/apply`]: [200, { changed: 0, added: 0, unchanged: 1, skipped: 0, failed: [] }],
    })
    const wrapper = mount(PriceListImportCard, { attachTo: document.body })
    await flushPromises()
    await chooseFile(wrapper)
    await button(wrapper, 'Prijslijst controleren').trigger('click')
    await flushPromises()

    const save = button(wrapper, 'Klaarstaande prijzen laten vervallen (1)')
    expect(save.attributes('disabled')).toBeUndefined()
    await save.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/purchasing/price-lists/${supplierId}/apply`)
    expect(wrapper.text()).toContain('1 ongewijzigd')
  })

  it('sends the effective date, the choices for unknown rows and the articles to archive', async () => {
    const linked = '0193a1c2-7d4e-7f00-8a00-0000000e0101'
    const vanished = '0193a1c2-7d4e-7f00-8a00-0000000e0102'
    const unknownPreview = {
      ...preview,
      effective_on: '2027-04-01',
      deferred: true,
      results: [
        { ...result(2, 'onbekend'), suggestions: [{ article_id: linked, code: 'KBI.20.12', name: 'Koppeling 20' }] },
        result(3, 'onbekend'),
        { ...result(4, 'wijzigt'), discount_pct: '30.00', discount_source: 'categorie' },
      ],
      counts: { nieuw: 0, wijzigt: 1, ongewijzigd: 0, onbekend: 2, fout: 0 },
      vanished: [
        { article_id: vanished, code: 'OUD-1', name: 'Oud artikel', supplier_sku: 'X', other_suppliers: 0, can_archive: true },
        { article_id: '0193a1c2-7d4e-7f00-8a00-0000000e0103', code: 'OUD-2', name: 'Gedeeld', supplier_sku: 'Y', other_suppliers: 1, can_archive: false },
      ],
    }
    const calls = stubFetch({
      [suppliers]: [200, supplierPage],
      [`POST /api/purchasing/price-lists/${supplierId}/preview`]: [200, unknownPreview],
      [`GET /api/purchasing/price-changes?supplier_id=${supplierId}`]: [200, { changes: [] }],
    })
    const wrapper = mount(PriceListImportCard, { attachTo: document.body })
    await flushPromises()
    await chooseFile(wrapper)
    await wrapper.get('input[type="date"]').setValue('2027-04-01')
    await button(wrapper, 'Prijslijst controleren').trigger('click')
    await flushPromises()

    expect(calls).toContain(`GET /api/purchasing/price-changes?supplier_id=${supplierId}`)
    expect(wrapper.text()).toContain('de prijzen worden klaargezet')
    expect(wrapper.text()).toContain('korting 30,00% (categorie)')
    expect(wrapper.text()).toContain('heeft nog 1 andere leverancier(s)')
    await wrapper.get('select[aria-label="Keuze voor regel 2"]').setValue(linked)
    await wrapper.get('select[aria-label="Keuze voor regel 3"]').setValue('nieuw')
    await wrapper.get('.archive input').setValue(true)

    let sent: FormData | null = null
    vi.stubGlobal('fetch', (_input: unknown, init?: RequestInit) => {
      if (init?.method !== 'POST') return Promise.resolve(new Response(JSON.stringify({ changes: [] }), { status: 200 }))
      sent = init.body instanceof FormData ? init.body : null
      const body = { changed: 0, added: 0, unchanged: 0, skipped: 0, scheduled: 2, linked: 1, created: 1, archived: 1, effective_on: '2027-04-01', failed: [] }
      return Promise.resolve(new Response(JSON.stringify(body), { status: 200 }))
    })
    await button(wrapper, '3 prijzen klaarzetten').trigger('click')
    await flushPromises()

    const form = sent as FormData | null
    expect(form?.get('effective_on')).toBe('2027-04-01')
    expect(form?.get('links[0][line]')).toBe('2')
    expect(form?.get('links[0][article_id]')).toBe(linked)
    expect(form?.getAll('creates[]')).toEqual(['3'])
    expect(form?.getAll('archive[]')).toEqual([vanished])
    expect(wrapper.text()).toContain('2 prijzen klaargezet voor 1 april 2027.')
    expect(wrapper.text()).toContain('1 gekoppeld, 1 artikelen toegevoegd, 1 gearchiveerd.')
  })
})
