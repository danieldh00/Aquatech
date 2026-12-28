import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError } from '@/api/errors'
import type { PublicQuote, PublicQuotePreview, QuoteSource, RespondInput } from '@/api/quotes'

import OpenbareOfferteView from '../OpenbareOfferteView.vue'

const line = {
  section: 'post', section_label: 'Installatieposten', code: null, quantity: '1', unit: null, unit_price_cents: 10000, amount_cents: 10000, vat_rate: 21, contents: [],
}
const quote: PublicQuote = {
  number: 'O2026-0001', kind: 'installatie', title: 'Beregening', status: 'verzonden', status_label: 'Verzonden', quote_date: '2026-12-01', valid_until: null, expired: false,
  language: 'nl', company: { name: 'AquaTech Service', address: null, email: null, phone: null, website: null, kvk: null, vat_number: null, iban: null, logo_url: null, logo_band: false, header_color: '#123456', accent_color: '#654321' },
  customer: { name: 'Jan Tuin' }, delivery_address: 'Dorpsstraat 1', intro: null, terms: null, terms_file: null, layout: 'totaal',
  lines: [
    { ...line, key: 'k1', description: 'Pomp plaatsen', optional: false, selected: true, unit_price_cents: null, amount_cents: null, contents: [{ quantity: '1', unit: 'st', name: 'Pomp 230V' }, { quantity: '2.5', unit: 'm', name: 'Leiding' }] },
    { ...line, key: 'k2', description: 'Regensensor', optional: true, selected: false },
    { ...line, key: 'k3', description: 'Extra zone', optional: true, selected: false },
  ],
  sections: [], discount_type: 'pct', discount_bp: 0, discount_note: null, subtotal_cents: 10000, discount_total_cents: 0, excl_cents: 10000, vat_cents: 2100, total_cents: 12100,
  vat: [], vat_reverse_charge: false, deposit_amount_cents: 0, payment_days: 14, version: 'v1', can_respond: true, can_request_renewal: false, renewal_requested: false, acceptance: null,
}

function preview(total: number): PublicQuotePreview {
  return { subtotal_cents: 0, discount_total_cents: 0, excl_cents: 0, vat_cents: 0, total_cents: total, vat: [], sections: [], deposit_amount_cents: 0, instalments: [], lines: [{ amount_cents: null }] }
}

