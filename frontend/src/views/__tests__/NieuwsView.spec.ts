import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import { newsFresh, newsPage, newsPinned } from '@/__tests__/news-fixtures'

import NieuwsView from '../NieuwsView.vue'

async function mountWith(routes: Routes) {
  const calls = stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(NieuwsView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls, fetchSpy }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

function sentBody(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  const body = call?.[1]?.body
  return typeof body === 'string' ? JSON.parse(body) : null
}

beforeEach(() => signIn())

describe('NieuwsView', () => {
  let restoreDialog: () => void

  beforeEach(() => {
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('shows the messages with their marks and marks the page as seen', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/news': [200, newsPage()], 'POST /api/news/seen': [200, { unread: 0 }] })
    const cards = wrapper.findAll('section.ui-card')
    expect(cards).toHaveLength(2)
    expect(cards[0]?.text()).toContain('Kerstsluiting')
    expect(cards[0]?.text()).toContain('Vastgezet')
    expect(cards[0]?.text()).toContain('Ook voor klanten')
    expect(cards[0]?.text()).toContain('1 december 2026')
    expect(cards[0]?.get('.body').text()).toContain('Fijne feestdagen!')
    expect(cards[1]?.text()).toContain('Nieuw')
    expect(calls).toContain('POST /api/news/seen')
  })

  it('shows the version log with new marks, bold text and the version number', async () => {
    const { wrapper } = await mountWith({ 'GET /api/news': [200, newsPage()], 'POST /api/news/seen': [200, { unread: 0 }] })
    const releases = wrapper.findAll('.release')
    expect(releases).toHaveLength(2)
    expect(releases[0]?.text()).toContain('Updates in de nieuwe app')
    expect(releases[0]?.text()).toContain('versie 1.77.8')
    expect(releases[0]?.text()).toContain('14 december 2026')
    expect(releases[0]?.text()).toContain('Nieuw')
    expect(releases[0]?.get('strong').text()).toBe('draaiende versie')
    expect(releases[1]?.classes()).not.toContain('release--new')
    expect(releases[1]?.findAll('li')).toHaveLength(2)
  })

  it('says so when there are no versions to show', async () => {
    const { wrapper } = await mountWith({ 'GET /api/news': [200, newsPage([newsPinned], false, [])] })
    expect(wrapper.text()).toContain('Nog niets te melden.')
  })

  it('does not mark as seen without new messages and hides editing without the right', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/news': [200, newsPage([newsPinned], false)] })
    expect(calls).not.toContain('POST /api/news/seen')
    expect(wrapper.text()).not.toContain('Nieuw bericht')
    expect(wrapper.text()).not.toContain('Bewerken')
  })

  it('shows an empty state and a load error', async () => {
    const empty = await mountWith({ 'GET /api/news': [200, newsPage([], true)] })
    expect(empty.wrapper.text()).toContain('Er zijn nog geen berichten.')
    empty.wrapper.unmount()
    vi.unstubAllGlobals()

    const failed = await mountWith({ 'GET /api/news': [500, { message: 'Kapot' }] })
    expect(failed.wrapper.text()).toContain('Het nieuws kon niet worden geladen')
  })

  it('places a message with mail and reports how many colleagues got it', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/news': [200, newsPage([newsPinned])],
      'POST /api/news': [201, { data: newsFresh, mailed: 2 }],
    })
    await button(wrapper, 'Nieuw bericht').trigger('click')
    await wrapper.get('#news-form input').setValue('Nieuwe bus')
    await wrapper.get('#news-form textarea').setValue('Vanaf maandag.')
    await wrapper.get('#news-form select').setValue('iedereen')
    const boxes = wrapper.findAll('#news-form input[type="checkbox"]')
    await boxes[1]?.setValue(true)
    await wrapper.get('#news-form').trigger('submit')
    await flushPromises()

    expect(sentBody(fetchSpy, 'POST')).toEqual({ title: 'Nieuwe bus', body: 'Vanaf maandag.', audience: 'iedereen', pinned: false, mail: true })
    expect(wrapper.text()).toContain("Het bericht is geplaatst. Het is naar 2 collega's gemaild.")
  })

  it('shows field errors from the server', async () => {
    const { wrapper } = await mountWith({
      'GET /api/news': [200, newsPage([])],
      'POST /api/news': [422, { message: 'Ongeldig', errors: { title: ['Titel is verplicht.'] } }],
    })
    await button(wrapper, 'Nieuw bericht').trigger('click')
    await wrapper.get('#news-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Titel is verplicht.')
  })

  it('changes a message without the mail choice and removes one after confirmation', async () => {
    const { wrapper, fetchSpy, calls } = await mountWith({
      'GET /api/news': [200, newsPage([newsPinned])],
      [`PUT /api/news/${newsPinned.id}`]: [200, { data: { ...newsPinned, title: 'Sluiting' } }],
      [`DELETE /api/news/${newsPinned.id}`]: [204],
    })
    await button(wrapper, 'Bewerken').trigger('click')
    expect(wrapper.findAll('#news-form input[type="checkbox"]')).toHaveLength(1)
    await wrapper.get('#news-form input').setValue('Sluiting')
    await wrapper.get('#news-form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toEqual({ title: 'Sluiting', body: newsPinned.body, audience: 'iedereen', pinned: true })
    expect(wrapper.text()).toContain('Het bericht is opgeslagen.')

    await button(wrapper, 'Bewerken').trigger('click')
    await button(wrapper, 'Bericht verwijderen').trigger('click')
    expect(calls).not.toContain(`DELETE /api/news/${newsPinned.id}`)
    await button(wrapper, 'Ja, verwijderen').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/news/${newsPinned.id}`)
    expect(wrapper.text()).toContain('Het bericht is verwijderd.')
  })
})
