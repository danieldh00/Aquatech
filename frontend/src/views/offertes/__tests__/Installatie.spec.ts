import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { ALL_RIGHTS } from '@/__tests__/all-rights'
import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn, stubFetch } from '@/__tests__/fake-api'

import InstallatiesjablonenView from '../InstallatiesjablonenView.vue'
import OfferteView from '../OfferteView.vue'
import { hasUnreadableInstallation, hasUnreadablePost, hoursToInput, inputToHours, installationForm, installationToSend, partForm, partsToSend, postForm } from '../installation-form'

const ID = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const ARTICLE = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const part = {
  key: 'p1', kind: 'artikel' as const, article_id: ARTICLE, code: 'RB1804', description: 'Pop-up 1804', quantity: '4', unit: 'st', unit_price_cents: 1500,
  price_manual: false, minutes_hundredths: 1500, time_manual: false, note: null, plan_key: 'plan-1', hidden: false, prefab: false,
  row: null, choice: null, per_unit_hundredths: null,
}
const post = {
  kind: 'materiaal_werk', situation: 'gazon', situation_text: null, quantity: null, unit: null, unit_minutes_hundredths: null, expected_minutes_hundredths: null,
  expected_basis_hundredths: null, reason: null, amount_cents: null, links: [], parts: [part],
}
const calc = {
  normal_minutes_hundredths: 6000, expected_minutes_hundredths: 6000, material_cents: 6000, labour_cents: 6500, correction_cents: 0, other_cents: 0,
  calculated_cents: 12500, missing: 0, parts: { p1: { amount_cents: 6000, minutes_hundredths: 6000 } },
}
const helper = { key: 'h1', name: 'Hulp', cost_rate_cents: 2500, tempo_pct: 50, days: 2 }
const travel = { mode: 'niet' as const, km_hundredths: null, minutes_hundredths: null, manual: false, installers: null, days: null, vans: null }
const result = {
  hourly_rate_cents: 6500, normal_minutes_hundredths: 6000, expected_minutes_hundredths: 6000, labour_cents: 6500, missing: 0, km_rate_missing: false,
  unplaced: { count: 1, amount_cents: 1500, minutes_hundredths: 1500, parts: { u1: { amount_cents: 1500, minutes_hundredths: 1500 } } },
  travel: { amount_cents: 0, days: 1, vans: 1, installers: 1, km_hundredths: 0, minutes_hundredths: 0, km_rate_cents: 45, hour_rate_cents: 6500, km_cents: 0, hours_cents: 0 },
  own_crew_result: {
    days: 1, lead_minutes_hundredths: 6000, helper_minutes_hundredths: 0, labour_cost_cents: 4000, travel_cost_cents: 0, company_cost_cents: 0, cost_cents: 4000,
    price_cents: 6500, margin_cents: 2500,
  },
  planning: { onsite_minutes_hundredths: 3000, travel_minutes_hundredths: 9000, total_minutes_hundredths: 12000, days: 1, installers: 1 },
}
const line = {
  id: 'l1', key: 'k1', section: 'post', section_label: 'Installatieposten', article_id: null, code: null, description: 'Zone gazon', quantity: '1', unit: 'post',
  unit_price_cents: 12500, amount_cents: 12500, vat_rate: 21, optional: false, selected: true, note: null, note_checked: false, post, calc,
}
const quote = {
  id: ID, number: 'O2026-0001', kind: 'installatie', kind_label: 'Installatie', status: 'concept', status_label: 'Concept', title: 'Tuin', customer_id: null,
  customer_name: 'Jan Tuin', quote_date: '2026-12-01', valid_until: null, expired: false, excl_cents: 12500, total_cents: 15125, owner: null, sent_at: null, viewed_at: null,
  responded_at: null, archived_at: null, invoiced: false, created_at: null, updated_at: null, reference: null,
  customer: { name: 'Jan Tuin', contact: null, address: 'Dorpsstraat 1', email: null, phone: null, vat_number: null }, delivery_same: true, delivery_address: null,
  intro: 'Installatietekst', terms: null, internal_note: null, discount_type: 'pct', discount_bp: 0, discount_cents: 0, discount_note: null, payment_days: 14, language: 'nl',
  vat_reverse_charge: false, layout: 'specificatie', deposit: { on: false, type: 'pct', bp: 0, cents: 0 }, deposit_amount_cents: 0, plan_id: null, plan_title: null,
  subtotal_cents: 12500, discount_total_cents: 0, vat_cents: 2625, vat: [], sections: [], lines: [line],
  installation: { hourly_rate_cents: null, correction_bp: 0, workshop_minutes_hundredths: null, travel, own_crew: { helpers: [helper], companies: [] }, unplaced: [{ ...part, key: 'u1', quantity: '1', plan_key: 'plan-2', description: 'Druppelslang' }], result },
  share: { active: false, url: null, shared_at: null, viewed_at: null, last_viewed_at: null, view_count: 0 }, sent_to: null, send_error: null, acceptance: null, locked: false,
  invoices: [], can_invoice: false, can_deposit_invoice: false,
}
const preview = {
  subtotal_cents: 12500, discount_total_cents: 0, excl_cents: 12500, vat_cents: 2625, total_cents: 15125, vat: [], sections: [], deposit_amount_cents: 0,
  lines: [{ amount_cents: 12500, calc }], installation: { result },
}
const settings = {
  number_prefix: 'O', valid_days: 30, hourly_rate_cents: 6500, hourly_cost_cents: 4000, min_margin_bp: 0, markup_bp: 0, vat_rate: 21, call_out_cents: 0,
  intro: 'Installatietekst', terms: null, mail_subject: null, mail_text: null, deposit_invoice: true, title: 'Offerte', trade_title: 'Offerte', trade_intro: 'Handelstekst',
  trade_terms: null, trade_mail_subject: null, trade_mail_text: null, terms_line: null, trade_terms_line: null, departure_address: 'Nunspeet', km_rate_cents: null, travel_rate_cents: null, day_hours_hundredths: 800,
  installers_per_van: 2, default_installers: 1, travel_in_day: false, helpers: [helper],
}