describe('OpenbareOfferteView: what the customer reads and signs', () => {
  let answers: { resolve: (value: PublicQuotePreview) => void; reject: (reason: unknown) => void }[] = []
  let wrapper: VueWrapper

  beforeEach(async () => {
    answers = []
    const source: QuoteSource = {
      load: () => Promise.resolve(structuredClone(quote)),
      preview: () => new Promise((resolve, reject) => { answers.push({ resolve, reject }) }),
      respond: () => Promise.reject(new Error('not expected')),
      renew: () => Promise.reject(new Error('not expected')),
      pdf: () => Promise.reject(new Error('not expected')),
      terms: () => Promise.reject(new Error('not expected')),
    }
    wrapper = mount(OpenbareOfferteView, { props: { source } })
    await flushPromises()
  })

  afterEach(() => {
    wrapper.unmount()
    vi.restoreAllMocks()
  })

  const agree = () => wrapper.findAll('button').find((button) => button.text() === 'Akkoord geven')

  it('names the work address and the contents of a post, also with only a total', () => {
    expect(wrapper.text()).toContain('Werkadres: Dorpsstraat 1')
    expect(wrapper.text()).not.toContain('Afleveradres')
    expect(wrapper.findAll('.qt-doc-content').map((row) => row.text())).toEqual(['1 st Pomp 230V', '2,5 m Leiding'])
  })

  it('keeps the total of the last choice when an older answer comes in later, and waits with signing (TAK-0383)', async () => {
    const boxes = wrapper.findAll('.qt-doc-option input')
    await boxes[0]?.setValue(true)
    await boxes[1]?.setValue(true)
    expect(answers).toHaveLength(2)
    expect(agree()?.attributes('disabled')).toBeDefined()

    answers[1]?.resolve(preview(36300))
    await flushPromises()
    answers[0]?.resolve(preview(24200))
    await flushPromises()
    expect(wrapper.text()).toContain('363,00')
    expect(wrapper.text()).not.toContain('242,00')
    expect(agree()?.attributes('disabled')).toBeUndefined()
  })

  it('never lets the customer sign for an old total when the new one fails, and tries again', async () => {
    await wrapper.findAll('.qt-doc-option input')[0]?.setValue(true)
    answers[0]?.reject(new ApiError('HTTP 500', 500, 'Er ging iets mis.'))
    await flushPromises()
    expect(agree()?.attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('kon niet worden berekend')

    await wrapper.findAll('button').find((button) => button.text() === 'Opnieuw proberen')?.trigger('click')
    answers[1]?.resolve(preview(24200))
    await flushPromises()
    expect(wrapper.text()).toContain('242,00')
    expect(wrapper.text()).not.toContain('Er ging iets mis.')
    expect(agree()?.attributes('disabled')).toBeUndefined()
  })

  /** The page with a source that keeps the answer, and a canvas that can be drawn on. */
  async function answering() {
    const context = { beginPath: vi.fn(), moveTo: vi.fn(), lineTo: vi.fn(), stroke: vi.fn(), clearRect: vi.fn() }
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(context as unknown as CanvasRenderingContext2D)
    vi.spyOn(HTMLCanvasElement.prototype, 'toDataURL').mockReturnValue('data:image/png;base64,INK')
    HTMLCanvasElement.prototype.setPointerCapture = vi.fn()
    const sent: RespondInput[] = []
    const source: QuoteSource = {
      load: () => Promise.resolve(structuredClone(quote)),
      preview: () => Promise.resolve(preview(24200)),
      respond: (input) => { sent.push(input); return Promise.resolve({ ...structuredClone(quote), can_respond: false }) },
      renew: () => Promise.reject(new Error('not expected')),
      pdf: () => Promise.reject(new Error('not expected')),
      terms: () => Promise.reject(new Error('not expected')),
    }
    const page = mount(OpenbareOfferteView, { props: { source } })
    await flushPromises()
    const press = async (text: string): Promise<void> => {
      await page.findAll('button').find((button) => button.text() === text)?.trigger('click')
      await flushPromises()
    }
    return { page, sent, press }
  }

  it('sends the ticked option, the name, the terms, the signature and the version when the customer agrees (TAK-0547)', async () => {
    const { page, sent, press } = await answering()
    await page.findAll('.qt-doc-option input')[1]?.setValue(true)
    await flushPromises()
    await page.findAll('input').find((input) => input.element.value === 'Jan Tuin')?.setValue('Jan de Tuin')
    await page.findAll<HTMLInputElement>('input[type="checkbox"]').pop()?.setValue(true)
    await press('Akkoord geven')
    expect(page.text()).toContain('Zet je handtekening.')
    expect(sent).toEqual([])

    await page.get('canvas').trigger('pointerdown', { pointerId: 1 })
    await page.get('canvas').trigger('pointermove', { pointerId: 1 })
    await press('Akkoord geven')
    expect(sent).toEqual([{ answer: 'akkoord', name: 'Jan de Tuin', terms: true, signature: 'data:image/png;base64,INK', options: ['k3'], reason: null, version: 'v1' }])
    page.unmount()
  })

  it('sends the reason and no signature when the customer declines (TAK-0547)', async () => {
    const { page, sent, press } = await answering()
    await press('Afwijzen')
    await page.get('textarea').setValue('Te duur')
    await press('Offerte afwijzen')
    expect(sent).toEqual([{ answer: 'afgewezen', name: 'Jan Tuin', terms: false, signature: null, options: [], reason: 'Te duur', version: 'v1' }])
    page.unmount()
  })

  it('says at the button what is still missing, and takes the colours of the kind of quote (TAK-0431)', async () => {
    const button = agree()
    await button?.trigger('click')
    const alert = wrapper.find('[role="alert"]')
    expect(alert.text()).toBe('Ga akkoord met de voorwaarden.')
    expect(alert.element.nextElementSibling?.contains(button?.element ?? null)).toBe(true)
    const page = wrapper.find<HTMLElement>('.qt-public').element
    expect(page.style.getPropertyValue('--at-navy')).toBe('#123456')
    expect(page.style.getPropertyValue('--at-teal')).toBe('#654321')
  })

  it('shows the new version in place when the quote changed, and keeps the choices of the customer', async () => {
    let version = 1
    const source: QuoteSource = {
      load: () => Promise.resolve(version === 1 ? structuredClone(quote) : { ...structuredClone(quote), version: 'v2', title: 'Beregening met pomp' }),
      preview: () => Promise.resolve(preview(24200)),
      respond: () => Promise.reject(new ApiError('HTTP 409', 409, 'Gewijzigd.', 'changed')),
      renew: () => Promise.reject(new Error('not expected')),
      pdf: () => Promise.reject(new Error('not expected')),
      terms: () => Promise.reject(new Error('not expected')),
    }
    const page = mount(OpenbareOfferteView, { props: { source } })
    await flushPromises()
    await page.findAll('.qt-doc-option input')[0]?.setValue(true)
    await flushPromises()
    version = 2
    await page.findAll('button').find((button) => button.text() === 'Afwijzen')?.trigger('click')
    await page.findAll('button').find((button) => button.text() === 'Offerte afwijzen')?.trigger('click')
    await flushPromises()
    expect(page.text()).toContain('Beregening met pomp')
    expect(page.text()).toContain('Hierboven staat nu de nieuwe versie.')
    expect(page.text()).not.toContain('erlaad')
    expect(page.findAll<HTMLInputElement>('.qt-doc-option input').map((box) => box.element.checked)).toEqual([true, false])
    expect(page.text()).toContain('242,00')
    page.unmount()
  })

  it('shows the general terms as a link next to the acceptance (TAK-0400)', async () => {
    let asked = 0
    const source: QuoteSource = {
      load: () => Promise.resolve({ ...structuredClone(quote), terms_file: { name: 'Voorwaarden.pdf' } }),
      preview: () => Promise.resolve(preview(12100)),
      respond: () => Promise.reject(new Error('not expected')),
      renew: () => Promise.reject(new Error('not expected')),
      pdf: () => Promise.reject(new Error('not expected')),
      terms: () => { asked += 1; return Promise.reject(new ApiError('HTTP 404', 404, 'Niet gevonden.')) },
    }
    const page = mount(OpenbareOfferteView, { props: { source } })
    await flushPromises()
    expect(page.text()).toContain('Ik ga akkoord met deze offerte en met de algemene voorwaarden.')
    await page.findAll('button').find((button) => button.text().startsWith('Algemene voorwaarden openen'))?.trigger('click')
    await flushPromises()
    expect(asked).toBe(1)
    expect(page.text()).toContain('niet gevonden')
    page.unmount()
  })
})
