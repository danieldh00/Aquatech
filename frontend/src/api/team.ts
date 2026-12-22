import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { record } from './record'

/**
 * Client for staff accounts, roles and rights (ADR 0020), under /api/team. Every route needs the right `beheer`,
 * except `set-password`: that one is public, the one-time token from the invitation mail is the proof.
 */

export const rightSchema = z.object({
  key: z.string().check(z.minLength(1)),
  label: z.string(),
  description: z.string(),
  /** Kinds of role (medewerker, klant) that may get this right; empty for a locked right. */
  kinds: z.array(z.string()),
  /** Fixed: only the locked role beheerder has it, it cannot be switched on or off. */
  locked: z.boolean(),
  /** Rights this one only works with; the server adds them itself. */
  needs: z.array(z.string()),
  /** niveau (level of a domain), actie (extra action), gegevens (sensitive data), mobiel, klant or beheer. */
  type: z.string(),
  /** The domain of a level, an extra action or a mobile right. */
  domain: z.nullable(z.string()),
})
export type Right = z.infer<typeof rightSchema>

const rightsCatalogueSchema = z.object({
  data: z.array(rightSchema),
  /** Kind key to Dutch label, e.g. `{ medewerker: 'Medewerker', klant: 'Klant' }`. */
  kinds: record(z.string()),
  /** Heading per group of domains, in display order. */
  groups: record(z.string()),
  /** Level key to Dutch label, from low to high. */
  levels: record(z.string()),
  domains: z.array(z.object({ key: z.string(), group: z.string(), label: z.string(), description: z.string() })),
  /** Starting points for a new role ("Begin vanaf sjabloon"). */
  templates: z.array(z.object({ key: z.string(), label: z.string(), rights: z.array(z.string()) })),
})
export type RightsCatalogue = z.infer<typeof rightsCatalogueSchema>

export const roleSchema = z.object({
  id: z.guid(),
  key: z.string(),
  name: z.string(),
  description: z.nullable(z.string()),
  kind: z.string(),
  rights: z.array(z.string()),
  locked: z.boolean(),
  is_default: z.boolean(),
  users_count: z.int().check(z.nonnegative()),
})
export type Role = z.infer<typeof roleSchema>

const rolesSchema = z.object({ data: z.array(roleSchema) })

export const teamUserSchema = z.object({
  id: z.guid(),
  name: z.string(),
  email: z.string(),
  phone: z.nullable(z.string()),
  role: z.nullable(z.object({ key: z.string(), name: z.string() })),
  /** How this person differs from the role (ADR 0171). */
  rights_added: z.array(z.string()),
  rights_removed: z.array(z.string()),
  disabled: z.boolean(),
  disabled_at: z.nullable(z.string()),
  /** True until the user has chosen a password with the link from the invitation. */
  invite_pending: z.boolean(),
  two_factor_enabled: z.boolean(),
})
export type TeamUser = z.infer<typeof teamUserSchema>