const [TALL, NOZZLE, OTHER, ELBOW] = ['2', '3', '4', '5'].map((digit) => `0193a1c2-7d4e-7f00-8a00-0000000a000${digit}`) as [string, string, string, string]
const option = (id: string, name: string, fits: string[] = []) => ({ id, code: name, name: 'artikel', unit: 'st', unit_price_cents: 100, vat_rate: 21, minutes_hundredths: null, category: null, fits })
const choiceOptions = [
  { key: 'spr', options: [option(ARTICLE, '1804'), option(TALL, '1812')] },
  { key: 'kop', options: [option(NOZZLE, '15VAN', [ARTICLE]), option(OTHER, '8VAN', [TALL])] },
  { key: 'kpl', options: [option(ELBOW, 'KNIE')] },
]
const choice = (key: string, name: string, id: string, quantity = 100) => ({ key, name, category_id: null, article_ids: [id], default_article_id: id, quantity_hundredths: quantity })
const choices = [choice('kop', 'Sproeikop', NOZZLE), choice('spr', 'Sproeier', ARTICLE), choice('kpl', 'Koppeling', ELBOW, 200)]
const rowPart = (key: string, id: string, field: string | null, perUnit: number, quantity: string) => ({ ...part, key, article_id: id, plan_key: null, quantity, row: 'r1', choice: field, per_unit_hundredths: perUnit })
const combined = {
  ...line, post: {
    ...post, choices, time_choice: 'spr', rows: [{ key: 'r1', quantity_hundredths: 300 }],
    parts: [rowPart('c1', ARTICLE, 'spr', 100, '3'), rowPart('c2', NOZZLE, 'kop', 100, '3'), rowPart('c3', ELBOW, 'kpl', 200, '6')],
  },
  calc: { ...calc, rows: { r1: { amount_cents: 6000, minutes_hundredths: 4500 } } },
}

interface Sent { kind: string; intro: string | null; lines: { description: string; prefab?: boolean; post?: { parts: { key: string; prefab?: boolean; article_id?: string | null; quantity?: string; row?: string | null }[]; rows?: { quantity_hundredths: number }[] } | null }[]; installation?: { workshop_minutes_hundredths?: number | null; own_crew?: unknown; unplaced: unknown[]; travel?: unknown } }

