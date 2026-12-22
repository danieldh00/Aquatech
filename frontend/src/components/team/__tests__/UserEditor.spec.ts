import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { rightsCatalogue, roles, userActive } from '@/__tests__/team-fixtures'
import type { RightsCatalogue } from '@/api/team'
import { refreshSession, resetSessionForTests } from '@/session'

import UserEditor from '../UserEditor.vue'

/** Purchasing is locked, as in the real catalogue. */
const catalogue: RightsCatalogue = {
  ...rightsCatalogue,
  data: rightsCatalogue.data.map((right) => ({ ...right, locked: right.locked || right.domain === 'inkoop' || right.key === 'gegevens.inkoopprijzen' })),
}
const path = `PUT /api/team/users/${userActive.id}`

function mountEditor(user: Partial<typeof userActive> = {}, routes: Routes = {}) {
  const calls: Record<string, unknown>[] = []
  stubFetch(routes)
  const send = globalThis.fetch
  vi.stubGlobal('fetch', (input: RequestInfo, init?: RequestInit) => {
    if (init?.method === 'PUT' && typeof init.body === 'string') calls.push(JSON.parse(init.body) as Record<string, unknown>)
    return send(input, init)
  })
  const wrapper = mount(UserEditor, { props: { user: { ...userActive, ...user }, roles, catalogue }, attachTo: document.body })
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mountEditor>['wrapper'], text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('UserEditor', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows person and role, the rights of the role and no difference', () => {
    const { wrapper } = mountEditor()
    expect(wrapper.get('h1').text()).toBe('Rechten van Anna de Vries — rol: Installateur')
    expect(wrapper.get<HTMLInputElement>('input[name="niveau-werkorders"][value="bewerken"]').element.checked).toBe(true)
    expect(wrapper.text()).not.toContain('+ extra')
    expect(wrapper.text()).not.toContain('− beperkt')
    expect(wrapper.text()).toContain('Alleen Beheerder')
    expect(wrapper.find('input[name="niveau-inkoop"]').exists()).toBe(false)
  })

  it('labels what differs, brings it back to the role and saves everything the person may do', async () => {
    const { wrapper, calls } = mountEditor({}, { [path]: [200, userActive] })
    await wrapper.get('input[name="niveau-werkorders"][value="inzien"]').setValue(true)
    await wrapper.get('input[name="niveau-plannen"][value="bewerken"]').setValue(true)
    expect(wrapper.text()).toContain('+ extra')
    expect(wrapper.text()).toContain('− beperkt')

    await wrapper.get('button[aria-label="Werkorders: terug naar rol"]').trigger('click')
    expect(wrapper.text()).not.toContain('− beperkt')

    await wrapper.get('#edit-user-form').trigger('submit')
    await flushPromises()
    expect(calls[0]).toMatchObject({ role: 'installateur' })
    expect([...(calls[0]?.rights as string[])].sort()).toEqual(['plannen.bewerken', 'plannen.inzien', 'werkorders.bewerken', 'werkorders.inzien'])
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('sends no rights when only a detail changed, so a later change of the role stays', async () => {
    const { wrapper, calls } = mountEditor({ rights_added: ['plannen.bewerken'] }, { [path]: [200, userActive] })
    await wrapper.get('input[autocomplete="tel"], input[type="tel"]').setValue('0612345678')
    await wrapper.get('#edit-user-form').trigger('submit')
    await flushPromises()
    expect(calls[0]).toMatchObject({ phone: '0612345678' })
    expect(calls[0]).not.toHaveProperty('rights')
  })

  it('asks what happens with the differences when the role changes', async () => {
    const { wrapper } = mountEditor({ rights_added: ['plannen.bewerken'], rights_removed: ['werkorders.bewerken'] })
    await wrapper.get('select[name="role"]').setValue('werkvoorbereider')
    expect(wrapper.text()).toContain('Wil je die houden bij de rol Werkvoorbereider?')
    expect(button(wrapper, 'Opslaan').attributes('disabled')).toBeDefined()

    await button(wrapper, 'Ja, verschillen houden').trigger('click')
    expect(wrapper.get<HTMLInputElement>('input[name="niveau-plannen"][value="bewerken"]').element.checked).toBe(true)
    expect(button(wrapper, 'Opslaan').attributes('disabled')).toBeUndefined()

    await wrapper.get('select[name="role"]').setValue('installateur')
    await button(wrapper, 'Nee, alleen de nieuwe rol').trigger('click')
    expect(wrapper.text()).not.toContain('+ extra')
  })

  it('leaves nothing to choose for Beheerder and sends no rights', async () => {
    const { wrapper, calls } = mountEditor({ role: { key: 'beheerder', name: 'Beheerder' } }, { [path]: [200, userActive] })
    const choices = wrapper.findAll<HTMLInputElement>('.rp input')
    expect(choices.length).toBeGreaterThan(5)
    expect(choices.every((input) => input.element.disabled)).toBe(true)
    await wrapper.get('#edit-user-form').trigger('submit')
    await flushPromises()
    expect(calls[0]).not.toHaveProperty('rights')
  })
})