const userPageSchema = z.object({
  data: z.array(teamUserSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type UserPage = z.infer<typeof userPageSchema>

const messageSchema = z.object({ message: z.string() })

/** Status filter of the staff list; empty = everyone. */
export type UserStatusFilter = '' | 'actief' | 'uitgeschakeld'

export interface UserQuery {
  search?: string
  role?: string
  status?: UserStatusFilter
  page?: number
  perPage?: number
}

/** Default page size of the staff list in the SPA (the pager offers 25, 50 and 100). */
export const USERS_PER_PAGE = 25

/** The query string of the staff list: only the filters that are set, so equal queries give equal paths. */
export function usersPath(query: UserQuery = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  if (query.role !== undefined && query.role !== '') params.set('role', query.role)
  if (query.status !== undefined && query.status !== '') params.set('status', query.status)
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? USERS_PER_PAGE))
  return `/api/team/users?${params.toString()}`
}

export function fetchRights(client: ApiClient = api): Promise<RightsCatalogue> {
  return client.request('/api/team/rights', { schema: rightsCatalogueSchema })
}

export async function fetchRoles(client: ApiClient = api): Promise<Role[]> {
  return (await client.request('/api/team/roles', { schema: rolesSchema })).data
}

export interface NewRole {
  name: string
  description: string | null
  kind: string
  rights: string[]
}

export function createRole(input: NewRole, client: ApiClient = api): Promise<Role> {
  return client.request('/api/team/roles', { method: 'POST', body: input, schema: roleSchema })
}

/** Name, description and rights; key and kind of a role never change. */
export function updateRole(id: string, input: Omit<NewRole, 'kind'>, client: ApiClient = api): Promise<Role> {
  return client.request(`/api/team/roles/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: roleSchema })
}

export function deleteRole(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/team/roles/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export function fetchUsers(query: UserQuery = {}, client: ApiClient = api): Promise<UserPage> {
  return client.request(usersPath(query), { schema: userPageSchema })
}

export interface UserInput {
  name: string
  phone: string | null
  /** Role key. */
  role: string
}

/** Adds a staff account; the server mails the user a link to choose a password. */
export function createUser(input: UserInput & { email: string }, client: ApiClient = api): Promise<TeamUser> {
  return client.request('/api/team/users', { method: 'POST', body: input, schema: teamUserSchema })
}

/**
 * Name, phone, role and everything this person may do (without `rights` the differences from the role stay). The e-mail
 * address is the sign-in name and stays.
 */
export function updateUser(id: string, input: UserInput & { rights?: string[] }, client: ApiClient = api): Promise<TeamUser> {
  return client.request(`/api/team/users/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: teamUserSchema })
}

export function disableUser(id: string, client: ApiClient = api): Promise<TeamUser> {
  return client.request(`/api/team/users/${encodeURIComponent(id)}/disable`, { method: 'POST', schema: teamUserSchema })
}

export function enableUser(id: string, client: ApiClient = api): Promise<TeamUser> {
  return client.request(`/api/team/users/${encodeURIComponent(id)}/enable`, { method: 'POST', schema: teamUserSchema })
}

/** Sends the set-password mail again. Returns the server's Dutch confirmation. */
export async function inviteUser(id: string, client: ApiClient = api): Promise<string> {
  return (await client.request(`/api/team/users/${encodeURIComponent(id)}/invite`, { method: 'POST', schema: messageSchema })).message
}

/** Mails a colleague the address of the mobile app with the steps to put it on the home screen (Melding: TAK-0036). */
export async function inviteToApp(id: string, client: ApiClient = api): Promise<string> {
  return (await client.request(`/api/team/users/${encodeURIComponent(id)}/app-invite`, { method: 'POST', schema: messageSchema })).message
}

/** Signs a user out on every device; the account stays enabled. Returns how many sessions ended. */
export async function logoutUser(id: string, client: ApiClient = api): Promise<number> {
  const result = await client.request(`/api/team/users/${encodeURIComponent(id)}/logout`, { method: 'POST', schema: z.object({ ended_sessions: z.number() }) })
  return result.ended_sessions
}

/** Deletes an account for good; the administrator's own password confirms it. */
export function deleteUser(id: string, password: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/team/users/${encodeURIComponent(id)}`, { method: 'DELETE', body: { password } })
}

/** Removes the 2FA of another user (lost authenticator); that user's sessions end. */
export function resetUserTwoFactor(id: string, client: ApiClient = api): Promise<TeamUser> {
  return client.request(`/api/team/users/${encodeURIComponent(id)}/two-factor`, { method: 'DELETE', schema: teamUserSchema })
}

export interface SetPasswordInput {
  token: string
  email: string
  password: string
  password_confirmation: string
}

/** Public: chooses the first password with the token from the invitation. Returns the server's Dutch confirmation. */
export async function setPassword(input: SetPasswordInput, client: ApiClient = api): Promise<string> {
  return (await client.request('/api/team/set-password', { method: 'POST', body: input, schema: messageSchema })).message
}

/** First data of the Gebruikers screen: the first page without filters, the roles and the rights for the page of a person. */
export const usersPreload = preloaded(() => Promise.all([fetchUsers(), fetchRoles(), fetchRights()]))

/** First data of the Rollen screen: the roles and the catalogue of rights. */
export const rolesPreload = preloaded(() => Promise.all([fetchRoles(), fetchRights()]))