async function mountQuote(lines: unknown[] = [line], installation: unknown = quote.installation): Promise<{ wrapper: VueWrapper; saved: Sent[]; templates: Sent[] }> {
  const saved: Sent[] = []
  const templates: Sent[] = []
  stubFetch({
    [`GET /api/quotes/${ID}`]: [200, { ...quote, lines, installation }], [`PUT /api/quotes/${ID}`]: [200, quote], 'POST /api/quotes/preview': [200, preview],
    'POST /api/quotes/article-facts': [200, { data: [{ ...option(ARTICLE, 'RB1804'), stock: 3 }] }],
    'GET /api/quotes/settings': [200, settings], 'GET /api/quotes/installation-templates': [200, { templates: [] }], 'POST /api/quotes/installation-choices': [200, { data: choiceOptions }], 'GET /api/quotes/templates': [200, { templates: [] }], 'PUT /api/quotes/templates': [200, { templates: [] }],
  })
  const inner = globalThis.fetch
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (init?.method === 'PUT' && typeof init.body === 'string') {
      const body = JSON.parse(init.body) as Sent & { template?: Sent }
      if (body.template === undefined) saved.push(body)
      else templates.push(body.template)
    }
    return inner(input, init)
  })
  const empty = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: ['quotes', 'quote-settings', 'invoice', 'plan', 'planner', 'customer'].map((name) => ({ path: `/${name}`, name, component: empty })).concat({ path: '/offertes/:id', name: 'quote', component: empty }),
  })
  await router.push(`/offertes/${ID}`)
  const wrapper = mount(OfferteView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  await vi.advanceTimersByTimeAsync(600)
  await flushPromises()
  return { wrapper, saved, templates }
}

const button = (wrapper: VueWrapper, text: string) => wrapper.findAll('button').find((candidate) => candidate.text() === text)

/** The kind changes right after the click event. */
async function clickKind(radio: { trigger: (event: string) => Promise<void> }): Promise<void> {
  await radio.trigger('click')
  await vi.advanceTimersByTimeAsync(1)
}

async function autosave(): Promise<void> {
  await vi.advanceTimersByTimeAsync(2500)
  await flushPromises()
}

