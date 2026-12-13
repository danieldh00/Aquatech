import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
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

function rightBox(wrapper: ReturnType<typeof mount>, label: string) {
  const item = wrapper.findAll('fieldset li').find((candidate) => candidate.text().includes(label))
  if (item === undefined) throw new Error(`right "${label}" not found`)
  return item
}

function sentBody(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  const body = call?.[1]?.body
  return typeof body === 'string' ? JSON.parse(body) : null
}

describe('RollenView', () => {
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

  it('lists the roles with kind, user count and the fixed and default marks', async () => {
    const { wrapper } = await mountWith()
    const rows = wrapper.findAll('table:not(.matrix) tbody tr')
    expect(rows).toHaveLength(4)
    expect(rows[0]?.text()).toContain('Vast')
    expect(rows[0]?.text()).toContain('Niet te wijzigen')
    expect(rows[1]?.text()).toContain('Standaard')
    expect(rows[1]?.text()).toContain('3')
    expect(rows[3]?.text()).toContain('Klant')
  })

  it('switches on what a right needs and shows it as needed', async () => {
    const { wrapper, fetchSpy } = await mountWith({ 'POST /api/team/roles': [201, roleOwn] })
    await button(wrapper, 'Nieuwe rol').trigger('click')
    // Only staff rights for a staff role; the locked right beheer is not offered.
    const labels = wrapper.findAll('fieldset li').map((item) => item.text())
    expect(labels.some((text) => text.includes('Klantportaal'))).toBe(false)
    expect(labels.some((text) => text.includes('Gebruikers en rollen'))).toBe(false)

    await rightBox(wrapper, 'Plannen goedkeuren').get('input').setValue(true)
    const base = rightBox(wrapper, 'Beregeningsplanner').get('input')
    expect((base.element as HTMLInputElement).checked).toBe(true)
    expect(base.attributes('disabled')).toBeDefined()
    expect(rightBox(wrapper, 'Beregeningsplanner').text()).toContain('Nodig voor Alle plannen, Plannen goedkeuren.')

    await wrapper.get('#role-form input').setValue('Werkvoorbereider')
    await wrapper.get('#role-form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy, 'POST')).toEqual({
      name: 'Werkvoorbereider',
      description: null,
      kind: 'medewerker',
      rights: ['plannen', 'plannen.alle', 'plannen.goedkeuren'],
    })
    expect(wrapper.text()).toContain('De rol Werkvoorbereider is toegevoegd.')
  })

  it('drops rights that do not fit when the kind changes', async () => {
    const { wrapper } = await mountWith()
    await button(wrapper, 'Nieuwe rol').trigger('click')
    await rightBox(wrapper, 'Werkorders').get('input').setValue(true)
    await wrapper.findAll('#role-form select')[0]?.setValue('klant')
    const labels = wrapper.findAll('fieldset li').map((item) => item.text())
    expect(labels.some((text) => text.includes('Werkorders'))).toBe(false)
    expect(labels.some((text) => text.includes('Klantportaal'))).toBe(true)
  })

  it('saves a changed role without its kind', async () => {
    const { wrapper, fetchSpy } = await mountWith({ [`PUT /api/team/roles/${roleInstallateur.id}`]: [200, roleInstallateur] })
    await wrapper.get('button[aria-label="Rol Installateur bewerken"]').trigger('click')
    expect(wrapper.findAll('button').some((candidate) => candidate.text() === 'Rol verwijderen')).toBe(false)
    await rightBox(wrapper, 'Werkorders').get('input').setValue(false)
    await wrapper.get('#role-form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toEqual({ name: 'Installateur', description: null, rights: ['plannen'] })
  })

  it('saves a tick in the rights matrix at once', async () => {
    const { wrapper, fetchSpy } = await mountWith({ [`PUT /api/team/roles/${roleInstallateur.id}`]: [200, roleInstallateur] })
    await wrapper.get(`input[aria-label="Werkorders en klantdossiers voor Installateur"]`).setValue(false)
    await flushPromises()
    expect(sentBody(fetchSpy, 'PUT')).toEqual({ name: 'Installateur', description: null, rights: ['plannen'] })
    expect(wrapper.get(`input[aria-label="Beregeningsplanner voor Beheerder"]`).attributes('disabled')).toBeDefined()
  })

  it('keeps the boxes of a role off while its tick is saved, and of other roles on', async () => {
    const { wrapper } = await mountWith({ [`PUT /api/team/roles/${roleInstallateur.id}`]: [200, roleInstallateur] })
    const own = 'input[aria-label="Werkorders en klantdossiers voor Installateur"]'
    const other = 'input[aria-label="Werkorders en klantdossiers voor Werkvoorbereider"]'
    await wrapper.get(own).setValue(false)
    expect(wrapper.get(own).attributes('disabled')).toBeDefined()
    expect(wrapper.get(other).attributes('disabled')).toBeUndefined()
    await flushPromises()
    expect(wrapper.get(own).attributes('disabled')).toBeUndefined()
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
    expect(wrapper.findAll('table:not(.matrix) tbody tr')).toHaveLength(3)
  })

  it('says when the roles cannot be loaded', async () => {
    const { wrapper } = await mountWith({ 'GET /api/team/rights': [500, {}] })
    expect(wrapper.get('[role="alert"]').text()).toContain('De rollen konden niet worden geladen')
    expect(button(wrapper, 'Nieuwe rol').attributes('disabled')).toBeDefined()
  })
})
