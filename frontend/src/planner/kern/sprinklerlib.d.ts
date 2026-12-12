// Typen van de sproeierbibliotheek (sprinklerlib.js, ongewijzigd uit de oude planner). Alleen wat de SPA buiten de
// planner gebruikt (Beheer > Sproeiers); de planner zelf werkt met het venster-object.

/** Een behuizing zoals de bibliotheek hem na samenvoegen geeft. */
export interface LibraryBody {
  key: string
  name: string
  brand: string
  popup?: number | null
  mount: string
  regBar?: number | null
  code?: string
  source?: 'standaard' | 'eigen'
}

/** Een nozzle zoals de bibliotheek hem na samenvoegen geeft. */
export interface LibraryNozzle {
  key: string
  name: string
  brand: string
  group: string
  mount: string
  arcs: [number, number][]
  bar: number
  matched?: boolean
  perf: { bar: number; r: number; q: number }[]
  source?: 'standaard' | 'eigen'
}

/** Eigen regels van een organisatie, of een samengevoegde bibliotheek. */
export interface LibraryRows {
  bodies: LibraryBody[]
  nozzles: LibraryNozzle[]
}

/** De functies die window.SprinklerLib na install() heeft. */
export interface SprinklerLibApi {
  GROUPS: Record<string, string>
  MOUNTS: Record<string, string>
  /** Kolommen per Excel-blad: [kop, veld, breedte]. */
  SHEETS: Record<string, [string, string, number][]>
  UITLEG: string[]
  perfAt(nozzle: LibraryNozzle, bar?: number): { r: number; q: number; bar: number } | null
  radiusRange(nozzle: LibraryNozzle, bar?: number): { rMin: number; rMax: number } | null
  sanitize(raw: unknown): LibraryRows & { problems: string[] }
  merge(own: LibraryRows | null): LibraryRows
  toSheets(library: LibraryRows): Record<string, Record<string, unknown>[]>
  fromSheets(sheets: Record<string, unknown[][]>): unknown
}

/** Zet een nieuwe kopie van de bibliotheek op het meegegeven object (window.SprinklerLib). */
export function install(window: object & { SprinklerLib?: SprinklerLibApi }): void
