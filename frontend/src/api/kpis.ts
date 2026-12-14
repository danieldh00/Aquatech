import * as z from 'zod/mini'

import { preloaded } from '@/preload'
import { formatCents } from '@/utils/money'

import { api, type ApiClient } from './http'
import { record } from './record'

/**
 * KPIs on the dashboard of administrators (ADR 0119): the tiles (`/api/kpis`) and the choice of which KPIs show, in
 * which order and over which period (`/api/admin/dashboard-kpis`, Beheer). Amounts travel as whole cents.
 */

const tileSchema = z.object({
  key: z.string(),
  title: z.string(),
  value: z.int(),
  unit: z.enum(['cents', 'count', 'percent']),
  detail: z.string(),
  /** Screen of the SPA the tile links to. */
  route: z.string(),
  /** Only for a KPI that follows the chosen period. */
  period: z.optional(z.string()),
})
export type KpiTile = z.infer<typeof tileSchema>

const itemSchema = z.object({
  key: z.string(),
  title: z.string(),
  description: z.string(),
  enabled: z.boolean(),
  /** False while the module of the KPI is off. */
  available: z.boolean(),
  periodic: z.boolean(),
})
export type KpiItem = z.infer<typeof itemSchema>

const settingsSchema = z.object({
  items: z.array(itemSchema),
  period: z.string(),
  periods: record(z.string()),
})
export type KpiSettings = z.infer<typeof settingsSchema>

/** The choice as the server wants it: the KPIs in order with on/off, and the period. */
export interface KpiChoice {
  items: { key: string; enabled: boolean }[]
  period: string
}

export async function fetchKpis(client: ApiClient = api): Promise<KpiTile[]> {
  return (await client.request('/api/kpis', { schema: z.object({ kpis: z.array(tileSchema) }) })).kpis
}

export function fetchKpiSettings(client: ApiClient = api): Promise<KpiSettings> {
  return client.request('/api/admin/dashboard-kpis', { schema: settingsSchema })
}

export function saveKpiSettings(choice: KpiChoice, client: ApiClient = api): Promise<KpiSettings> {
  return client.request('/api/admin/dashboard-kpis', { method: 'PUT', body: choice, schema: settingsSchema })
}

export const kpiSettingsPreload = preloaded(() => fetchKpiSettings())

/** The value of a tile as shown: euros for an amount, a percentage (value in basis points) or the plain number for a count. */
export function kpiValue(tile: KpiTile): string {
  if (tile.unit === 'percent') return `${(tile.value / 100).toLocaleString('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} %`
  return tile.unit === 'cents' ? formatCents(tile.value) : String(tile.value)
}
