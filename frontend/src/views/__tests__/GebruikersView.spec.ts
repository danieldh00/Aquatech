import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { rightsCatalogue, roles, userActive, userDisabled, userInvited, userPage } from '@/__tests__/team-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import GebruikersView from '../GebruikersView.vue'

const firstPage = 'GET /api/team/users?page=1&per_page=25'
const baseRoutes: Routes = {
  [firstPage]: [200, userPage([userActive, userInvited, userDisabled])],
  'GET /api/team/roles': [200, { data: roles }],
  'GET /api/team/rights': [200, rightsCatalogue],
}

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ ...baseRoutes, ...routes })
  const wrapper = mount(GebruikersView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('GebruikersView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('lists the accounts with their status in words', async () => {
    const { wrapper } = await mountWith()
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(3)
    expect(rows[0]?.text()).toContain('Anna de Vries')
    expect(rows[0]?.text()).toContain('Actief')
    expect(rows[1]?.text()).toContain('Uitnodiging open')
    expect(rows[2]?.text()).toContain('Uitgeschakeld')
    // Only staff roles in the filter, after "Alle rollen".
    expect(wrapper.findAll('select')[0]?.findAll('option').map((option) => option.text())).toEqual(['Alle rollen', 'Beheerder', 'Installateur', 'Werkvoorbereider'])
  })

  it('searches on the server after a short pause in typing', async () => {
    vi.useFakeTimers()
    const { wrapper, calls } = await mountWith({ 'GET /api/team/users?q=an&page=1&per_page=25': [200, userPage([userActive])] })
    await wrapper.get('input[type="search"]').setValue('a')
    await wrapper.get('input[type="search"]').setValue('an')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(calls.filter((call) => call.includes('q='))).toEqual(['GET /api/team/users?q=an&page=1&per_page=25'])
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
  })

  it('filters on status at once', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/team/users?status=uitgeschakeld&page=1&per_page=25': [200, userPage([userDisabled])] })
    await wrapper.findAll('select')[1]?.setValue('uitgeschakeld')
    await flushPromises()
    expect(calls).toContain('GET /api/team/users?status=uitgeschakeld&page=1&per_page=25')
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
  })

  it('invites a new colleague and says where the mail went', async () => {
    const { wrapper } = await mountWith({ 'POST /api/team/users': [201, userInvited] })
    await button(wrapper, 'Nieuwe medewerker').trigger('click')
    const form = wrapper.get('#new-user-form')
    const inputs = form.findAll('input')
    await inputs[0]?.setValue('Bram Jansen')
    await inputs[1]?.setValue('bram@example.com')
    await form.trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Uitnodiging verstuurd naar bram@example.com.')
  })

  it('shows a refused address at the field', async () => {
    const { wrapper } = await mountWith({ 'POST /api/team/users': [422, { message: 'x', errors: { email: ['Dit e-mailadres is al in gebruik.'] } }] })
    await button(wrapper, 'Nieuwe medewerker').trigger('click')
    await wrapper.get('#new-user-form').trigger('submit')
    await flushPromises()
    const field = wrapper.get('#new-user-form input[type="email"]')
    expect(field.attributes('aria-invalid')).toBe('true')
    expect(wrapper.get('#new-user-form').text()).toContain('Dit e-mailadres is al in gebruik.')
  })

  it('asks a second click before disabling, then shows the new status', async () => {
    const { wrapper, calls } = await mountWith({ [`POST /api/team/users/${userActive.id}/disable`]: [200, { ...userActive, disabled: true }] })
    await wrapper.get(`button[aria-label="${userActive.name} bewerken"]`).trigger('click')
    await button(wrapper, 'Uitschakelen').trigger('click')
    expect(calls.some((call) => call.endsWith('/disable'))).toBe(false)
    expect(wrapper.text()).toContain('Klik nogmaals om te bevestigen.')
    await button(wrapper, 'Ja, uitschakelen').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/team/users/${userActive.id}/disable`)
    expect(button(wrapper, 'Inschakelen').exists()).toBe(true)
    await button(wrapper, 'Annuleren').trigger('click')
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('Uitgeschakeld')
  })

  it('resets 2FA after confirming and sends the invitation again', async () => {
    const { wrapper } = await mountWith({
      [`DELETE /api/team/users/${userActive.id}/two-factor`]: [200, { ...userActive, two_factor_enabled: false }],
      [`POST /api/team/users/${userActive.id}/invite`]: [200, { message: 'De mail om een wachtwoord in te stellen is verstuurd.' }],
    })
    await wrapper.get(`button[aria-label="${userActive.name} bewerken"]`).trigger('click')
    await button(wrapper, '2FA resetten').trigger('click')
    await button(wrapper, 'Ja, 2FA resetten').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De tweestapsverificatie is uitgezet.')
    expect(wrapper.findAll('button').some((candidate) => candidate.text() === '2FA resetten')).toBe(false)
    await button(wrapper, 'Uitnodiging opnieuw sturen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De mail om een wachtwoord in te stellen is verstuurd.')
  })

  it('mails the invitation for the mobile app', async () => {
    const { wrapper, calls } = await mountWith({
      [`POST /api/team/users/${userActive.id}/app-invite`]: [200, { message: 'De uitnodiging voor de mobiele app is verstuurd.' }],
    })
    await wrapper.get(`button[aria-label="${userActive.name} bewerken"]`).trigger('click')
    await button(wrapper, 'Uitnodiging mobiele app').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/team/users/${userActive.id}/app-invite`)
    expect(wrapper.text()).toContain('De uitnodiging voor de mobiele app is verstuurd.')
  })

  it('logs a user out everywhere and says how many sessions ended', async () => {
    const { wrapper, calls } = await mountWith({ [`POST /api/team/users/${userActive.id}/logout`]: [200, { ended_sessions: 3 }] })
    await wrapper.get(`button[aria-label="${userActive.name} bewerken"]`).trigger('click')
    await button(wrapper, 'Overal uitloggen').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/team/users/${userActive.id}/logout`)
    expect(wrapper.text()).toContain('is overal uitgelogd (3 sessies beëindigd)')
  })

  it('deletes an account only after a second click with the own password', async () => {
    const { wrapper, calls } = await mountWith({ [`DELETE /api/team/users/${userActive.id}`]: [200, { deleted: true }] })
    await wrapper.get(`button[aria-label="${userActive.name} bewerken"]`).trigger('click')
    await button(wrapper, 'Verwijderen…').trigger('click')
    expect(calls.some((call) => call.startsWith('DELETE'))).toBe(false)
    await wrapper.get('input[type="password"]').setValue('Tuin-Plan-2026!')
    await button(wrapper, 'Ja, verwijderen').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/team/users/${userActive.id}`)
    expect(wrapper.text()).toContain(`Het account van ${userActive.name} is verwijderd.`)
  })

  it('saves name, phone and role and shows a refused role at the field', async () => {
    const { wrapper } = await mountWith({
      [`PUT /api/team/users/${userActive.id}`]: [422, { message: 'x', errors: { role: ['Dit is de laatste actieve beheerder.'] } }],
    })
    await wrapper.get(`button[aria-label="${userActive.name} bewerken"]`).trigger('click')
    await wrapper.get('#edit-user-form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('#edit-user-form').text()).toContain('Dit is de laatste actieve beheerder.')
  })

  it('offers no disable or 2FA reset on the own account', async () => {
    const self = { ...userActive, id: owner.id, name: owner.name }
    const { wrapper } = await mountWith({ [firstPage]: [200, userPage([self])] })
    await wrapper.get(`button[aria-label="${owner.name} bewerken"]`).trigger('click')
    const texts = wrapper.findAll('button').map((candidate) => candidate.text())
    expect(texts).not.toContain('Uitschakelen')
    expect(texts).not.toContain('2FA resetten')
    expect(texts).not.toContain('Verwijderen…')
    expect(texts).not.toContain('Overal uitloggen')
  })

  it('says when the list cannot be loaded', async () => {
    const { wrapper } = await mountWith({ [firstPage]: [500, {}] })
    expect(wrapper.get('[role="alert"]').text()).toContain('De gebruikers konden niet worden geladen')
  })
})