describe('Installatie-offerte', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    vi.useFakeTimers()
    restoreDialog = stubDialogMethods()
    await signIn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('shows posts, hours, travel, crew and what still has to be placed', async () => {
    const { wrapper } = await mountQuote()
    // The installation cards are chunks of their own.
    await vi.waitFor(() => {
      expect(wrapper.findAll('h2').map((title) => title.text())).toEqual(expect.arrayContaining(['Nog in te delen', 'Reiskosten', 'Ploeg']))
    })
    expect(wrapper.findAll('input').some((input) => (input.element as HTMLInputElement).value === 'Zone gazon')).toBe(true)
  })

  it('shows travel and the total for the planning, and saves the time in the workshop and Prefab', async () => {
    const material = { ...line, id: 'l2', key: 'k2', section: 'materiaal', section_label: 'Materialen', description: 'Losse slang', post: null, calc: null }
    const { wrapper, saved } = await mountQuote([line, material], { ...quote.installation, result: { ...result, travel: { ...result.travel, minutes_hundredths: 9000 } } })
    const tiles = () => wrapper.findAll('.qt-margin-cards > div').map((tile) => tile.text())
    expect(tiles()).toEqual(expect.arrayContaining([expect.stringMatching(/^Totaal voor de planning\s*2,0$/)]))
    expect(tiles().some((text) => text.startsWith('In de werkplaats'))).toBe(false)

    const workshop = wrapper.findAll('.ui-field').find((field) => field.text().includes('Tijd in werkplaats'))
    await workshop?.get('input').setValue('0,5')
    expect(tiles()).toEqual(expect.arrayContaining([expect.stringMatching(/^In de werkplaats\s*0,5$/), expect.stringMatching(/^Op locatie\s*0,5$/)]))
    expect(wrapper.text()).not.toContain('meer dan de verwachte uren')
    // More than the hour that is expected is a warning; it is saved all the same.
    await workshop?.get('input').setValue('1,5')
    expect(wrapper.text()).toContain('meer dan de verwachte uren')
    await wrapper.get('input[aria-label="Losse slang voorbereiden in de werkplaats"]').setValue(true)
    await autosave()
    const sent = saved[saved.length - 1]
    expect(sent?.installation?.workshop_minutes_hundredths).toBe(9000)
    expect(sent?.lines.find((other) => other.description === 'Losse slang')?.prefab).toBe(true)
  })

  it('takes a travel time for the planning when travel is not charged', async () => {
    const { wrapper, saved } = await mountQuote()
    const labels = () => wrapper.findAll('label').map((label) => label.text())
    expect(labels()).not.toContain('Km per bezoek')
    const field = wrapper.findAll('.ui-field').find((candidate) => candidate.text().includes('Reistijd per bezoek (u)'))
    expect(field?.text()).toContain('alleen voor de planning')
    await field?.get('input').setValue('1,5')
    await autosave()
    expect(saved[saved.length - 1]?.installation?.travel).toMatchObject({ mode: 'niet', minutes_hundredths: 9000, km_hundredths: null, manual: false })
  })

  // Melding: TAK-0448
  it.each([
    ['kilometres', 'Km per bezoek', '77', { km_hundredths: 7700, manual: true }],
    ['only a travel time', 'Reistijd per bezoek (u)', '1,5', { km_hundredths: 4200, minutes_hundredths: 9000, manual: true }],
  ])('keeps %s typed while the automatic lookup is running', async (_, label, value, expected) => {
    let answer: () => void = () => undefined
    const { wrapper, saved } = await mountQuote()
    const inner = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const url = input instanceof Request ? input.url : String(input)
      if (!url.includes('/api/quotes/travel-time')) return inner(input, init)
      return new Promise<Response>((resolve) => {
        answer = () => { resolve(new Response(JSON.stringify({ travel: { km_hundredths: 4200, minutes_hundredths: 6000 }, message: '' }), { status: 200, headers: { 'Content-Type': 'application/json' } })) }
      })
    })
    await wrapper.get('input[type="radio"][value="regel"]').setValue(true)
    await autosave()
    await wrapper.findAll('.ui-field').find((candidate) => candidate.text().includes(label))?.get('input').setValue(value)
    answer()
    await autosave()
    await autosave()
    expect(saved[saved.length - 1]?.installation?.travel).toMatchObject({ mode: 'regel', ...expected })
  })

  it('looks up only the kilometres when travel is charged after a time was typed for the planning', async () => {
    const asked: string[] = []
    const { wrapper, saved } = await mountQuote()
    const inner = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const url = input instanceof Request ? input.url : String(input)
      if (!url.includes('/api/quotes/travel-time')) return inner(input, init)
      asked.push(url)
      return Promise.resolve(new Response(JSON.stringify({ travel: { km_hundredths: 4200, minutes_hundredths: 6000 }, message: '' }), { status: 200, headers: { 'Content-Type': 'application/json' } }))
    })
    await wrapper.findAll('.ui-field').find((candidate) => candidate.text().includes('Reistijd per bezoek (u)'))?.get('input').setValue('1,5')
    await autosave()
    expect(asked).toHaveLength(0)
    await wrapper.get('input[type="radio"][value="regel"]').setValue(true)
    await autosave()
    await autosave()
    expect(asked).toHaveLength(1)
    expect(saved[saved.length - 1]?.installation?.travel).toMatchObject({ mode: 'regel', km_hundredths: 4200, minutes_hundredths: 9000, manual: true })
  })

  it('never says "Opgeslagen" while the expected hours cannot be read (Melding: TAK-0425)', async () => {
    const { wrapper, saved } = await mountQuote()
    const expected = wrapper.findAll('label').find((label) => label.text().startsWith('Verwacht (u)'))
    const field = wrapper.get(`[id="${expected?.attributes('for') ?? ''}"]`)

    await field.setValue('abc')
    await autosave()
    expect(wrapper.text()).toContain('Niet opgeslagen: een getal is niet te lezen')
    expect(saved).toHaveLength(0)

    await field.setValue('')
    await autosave()
    expect(wrapper.text()).not.toContain('Niet opgeslagen')
  })

  it('hides the crew, and does not send it, without the right to see internal cost', async () => {
    await signIn(ALL_RIGHTS.filter((right) => right !== 'gegevens.nacalculatie' && right !== 'beheer'))
    const { wrapper, saved } = await mountQuote()
    expect(wrapper.text()).not.toContain('Alleen intern Jijzelf')
    expect(wrapper.findAll('h2').some((title) => title.text() === 'Ploeg')).toBe(false)
    await wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'Zone gazon')?.setValue('Zone voortuin')
    await autosave()
    expect(saved[0]?.lines[0]?.description).toBe('Zone voortuin')
    expect(saved[0]?.installation).toBeDefined()
    expect(saved[0]?.installation?.own_crew).toBeUndefined()
  })

  it('names what goes away on the way to Handel, and changes nothing after Annuleren', async () => {
    const { wrapper, saved } = await mountQuote()
    const trade = wrapper.get('input[type="radio"][value="handel"]')
    await clickKind(trade)
    const dialog = wrapper.findAll('dialog').find((candidate) => candidate.text().includes('Naar een offerte Handel?'))
    expect(dialog?.text()).toContain('Deze regels worden verwijderd.')
    expect(dialog?.text()).toContain('Zone gazon')
    expect(dialog?.text()).toContain('Nog in te delen (1)')
    await dialog?.findAll('button').find((candidate) => candidate.text() === 'Annuleren')?.trigger('click')
    await autosave()
    expect(saved.every((sent) => sent.kind === 'installatie')).toBe(true)
    await clickKind(trade)
    await dialog?.findAll('button').find((candidate) => candidate.text() === 'Verwijderen')?.trigger('click')
    await flushPromises()
    await autosave()
    expect(saved[saved.length - 1]).toMatchObject({ kind: 'handel', lines: [], intro: 'Handelstekst' })
  })

  it('keeps a post whose name is cleared', async () => {
    const { wrapper, saved } = await mountQuote()
    await wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === 'Zone gazon')?.setValue('')
    await autosave()
    expect(saved[saved.length - 1]?.lines).toMatchObject([{ description: 'Post zonder naam', post: { parts: [{ key: 'p1' }] } }])
  })

  it('leaves the posts out of a quote template and says so', async () => {
    const { wrapper, saved, templates } = await mountQuote([line, { ...line, id: 'l2', key: 'k2', section: 'overig', description: 'Afvoer grond', post: undefined, calc: undefined }])
    await button(wrapper, 'Deze offerte bewaren als sjabloon')?.trigger('click')
    const dialog = wrapper.findAll('dialog').find((candidate) => candidate.text().includes('sjabloon') && candidate.find('input').exists())
    await dialog?.find('input').setValue('Tuin')
    await dialog?.findAll('button').find((candidate) => candidate.text() === 'Bewaren')?.trigger('click')
    await flushPromises()
    expect(templates[0]?.lines.map((sent) => sent.description)).toEqual(['Afvoer grond'])
    expect(wrapper.text()).toContain('De installatieposten staan er niet in')
    expect(saved).toEqual([])
  })

  it('puts a selected part of the plan under a post', async () => {
    const { wrapper, saved } = await mountQuote()
    await wrapper.get('.qt-unplaced > input').setValue(true)
    const select = wrapper.findAll('select').find((candidate) => candidate.findAll('option').some((option) => option.text() === 'Zone gazon'))
    expect(select).toBeDefined()
    await select?.setValue(select.findAll('option').find((option) => option.text() === 'Zone gazon')?.attributes('value'))
    await button(wrapper, 'Plaatsen')?.trigger('click')
    await autosave()
    const sent = saved[saved.length - 1]
    expect(sent?.installation?.unplaced).toEqual([])
    expect(sent?.lines[0]?.post?.parts.map((placed) => placed.key)).toEqual(['p1', 'u1'])
  })

  it('lets the customer see the contents of a post, without the articles that are switched off (TAK-0410)', async () => {
    const costs = { ...part, key: 'p2', kind: 'kosten' as const, article_id: null, code: null, description: 'Minikraan', plan_key: null }
    const { wrapper, saved } = await mountQuote([{ ...line, post: { ...post, parts: [part, costs] } }])
    await wrapper.get('.qt-post__toggle').trigger('click')
    await flushPromises()
    // Off by default, and then nothing asks per article.
    expect(wrapper.text()).toContain('Alleen intern: de klant ziet niets van dit blok.')
    expect(wrapper.find('[aria-label="Pop-up 1804 tonen aan de klant"]').exists()).toBe(false)
    await wrapper.get('.qt-post__body input[role="switch"]').setValue(true)
    const show = wrapper.get('[aria-label="Pop-up 1804 tonen aan de klant"]')
    expect((show.element as HTMLInputElement).checked).toBe(true)
    expect(wrapper.find('[aria-label="Minikraan tonen aan de klant"]').exists()).toBe(false)
    await autosave()
    expect(saved[saved.length - 1]?.lines[0]?.post).toMatchObject({ show_contents: true, parts: [{ hidden: false }, { hidden: false }] })
    await show.setValue(false)
    await autosave()
    expect(saved[saved.length - 1]?.lines[0]?.post).toMatchObject({ show_contents: true, parts: [{ hidden: true }, { hidden: false }] })
  })

  it('shows per article its total with labour, the stock, and what the rows leave open (TAK-0361)', async () => {
    const rowCalc = { ...calc, other_labour_cents: 0, difference_cents: 1250, calculated_cents: 11834, parts: { p1: { amount_cents: 8292, minutes_hundredths: 2500, labour_cents: 2292, total_cents: 10584 } } }
    const { wrapper } = await mountQuote([{ ...line, calc: rowCalc }])
    await wrapper.get('[aria-label$="uitklappen"]').trigger('click')
    await flushPromises()
    const text = wrapper.get('.qt-post').text().replace(/\u00a0/g, ' ')
    expect(text).toContain('€ 82,92 + € 22,92 arbeid (25 min) = € 105,84')
    expect(text).toContain('Afwijking verwacht/aangepast + € 12,50')
    // Four are needed and there are three.
    expect(wrapper.get('.qt-part .qt-low').text()).toBe('3 op voorraad')
  })

  it('shows the labour the quote adds for loose material lines (TAK-0362)', async () => {
    const { wrapper } = await mountQuote([line], { ...quote.installation, result: { ...result, loose: { amount_cents: 2292, minutes_hundredths: 2500 } } })
    expect(wrapper.get('.qt-loose').text().replace(/\u00a0/g, ' ')).toMatch(/Arbeid van losse materiaalregels · 0,4 u.*€ 22,92/)
  })

  it('gives the hours of an option only to a labour post that is optional itself (TAK-0443)', async () => {
    const material = { ...line, section: 'materiaal', section_label: 'Materiaal', article_id: ARTICLE, code: 'RB1804', unit: 'st', post: null, calc: null, minutes_hundredths: 2500, time_manual: true }
    const labour = (key: string, optional: boolean) => ({ ...line, id: key, key, section: 'arbeid', section_label: 'Arbeid', description: `Arbeid ${key}`, optional, post: { ...post, kind: 'werk', parts: [], links: ['b'] } })
    const lines = [{ ...material, id: 'a', key: 'a', description: 'Vaste pomp' }, { ...material, id: 'b', key: 'b', description: 'Extra filter', optional: true }]
    const { wrapper, saved } = await mountQuote([...lines, labour('vast', false)])
    // The hours of the option are in no price, also not with a link that was saved before.
    expect(wrapper.text()).toContain('arbeid van deze optie telt niet mee')
    await wrapper.get('[aria-label="Arbeid vast uitklappen"]').trigger('click')
    expect(wrapper.get('.qt-links').text()).toContain('Vaste pomp')
    expect(wrapper.get('.qt-links').text()).not.toContain('Extra filter')
    await button(wrapper, '+ Arbeidspost')?.trigger('click')
    await autosave()
    const added = saved[saved.length - 1]?.lines.find((sent) => sent.description === 'Arbeid') as { post?: { links?: string[] } } | undefined
    expect(added?.post?.links).toEqual(['a'])
    wrapper.unmount()

    const { wrapper: other } = await mountQuote([...lines, labour('optie', true)])
    expect(other.text()).not.toContain('arbeid van deze optie telt niet mee')
    await other.get('[aria-label="Arbeid optie uitklappen"]').trigger('click')
    expect(other.get('.qt-links').text()).toContain('Extra filter')
  })

  it('asks again about the kind after the browser closed the question itself (TAK-0460)', async () => {
    const { wrapper, saved } = await mountQuote()
    const trade = wrapper.get('input[type="radio"][value="handel"]')
    const dialog = wrapper.findAll<HTMLDialogElement>('dialog').find((candidate) => candidate.text().includes('Naar een offerte Handel?'))
    for (const attempt of [1, 2]) {
      await clickKind(trade)
      expect(dialog?.element.open, `attempt ${String(attempt)}`).toBe(true)
      dialog?.element.close()
      await dialog?.trigger('close')
    }
    await autosave()
    expect(saved.every((sent) => sent.kind === 'installatie')).toBe(true)
  })

  it('names the address of an Installatie quote "Werkadres" and of a Handel quote "Afleveradres" (TAK-0398)', async () => {
    const { wrapper } = await mountQuote([])
    expect(wrapper.text()).toContain('Werkadres')
    expect(wrapper.text()).not.toContain('Afleveradres')
    await clickKind(wrapper.get('input[type="radio"][value="handel"]'))
    await wrapper.findAll('dialog').find((candidate) => candidate.text().includes('Naar een offerte Handel?'))?.findAll('button').find((candidate) => candidate.text() === 'Verwijderen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Afleveradres')
  })

  it('fills in combinations: number, articles that fit the sprinkler, and one more row in the same post', async () => {
    const { wrapper, saved } = await mountQuote([combined])
    await wrapper.get('.qt-post__toggle').trigger('click')
    await flushPromises()
    const rows = () => wrapper.findAll('.qt-combination')
    const labels = (row: number, select: number) => rows()[row]?.findAll('select')[select]?.findAll('option').map((entry) => entry.text())
    // The field the time depends on comes first; the nozzle list has only what goes with the 1804.
    expect(rows()[0]?.findAll('.qt-combination__fields label').map((label) => label.text())).toEqual(['Sproeier', 'Sproeikop', 'Koppeling'])
    expect(labels(0, 1)).toEqual(['Kies…', '15VAN artikel'])
    expect(rows()[0]?.text()).toContain('Niet gekoppeld')

    await rows()[0]?.get('input').setValue('4')
    await button(wrapper, '+ Andere combinatie')?.trigger('click')
    await rows()[1]?.get('input').setValue('2')
    await rows()[1]?.findAll('select')[0]?.setValue(TALL)
    await autosave()
    const sent = saved[saved.length - 1]?.lines[0]?.post
    expect(sent?.rows?.map((row) => row.quantity_hundredths)).toEqual([400, 200])
    // The nozzle of the 1804 does not fit the 1812: the only one that does takes its place.
    expect(sent?.parts.map((sentPart) => [sentPart.article_id, sentPart.quantity])).toEqual([[ARTICLE, '4'], [NOZZLE, '4'], [ELBOW, '8'], [TALL, '2'], [OTHER, '2'], [ELBOW, '4']])

    await wrapper.get('[aria-label="Combinatie 1 verwijderen"]').trigger('click')
    await autosave()
    expect(saved[saved.length - 1]?.lines[0]?.post?.parts.map((sentPart) => sentPart.article_id)).toEqual([TALL, OTHER, ELBOW])
  })

  it('marks a post with an open choice, and keeps a quantity typed on an article of a combination', async () => {
    const { wrapper, saved } = await mountQuote([combined])
    expect(wrapper.get('.qt-post__facts').text()).not.toContain('nog in te vullen')
    await wrapper.get('.qt-post__toggle').trigger('click')
    await flushPromises()
    // 3 units with 9 couplings: 3 for each, so 4 units take 12.
    await wrapper.findAll('.qt-post__parts .qt-part')[2]?.findAll('input')[1]?.setValue('9')
    await wrapper.get('.qt-combination input').setValue('4')
    await wrapper.findAll('.qt-combination select')[1]?.setValue('')
    expect(wrapper.get('.qt-post__facts').text()).toContain('nog in te vullen')
    await autosave()
    expect(saved[saved.length - 1]?.lines[0]?.post?.parts.map((sent) => [sent.article_id, sent.quantity])).toEqual([[ARTICLE, '4'], [ELBOW, '12']])
  })
})

