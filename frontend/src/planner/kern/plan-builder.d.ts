// Typen van de plannerkern (plan-builder.js, ADR 0075). De kern zelf is JavaScript dat ongewijzigd uit de oude planner
// komt; deze gevel geeft de rest van de SPA vaste typen.

/** Een hoekpunt in meters (x naar rechts, y naar beneden). */
export interface Point {
  x: number
  y: number
}

/** Invoer zoals de AI-koppeling hem geeft (plan_maken). */
export interface PlanInput {
  naam?: string
  klantNaam?: string
  adres?: string
  vlakken: { soort: string; naam?: string; punten: Point[] }[]
  elementen?: { soort: string; x: number; y: number }[]
  druk?: number
  debiet?: number
  sproeiertype?: string
  methodes?: Record<string, string>
}

/** Assortiment, prijzen en eigen sproeiers van de organisatie. */
export interface TenantData {
  catalog?: { articles: Record<string, { name: string; price: number; inStock: boolean }>; assortment: string[] } | null
  library?: { bodies: unknown[]; nozzles: unknown[] } | null
}

/** Regel van de stuklijst in het verslag. */
export interface ReportRow {
  code: string
  naam: string
  aantal: number
  eenheid: string
  prijsExclBtw: number
  totaalExclBtw: number
}

/** Het verslag van een plan. */
export interface PlanReport {
  vlakken: { naam: string; soort: string; oppervlakM2: number; methode?: string | null }[]
  sproeiers: { totaal: number; perType: Record<string, number>; perGazon?: { area: string; type: string }[] }
  zones: { naam: string; debietLiterPerUur: number; ok: boolean }[]
  stuklijst: ReportRow[]
  totaalMateriaalExclBtw: number
  aandachtspunten: string[]
  aannames?: string[]
  naam?: string
}

/** De tekening zoals de planner hem bewaart. */
export type PlanState = Record<string, unknown> & { areas: unknown[]; elements: unknown[]; sprinklers: unknown[]; zones: unknown[] }

export const AREA_TYPES: readonly string[]
export const LIMITS: Readonly<Record<string, number>>
export function loadLab(tenantData?: TenantData): Record<string, unknown>
export function buildPlan(input: PlanInput, tenantData?: TenantData): { problems?: string[]; state?: PlanState; report?: PlanReport }
export function summarizePlan(planData: Record<string, unknown>, tenantData?: TenantData): PlanReport
export function sanitizeLibrary(raw: unknown): { own: { bodies: Record<string, unknown>[]; nozzles: Record<string, unknown>[] }; counts: { bodies: number; nozzles: number; own: number }; problems: string[] }
