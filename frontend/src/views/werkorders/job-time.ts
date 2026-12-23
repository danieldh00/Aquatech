import type { PlannedMaterial, WorkOrder } from '@/api/workorders'
import { formatQuantity } from '@/utils/quantity'

/** The hours of a job: expected, in the workshop, on site, travel and what the planning reserves (Melding: TAK-0411, TAK-0417). */
export interface JobTime {
  expected: number
  workshop: number
  onsite: number
  travel: number
  total: number
  installers: number
  /** More time in the workshop than expected in all: a warning, never a refusal. */
  over: boolean
}

/**
 * The same rules as `InstallationWork::dayHours` on the server, here for the whole job, so the screen follows what is typed: the installers of the
 * quote share the hours on site and travel together, there and back on every working day.
 */
export function jobTime(data: Pick<WorkOrder['data'], 'steps' | 'travel' | 'workshop_hours'>, days: number): JobTime {
  const expected = data.steps.reduce((sum, step) => sum + step.hours, 0)
  const workshop = data.workshop_hours ?? 0
  const onsite = Math.max(0, expected - workshop)
  const installers = data.travel?.installers ?? 1
  // Without work on site nobody drives there.
  const travel = onsite > 0 ? (Math.max(1, days) * (data.travel?.minutes_hundredths ?? 0)) / 6000 : 0
  // The hours of the steps are a sum of decimals: 0,1 + 0,2 is a little more than 0,3.
  return { expected, workshop, onsite, travel, total: onsite / installers + travel, installers, over: workshop - expected > 0.001 }
}

/** Hours to read: "3,0" or "2,25". */
export function hoursLabel(hours: number): string {
  return hours.toLocaleString('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 2 })
}

/** "40 × Sproeier" for pieces, "12 m Leiding" for another unit. */
export function preparedLine(line: Pick<PlannedMaterial, 'quantity_hundredths' | 'unit' | 'description'>): string {
  const pieces = /^(st|stuks?|)$/i.test(line.unit.trim())
  return `${formatQuantity(String(line.quantity_hundredths / 100))} ${pieces ? '×' : line.unit} ${line.description}`
}
