import { describe, expect, it } from 'vitest'

import { fakeApi, routeFetcher } from '@/__tests__/fake-api'
import { rightsCatalogue, roleOwn, roles, userActive, userPage } from '@/__tests__/team-fixtures'

import { ApiContractError, ApiValidationError } from '../errors'
import { createApiClient } from '../http'
import {
  createRole,
  createUser,
  deleteRole,
  disableUser,
  enableUser,
  fetchRights,
  fetchRoles,
  fetchUsers,
  inviteUser,
  resetUserTwoFactor,
  setPassword,
  updateRole,
  updateUser,
  usersPath,
} from '../team'

const userId = userActive.id

describe('team api', () => {
  it('builds the list query with only the filters that are set', () => {
    expect(usersPath()).toBe('/api/team/users?page=1&per_page=25')
    expect(usersPath({ search: '  anna ', role: 'installateur', status: 'actief', page: 2, perPage: 50 })).toBe(
      '/api/team/users?q=anna&role=installateur&status=actief&page=2&per_page=50',
    )
    expect(usersPath({ search: '   ', role: '', status: '' })).toBe('/api/team/users?page=1&per_page=25')
  })

  it('reads a page of staff accounts', async () => {
    const client = fakeApi({ 'GET /api/team/users?page=1&per_page=25': [200, userPage([userActive], 40)] })
    await expect(fetchUsers({}, client)).resolves.toEqual(userPage([userActive], 40))
  })

  it('rejects a user without the invitation flag or with a bad id', async () => {
    const withoutFlag = Object.fromEntries(Object.entries(userActive).filter(([key]) => key !== 'invite_pending'))
    const client = fakeApi({ 'GET /api/team/users?page=1&per_page=25': [200, userPage([withoutFlag])] })
    await expect(fetchUsers({}, client)).rejects.toBeInstanceOf(ApiContractError)
    const badId = fakeApi({ 'GET /api/team/users?page=1&per_page=25': [200, userPage([{ ...userActive, id: '1' }])] })
    await expect(fetchUsers({}, badId)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('reads the roles and the catalogue of rights', async () => {
    const client = fakeApi({ 'GET /api/team/roles': [200, { data: roles }], 'GET /api/team/rights': [200, rightsCatalogue] })
    await expect(fetchRoles(client)).resolves.toEqual(roles)
    await expect(fetchRights(client)).resolves.toEqual(rightsCatalogue)
  })

  it('rejects a role with a negative user count and a right without needs', async () => {
    await expect(fetchRoles(fakeApi({ 'GET /api/team/roles': [200, { data: [{ ...roleOwn, users_count: -1 }] }] }))).rejects.toBeInstanceOf(ApiContractError)
    const right = Object.fromEntries(Object.entries(rightsCatalogue.data[0] ?? {}).filter(([key]) => key !== 'needs'))
    await expect(fetchRights(fakeApi({ 'GET /api/team/rights': [200, { data: [right], kinds: {} }] }))).rejects.toBeInstanceOf(ApiContractError)
  })

  it('sends role changes to the right addresses', async () => {
    const calls: string[] = []
    const client = createApiClient({
      readCookies: () => 'XSRF-TOKEN=test',
      fetcher: routeFetcher(
        {
          'POST /api/team/roles': [201, roleOwn],
          [`PUT /api/team/roles/${roleOwn.id}`]: [200, roleOwn],
          [`DELETE /api/team/roles/${roleOwn.id}`]: [204],
        },
        calls,
      ),
    })
    await expect(createRole({ name: 'Werkvoorbereider', description: null, kind: 'medewerker', rights: ['plannen'] }, client)).resolves.toEqual(roleOwn)
    await expect(updateRole(roleOwn.id, { name: 'Werkvoorbereider', description: null, rights: [] }, client)).resolves.toEqual(roleOwn)
    await expect(deleteRole(roleOwn.id, client)).resolves.toBeUndefined()
    expect(calls).toEqual(['POST /api/team/roles', `PUT /api/team/roles/${roleOwn.id}`, `DELETE /api/team/roles/${roleOwn.id}`])
  })

  it('sends account changes to the right addresses', async () => {
    const client = fakeApi({
      'POST /api/team/users': [201, userActive],
      [`PUT /api/team/users/${userId}`]: [200, userActive],
      [`POST /api/team/users/${userId}/disable`]: [200, { ...userActive, disabled: true }],
      [`POST /api/team/users/${userId}/enable`]: [200, userActive],
      [`POST /api/team/users/${userId}/invite`]: [200, { message: 'De mail is verstuurd.' }],
      [`DELETE /api/team/users/${userId}/two-factor`]: [200, { ...userActive, two_factor_enabled: false }],
    })
    await expect(createUser({ name: 'Anna', email: 'anna@example.com', phone: null, role: 'installateur' }, client)).resolves.toEqual(userActive)
    await expect(updateUser(userId, { name: 'Anna', phone: null, role: 'installateur' }, client)).resolves.toEqual(userActive)
    await expect(disableUser(userId, client)).resolves.toMatchObject({ disabled: true })
    await expect(enableUser(userId, client)).resolves.toMatchObject({ disabled: false })
    await expect(inviteUser(userId, client)).resolves.toBe('De mail is verstuurd.')
    await expect(resetUserTwoFactor(userId, client)).resolves.toMatchObject({ two_factor_enabled: false })
  })

  it('passes field messages of a refused account on', async () => {
    const client = fakeApi({ 'POST /api/team/users': [422, { message: 'x', errors: { email: ['Dit e-mailadres is al in gebruik.'] } }] })
    const error: unknown = await createUser({ name: 'A', email: 'a@example.com', phone: null, role: 'x' }, client).catch((caught: unknown) => caught)
    expect(error).toBeInstanceOf(ApiValidationError)
    expect((error as ApiValidationError).fieldErrors.email).toEqual(['Dit e-mailadres is al in gebruik.'])
  })

  it('sets a password with the CSRF token fetched first when the cookie is missing', async () => {
    const calls: string[] = []
    let cookies = ''
    const answer = routeFetcher({ 'GET /sanctum/csrf-cookie': [204], 'POST /api/team/set-password': [200, { message: 'Je wachtwoord is ingesteld.' }] }, calls)
    const client = createApiClient({
      readCookies: () => cookies,
      fetcher: (input, init) => {
        if (input === '/sanctum/csrf-cookie') cookies = 'XSRF-TOKEN=fresh'
        return answer(input, init)
      },
    })
    const message = await setPassword({ token: 't', email: 'a@example.com', password: 'een lang wachtwoord', password_confirmation: 'een lang wachtwoord' }, client)
    expect(message).toBe('Je wachtwoord is ingesteld.')
    expect(calls).toEqual(['GET /sanctum/csrf-cookie', 'POST /api/team/set-password'])
  })
})
