/**
 * Time arithmetic of the planning agenda (ADR 0081): times as minutes, the visible hours, the length of a block, side
 * by side lanes for overlapping work orders and the dropped time from a pointer position. No DOM, so it is testable.
 */
import { workDays, type WorkOrderItem } from '@/api/workorders'

/** Pixels per hour in the time grid. */
export const HOUR_PX = 56
/** A dropped work order snaps to quarters of an hour. */
export const SNAP_MINUTES = 15
/** A block without an end time is drawn this long (minutes). */
const DEFAULT_LENGTH = 120
const WORKDAY_HOURS = 8
const MAX_DAYS = 20
const DAY_MINUTES = 24 * 60

/** "08:30" as minutes after midnight; null for an empty or invalid time. */
export function toMinutes(time: string | null | undefined): number | null {
  const match = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(time ?? '')
  return match ? Number(match[1]) * 60 + Number(match[2]) : null
}

/** Minutes after midnight as "08:30". */
export function toTime(minutes: number): string {
  const clamped = Math.max(0, Math.min(DAY_MINUTES - 1, minutes))
  return `${String(Math.floor(clamped / 60)).padStart(2, '0')}:${String(clamped % 60).padStart(2, '0')}`
}

/** The end time and number of work days for planned hours from a start time (8 hours a day, rounded to quarters). */
export function fitHours(startTime: string | null, hours: number): { endTime: string; days: number } | null {
  const start = toMinutes(startTime)
  if (start === null || !(hours > 0)) return null
  const days = Math.min(MAX_DAYS, Math.max(1, Math.ceil(hours / WORKDAY_HOURS - 1e-9)))
  const perDay = Math.max(15, Math.round(((hours / days) * 60) / 15) * 15)
  return { endTime: toTime(start + perDay), days }
}

/** Length of a block in minutes: end minus start, else the hours of one working day with the travel, else two hours. */
export function lengthOf(workOrder: WorkOrderItem, start: number): number {
  const end = toMinutes(workOrder.end_time)
  if (end !== null && end > start) return end - start
  if (workOrder.day_hours !== undefined) {
    if (workOrder.day_hours <= 0) return DEFAULT_LENGTH
    const length = Math.max(SNAP_MINUTES, Math.round((workOrder.day_hours * 60) / SNAP_MINUTES) * SNAP_MINUTES)
    return Math.min(length, DAY_MINUTES - 1 - start)
  }
  // A copy on the device from before `day_hours`.
  const fit = fitHours(workOrder.start_time, workOrder.progress.hours)
  const fitEnd = fit === null ? null : toMinutes(fit.endTime)
  return fitEnd === null ? DEFAULT_LENGTH : fitEnd - start
}

export interface HourRange {
  start: number
  end: number
}

/**
 * The new start of a job that was picked up on one of its days and dropped on another: that day moves to `target` and the
 * rest of the job along with it. Dropped on the same day the start stays.
 */
export function movedStart(workOrder: Pick<WorkOrderItem, 'planned_date' | 'days'>, grabbed: string | null, target: string): string {
  if (workOrder.planned_date === null || grabbed === null) return target
  if (grabbed === target) return workOrder.planned_date
  const start = new Date(`${target}T00:00:00Z`)
  for (let left = workDays(workOrder.planned_date, workOrder.days).indexOf(grabbed); left > 0;) {
    start.setUTCDate(start.getUTCDate() - 1)
    if (start.getUTCDay() !== 0 && start.getUTCDay() !== 6) left--
  }
  return start.toISOString().slice(0, 10)
}

/** The hours in view: 07-18 by default, wider when work falls outside it. */
export function timeRange(workOrders: readonly WorkOrderItem[]): HourRange {
  let start = 7 * 60
  let end = 18 * 60
  for (const workOrder of workOrders) {
    const itemStart = toMinutes(workOrder.start_time)
    if (itemStart === null) continue
    const itemEnd = itemStart + lengthOf(workOrder, itemStart)
    start = Math.min(start, Math.floor(itemStart / 60) * 60)
    end = Math.max(end, Math.min(DAY_MINUTES, Math.ceil(itemEnd / 60) * 60))
  }
  return { start, end }
}

export interface PlacedBlock {
  workOrder: WorkOrderItem
  start: number
  end: number
  lane: number
  lanes: number
}

/** Overlapping work orders side by side: every group of overlap gets its own number of lanes. */
export function layoutBlocks(workOrders: readonly WorkOrderItem[]): PlacedBlock[] {
  const events: PlacedBlock[] = []
  for (const workOrder of workOrders) {
    const start = toMinutes(workOrder.start_time)
    if (start !== null) events.push({ workOrder, start, end: start + lengthOf(workOrder, start), lane: 0, lanes: 1 })
  }
  events.sort((left, right) => left.start - right.start || left.end - right.end)
  let group: PlacedBlock[] = []
  let groupEnd = -1
  const laneEnds: number[] = []
  const close = (): void => {
    const count = Math.max(1, ...group.map((event) => event.lane + 1))
    for (const event of group) event.lanes = count
    group = []
    laneEnds.length = 0
  }
  for (const event of events) {
    if (event.start >= groupEnd && group.length > 0) close()
    let lane = laneEnds.findIndex((laneEnd) => laneEnd <= event.start)
    if (lane < 0) {
      lane = laneEnds.length
      laneEnds.push(event.end)
    } else {
      laneEnds[lane] = event.end
    }
    event.lane = lane
    group.push(event)
    groupEnd = Math.max(groupEnd, event.end)
  }
  if (group.length > 0) close()
  return events
}

/** The time under the pointer in a column: offset in pixels from its top, snapped to quarters. */
export function minuteAt(offsetPx: number, rangeStart: number): number {
  const minute = rangeStart + Math.round(((offsetPx / HOUR_PX) * 60) / SNAP_MINUTES) * SNAP_MINUTES
  return Math.max(0, Math.min(DAY_MINUTES - SNAP_MINUTES, minute))
}

/** Pixels from the top of the grid for a time. */
export function toPixels(minutes: number, rangeStart: number): number {
  return ((minutes - rangeStart) / 60) * HOUR_PX
}

/** ISO week number (the week of the Thursday). */
export function weekNumber(date: string): number {
  const day = new Date(`${date}T12:00:00Z`)
  const weekday = (day.getUTCDay() + 6) % 7
  day.setUTCDate(day.getUTCDate() - weekday + 3)
  const firstThursday = new Date(Date.UTC(day.getUTCFullYear(), 0, 4))
  return 1 + Math.round(((day.getTime() - firstThursday.getTime()) / 864e5 - 3 + ((firstThursday.getUTCDay() + 6) % 7)) / 7)
}