describe('installation form', () => {
  it('keeps a stored number when its text was not touched', () => {
    expect(hoursToInput(5751)).toBe('0,96')
    expect(inputToHours('0,96', 5751)).toBe(5751)
    expect(inputToHours('1,5', 5751)).toBe(9000)
    expect(inputToHours('', 5751)).toBeNull()
    expect(partsToSend([partForm(part)])).toEqual([part])
  })

  it('lets only numbers that are on the screen stop saving', () => {
    const work = installationForm({ ...quote.installation, unplaced: [], own_crew: null } as unknown as Parameters<typeof installationForm>[0])
    work.km = 'abc'
    work.mode = 'niet'
    expect(hasUnreadableInstallation(work, true)).toBe(false)
    work.mode = 'regel'
    expect(hasUnreadableInstallation(work, true)).toBe(true)
    // The travel time counts for the planning, so it is on the screen when travel is not charged as well.
    work.mode = 'niet'
    work.travel_hours = 'abc'
    expect(hasUnreadableInstallation(work, true)).toBe(true)

    const form = postForm({ ...post, choices: [], time_choice: null, rows: [] } as unknown as Parameters<typeof postForm>[0])
    form.quantity = 'abc'
    expect(hasUnreadablePost(form)).toBe(false)
    form.kind = 'werk'
    expect(hasUnreadablePost(form)).toBe(true)
  })

  it('reads a negative correction and sends the crew only when asked', () => {
    const form = { ...installationForm(quote.installation), correction: '-10%' }
    expect(installationToSend(form, false)).toMatchObject({ correction_bp: -1000 })
    expect(installationToSend(form, false).own_crew).toBeUndefined()
    expect(installationToSend(form, true).own_crew?.helpers).toEqual([helper])
  })
})

