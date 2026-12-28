/** The part of the old planner (`window.App`, src/planner/ui/app.js) that the steps for a visitor use (Melding: TAK-0550). */
import type { GardenArea } from './garden'

/** The finished plan in numbers, for the last step. */
export interface GuestPlan {
  /** Euros incl. btw, calculated by the planner core from the prices of the webshop; null without prices. */
  price: number | null
  /** Some parts have no price, so the total is too low. */
  partial: boolean
  /** Lines for the cart of the webshop; empty when nothing can be ordered. */
  order: { code: string; qty: number; unit: string }[]
  /** Visitors can submit their drawing for a quote. */
  quote: boolean
  heads: number
  pipeM: number
  zones: number
  /** Minutes of all zones together, per turn. */
  minutes: number
  rows: { code: string; name: string; qty: number; unit: string }[]
  flow: number
  pressure: number
  warnings: string[]
}

/** What the planner calls when something changes for the steps. */
export interface GuestSteps {
  /** Prices or settings arrived. */
  refresh: () => void
  /** The visitor started a new project. */
  restart: () => void
  /** The button back above the drawing. */
  back: () => void
  /** The visitor is done drawing and wants the plan. */
  finish: () => void
}

export interface PlannerApp {
  state: { areas: { type: string }[]; sprinklers: unknown[]; background: object | null; settings: { flow: number } }
  editor: { drawOn: (canvas: HTMLCanvasElement) => void; resize: () => void; fit: () => void }
  guest?: GuestSteps
  publicCatalog?: Promise<void>
  snapshot: () => string
  busy: (text: string | null) => void
  showStep: (index: number) => void
  newProject: () => Promise<void>
  loadBackground: (file: File, options: { concept: boolean }) => Promise<boolean | undefined>
  designGarden: (areas: GardenArea[], flow: number) => void
  setWater: (flow: number, keepHeads: boolean) => void
  guestPlan: () => GuestPlan
  openSubmit: () => void
}

interface PlannerWindow {
  App: PlannerApp
  Catalog: { areaTypes: Record<string, { fill: string; stroke: string } | undefined> }
}

const planner = (): PlannerWindow => window as unknown as PlannerWindow

/** The planner on this page. */
export const plannerApp = (): PlannerApp => planner().App

/** Colours of an area in the drawing, the same as in the planner itself. */
export function areaColours(type: string): { fill: string; stroke: string } {
  return planner().Catalog.areaTypes[type] ?? { fill: 'none', stroke: 'currentColor' }
}
