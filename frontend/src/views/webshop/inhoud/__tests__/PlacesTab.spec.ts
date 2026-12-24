import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn } from '@/__tests__/fake-api'
import { addPlaces, publishPlaces, type ContentView } from '@/api/webshop-content'
import { askConfirm } from '@/components/ui/ask-confirm'

import { startFields, TEMPLATE_SLUG } from '../content-model'
import PagesTab from '../PagesTab.vue'
import PlacesTab from '../PlacesTab.vue'

vi.mock('vue-router', async (original) => ({ ...await original<object>(), useRouter: () => ({ push: vi.fn() }) }))
vi.mock('@/api/webshop-content', async (original) => ({ ...await original<object>(), addPlaces: vi.fn(), publishPlaces: vi.fn() }))
vi.mock('@/components/ui/ask-confirm', () => ({ askConfirm: vi.fn(() => Promise.resolve(true)) }))

const page = (slug: string, title: string, over: Record<string, unknown> = {}) => ({
  slug, draft: { title, type: 'plaats', blocks: [] }, published: null, has_draft: true, can_revert: false, is_default: true, updated_at: '2026-12-01T09:00:00Z', published_at: null, google: 'short', ...over,
})
const view = {
  pages: [
    page('rhenen', 'Rhenen'),
    page('doorn', 'Doorn', { draft: null, published: { title: 'Doorn', type: 'plaats' }, has_draft: false, is_default: false, published_at: '2026-12-02T09:00:00Z', google: 'ok' }),
    page('service', 'Service', { draft: { title: 'Service', type: 'informatie' }, google: null }),
  ],
  defaults: { legal: {}, place_template: { title: 'Beregening in {plaats}', type: 'sjabloon', blocks: [{ type: 'place-text' }] } },
} as unknown as ContentView

let restoreDialog: () => void
beforeEach(async () => {
  restoreDialog = stubDialogMethods()
  await signIn()
})
afterEach(() => {
  restoreDialog()
  vi.clearAllMocks()
})

describe('PlacesTab', () => {
  it('lists the places with their state for Google, and the pages tab leaves them out', () => {
    const rows = mount(PlacesTab, { props: { view } }).findAll('tbody tr').map((row) => row.text())
    expect(rows).toHaveLength(2)
    expect(rows[0]).toContain('beregening/doorn/')
    expect(rows[0]).toContain('Mag in Google')
    expect(rows[1]).toContain('Nog niet in Google')
    expect(mount(PagesTab, { props: { view } }).findAll('tbody tr')).toHaveLength(1)
  })

  it('adds a list of places and says which were skipped', async () => {
    vi.mocked(addPlaces).mockResolvedValue({ view, added: 2, skipped: [{ name: 'Doorn', reason: 'exists' }] })
    const wrapper = mount(PlacesTab, { props: { view } })
    await wrapper.findAll('button').find((button) => button.text().includes('Plaatsen toevoegen'))?.trigger('click')
    await wrapper.get('textarea').setValue('Ede\n Epe, Ede\n\nDoorn')
    await wrapper.findAll('dialog button').find((button) => button.text() === '3 plaatsen toevoegen')?.trigger('click')
    await flushPromises()
    expect(addPlaces).toHaveBeenCalledWith(['Ede', 'Epe', 'Doorn'])
    expect(wrapper.emitted('notify')?.[0]).toEqual(['2 plaatsen toegevoegd als concept. Bestond al: Doorn.', false])
    expect(wrapper.find('textarea').exists()).toBe(false)
  })

  it('publishes every draft in one go after a question', async () => {
    vi.mocked(publishPlaces).mockResolvedValue({ view, published: 1, newer: 1 })
    const wrapper = mount(PlacesTab, { props: { view } })
    await wrapper.findAll('button').find((button) => button.text() === 'Alle concepten publiceren (1)')?.trigger('click')
    await flushPromises()
    expect(askConfirm).toHaveBeenCalledOnce()
    expect(publishPlaces).toHaveBeenCalledWith([{ slug: 'rhenen', seen: '2026-12-01T09:00:00Z' }])
    expect(wrapper.emitted('notify')?.[0]).toEqual(['1 plaats gepubliceerd. 1 plaats niet: daar is net nog iets gewijzigd. Bekijk het concept en publiceer opnieuw.', false])
  })

  it('starts the template from the standard one', () => {
    expect(startFields(view, TEMPLATE_SLUG)).toMatchObject({ title: 'Beregening in {plaats}', type: 'sjabloon' })
  })
})