describe('Installatiesjablonen', () => {
  beforeEach(() => signIn())
  afterEach(() => { vi.unstubAllGlobals() })

  it('lists the templates and saves a new one', async () => {
    const restoreDialog = stubDialogMethods()
    const template = { id: 'sleuven-maken', name: 'Sleuven maken', kind: 'werk', unit: 'm', unit_minutes_hundredths: 500, unit_amount_cents: null, parts: [] }
    const calls = stubFetch({ 'GET /api/quotes/installation-templates': [200, { templates: [template] }], 'PUT /api/quotes/installation-templates': [200, { templates: [template] }] })
    const inner = globalThis.fetch
    let sent: unknown
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') sent = JSON.parse(init.body)
      return inner(input, init)
    })
    const wrapper = mount(InstallatiesjablonenView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Sleuven maken')
    expect(wrapper.text()).toContain('5 min')
    await button(wrapper, '+ Sjabloon')?.trigger('click')
    await wrapper.get('dialog input').setValue('Zone')
    await wrapper.get('dialog input[role="switch"]').setValue(true)
    await wrapper.get('dialog form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('PUT /api/quotes/installation-templates')
    expect(wrapper.text()).toContain('Sjabloon Zone is opgeslagen.')
    expect(sent).toMatchObject({ template: { name: 'Zone', show_contents: true } })
    restoreDialog()
    document.body.innerHTML = ''
  })
  it('has choice fields, and a time typed there goes to the article', async () => {
    const restoreDialog = stubDialogMethods()
    const template = { id: 'pop-up', name: 'Pop-up', kind: 'materiaal_werk', unit: 'stuk', unit_minutes_hundredths: 2000, unit_amount_cents: null, parts: [], choices, time_choice: 'spr' }
    stubFetch({
      'GET /api/quotes/installation-templates': [200, { templates: [template], categories: [{ id: TALL, name: 'Sproeiers' }] }], 'PUT /api/quotes/installation-templates': [200, { templates: [template] }],
      'POST /api/quotes/installation-choices': [200, { data: choiceOptions }], [`PUT /api/quotes/article-times/${TALL}`]: [200, { saved: true }],
    })
    const inner = globalThis.fetch
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return inner(input, init)
    })
    const wrapper = mount(InstallatiesjablonenView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('keuze Sproeikop')
    await button(wrapper, 'Bewerken')?.trigger('click')
    await vi.waitFor(() => { expect(wrapper.find('[aria-label="Montagetijd van 1812 in minuten"]').exists()).toBe(true) })
    const time = wrapper.get('[aria-label="Montagetijd van 1812 in minuten"]')
    await time.setValue('25')
    await time.trigger('change')
    await flushPromises()
    expect(bodies).toEqual([{ minutes_hundredths: 2500, replace: true }])
    expect(wrapper.text()).toContain('Tijd van 1812 is opgeslagen bij het artikel.')
    // Without the deciding field the first one that is left decides.
    await wrapper.get('[aria-label="Keuze Sproeier verwijderen"]').trigger('click')
    await wrapper.get('dialog form').trigger('submit')
    await flushPromises()
    expect(bodies[1]).toMatchObject({ template: { time_choice: 'kop', choices: [{ key: 'kop' }, { key: 'kpl' }] } })
    restoreDialog()
    document.body.innerHTML = ''
  })
})
