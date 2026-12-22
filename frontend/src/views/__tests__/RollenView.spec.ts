import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { rightsCatalogue, roleInstallateur, roleOwn, roles } from '@/__tests__/team-fixtures'

import RollenView from '../RollenView.vue'

const baseRoutes: Routes = {
  'GET /api/team/roles': [200, { data: roles }],
  'GET /api/team/rights': [200, rightsCatalogue],
}

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ ...baseRoutes, ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(RollenView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls, fetchSpy }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

/** Clicks a level (Geen, Inzien, Bewerken, Volledig) of a domain. */
async function setLevel(wrapper: ReturnType<typeof mount>, domain: string, level: string) {
  await wrapper.get(`input[name="niveau-${domain}"][value="${level}"]`).setValue(true)
}

function isChecked(wrapper: ReturnType<typeof mount>, selector: string): boolean {
  return (wrapper.get(selector).element as HTMLInputElement).checked
}

function sentBody(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  const body = call?.[1]?.body
  return typeof body === 'string' ? JSON.parse(body) : null
}

describe('RollenView', () => {
  beforeEach(() => {
    vi.spyOn(window, 'scrollTo').mockImplementation(() => undefined)
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('lists the roles with kind, user count and the fixed and default marks', async () => {
    const { wrapper } = await mountWith()
    const rows = wrapper.findAll('table tbody tr')
    expect(rows).toHaveLength(4)
    expect(rows[0]?.text()).toContain('Vast')
    expect(rows[0]?.text()).toContain('Niet te wijzigen')
    expect(rows[1]?.text()).toContain('Standaard')
    expect(rows[1]?.text()).toContain('3')
    expect(rows[3]?.text()).toContain('Klant')
  })

  it('sets a level per domain, offers extra actions from Bewerken and adds what they need', async () => {
    const { wrapper, fetchSpy } = await mountWith({ 'POST /api/team/roles': [201, roleOwn] })
    await button(wrapper, 'Nieuwe rol').trigger('click')
    expect(wrapper.text()).toContain('Alleen Beheerder')
    expect(wrapper.find('input[name="portaal"]').exists()).toBe(false)
    expect(wrapper.get('input[name="plannen.goedkeuren"]').attributes('disabled')).toBeDefined()

    await setLevel(wrapper, 'plannen', 'bewerken')
    await wrapper.get('input[name="plannen.goedkeuren"]').setValue(true)
    // Goedkeuren brings Alle plannen, which stays on as long as it is needed.
    expect(isChecked(wrapper, 'input[name="plannen.alle"]')).toBe(true)
    expect(wrapper.get('input[name="plannen.alle"]').attributes('disabled')).toBeDefined()

    await wrapper.get('input[name="name"]').setValue('Werkvoorbereider')
    await wrapper.get('#role-form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy, 'POST')).toEqual({
      name: 'Werkvoorbereider',
      description: null,
      kind: 'medewerker',
      rights: ['plannen.inzien', 'plannen.bewerken', 'plannen.alle', 'plannen.goedkeuren'],
    })
    expect(wrapper.text()).toContain('De rol Werkvoorbereider is toegevoegd.')
  })

  it('drops the extra actions below Bewerken', async () => {
    const { wrapper } = await mountWith()
    await button(wrapper, 'Nieuwe rol').trigger('click')
    await setLevel(wrapper, 'plannen', 'volledig')
    await wrapper.get('input[name="plannen.goedkeuren"]').setValue(true)
    await setLevel(wrapper, 'plannen', 'inzien')
    expect(isChecked(wrapper, 'input[name="plannen.goedkeuren"]')).toBe(false)
    expect(isChecked(wrapper, 'input[name="niveau-plannen"][value="inzien"]')).toBe(true)
  })

  it('keeps sensitive data on while a level needs it and says so in the summary', async () => {
    const { wrapper } = await mountWith()
    await button(wrapper, 'Nieuwe rol').trigger('click')
    expect(wrapper.get('.rp-summary').text()).toContain('Inkoopprijzen & kostprijs')
    await setLevel(wrapper, 'inkoop', 'bewerken')
    const data = wrapper.get('input[name="gegevens.inkoopprijzen"]')
    expect((data.element as HTMLInputElement).checked).toBe(true)
    expect(data.attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Nodig voor Inkoop: bewerken.')
    expect(wrapper.get('.rp-summary').text()).toContain('Bewerken: Inkoop')
    expect(wrapper.get('.rp-summary').text()).not.toContain('Ziet niet')
  })

  it('starts from a template, and switching the mobile app off drops its screens', async () => {
    const { wrapper } = await mountWith()
    await button(wrapper, 'Nieuwe rol').trigger('click')
    await wrapper.get('select[name="template"]').setValue('monteur')
    expect(isChecked(wrapper, 'input[name="niveau-werkorders"][value="bewerken"]')).toBe(true)
    expect(isChecked(wrapper, 'input[name="mobiel.werkorders"]')).toBe(true)
    await wrapper.get('input[name="mobiel.app"]').setValue(false)
    expect(isChecked(wrapper, 'input[name="mobiel.werkorders"]')).toBe(false)
  })

  it('offers a customer role only its own rights', async () => {
    const { wrapper } = await mountWith()
    await button(wrapper, 'Nieuwe rol').trigger('click')
    await wrapper.get('select[name="kind"]').setValue('klant')
    expect(wrapper.find('input[name="niveau-werkorders"]').exists()).toBe(false)
    expect(wrapper.find('input[name="portaal"]').exists()).toBe(true)
  })

  it('saves a changed role without its kind', async () => {
    const { wrapper, fetchSpy } = await mountWith({ [`PUT /api/team/roles/${roleInstallateur.id}`]: [200, roleInstallateur] })
    await wrapper.get('button[aria-label="Rol Installateur bewerken"]').trigger('click')
    expect(wrapper.text()).toContain('3 gebruikers hebben deze rol.')
    expect(wrapper.findAll('button').some((candidate) => candidate.text() === 'Rol verwijderen')).toBe(false)
    await setLevel(wrapper, 'werkorders', '')
    await wrapper.get('#role-form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toEqual({ name: 'Installateur', description: null, rights: ['plannen.inzien'] })
  })

  it('deletes an own role after a second click and shows a refusal', async () => {
    const { wrapper, calls } = await mountWith({
      [`DELETE /api/team/roles/${roleOwn.id}`]: [422, { message: 'x', errors: { role: ['Deze rol heeft nog 1 gebruiker.'] } }],
    })
    await wrapper.get('button[aria-label="Rol Werkvoorbereider bewerken"]').trigger('click')
    await button(wrapper, 'Rol verwijderen').trigger('click')
    expect(calls.some((call) => call.startsWith('DELETE'))).toBe(false)
    await button(wrapper, 'Ja, verwijderen').trigger('click')
    await flushPromises()
    expect(wrapper.get('#role-form').text()).toContain('Deze rol heeft nog 1 gebruiker.')
  })

  it('removes a deleted role from the list', async () => {
    const { wrapper } = await mountWith({ [`DELETE /api/team/roles/${roleOwn.id}`]: [204] })
    await wrapper.get('button[aria-label="Rol Werkvoorbereider bewerken"]').trigger('click')
    stubFetch({ ...baseRoutes, [`DELETE /api/team/roles/${roleOwn.id}`]: [204], 'GET /api/team/roles': [200, { data: roles.filter((role) => role.id !== roleOwn.id) }] })
    await button(wrapper, 'Rol verwijderen').trigger('click')
    await button(wrapper, 'Ja, verwijderen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De rol Werkvoorbereider is verwijderd.')
    expect(wrapper.findAll('table tbody tr')).toHaveLength(3)
  })

  it('says when the roles cannot be loaded', async () => {
    const { wrapper } = await mountWith({ 'GET /api/team/rights': [500, {}] })
    expect(wrapper.get('[role="alert"]').text()).toContain('De rollen konden niet worden geladen')
    expect(button(wrapper, 'Nieuwe rol').attributes('disabled')).toBeDefined()
  })
})
