import { describe, expect, it } from 'vitest'

import type { WorkOrderItem } from '@/api/workorders'

import { fitHours, layoutBlocks, minuteAt, movedStart, timeRange, toMinutes, toTime, weekNumber } from '../planningGrid'

function item(start: string | null, end: string | null, hours = 0): WorkOrderItem {
  return {
    id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', number: 'WO-1', status: 'gepland', status_label: 'Gepland', title: 'Aanleg', customer_name: null,
    address: null, customer_id: null, quote_id: null, quote_number: null, web_order_id: null, web_order_number: null, assignee_id: null, assignee_name: null, planned_date: '2026-12-14',
    start_time: start, end_time: end, days: 1, summary: '', progress: { steps: 0, done: 0, pct: 0, hours, actual_hours: 0, materials: 0, picked: 0 },
    logged: { minutes: 0, materials: 0 }, revision: 1, updated_at: null, deleted_at: null,
  }
}

describe('planning grid', () => {
  it('converts times and minutes', () => {
    expect(toMinutes('08:30')).toBe(510)
    expect(toMinutes('24:00')).toBeNull()
    expect(toMinutes(null)).toBeNull()
    expect(toTime(510)).toBe('08:30')
  })

  it('fits planned hours into work days of 8 hours, in quarters', () => {
    expect(fitHours('08:00', 6.5)).toEqual({ endTime: '14:30', days: 1 })
    expect(fitHours('08:00', 20)).toEqual({ endTime: '14:45', days: 3 })
    expect(fitHours('08:00', 0)).toBeNull()
  })

  it('widens the visible hours around work outside 07-18', () => {
    expect(timeRange([item('08:00', '12:00')])).toEqual({ start: 420, end: 1080 })
    expect(timeRange([item('05:30', '20:15')])).toEqual({ start: 300, end: 1260 })
  })

  it('moves a job of several days by the day it was picked up on', () => {
    // Thursday, Friday, Monday.
    const job = { planned_date: '2026-12-17', days: 3 }
    expect(movedStart(job, '2026-12-18', '2026-12-18')).toBe('2026-12-17')
    expect(movedStart(job, '2026-12-21', '2026-12-22')).toBe('2026-12-18')
    expect(movedStart(job, '2026-12-17', '2026-12-22')).toBe('2026-12-22')
    expect(movedStart(job, null, '2026-12-22')).toBe('2026-12-22')
    expect(movedStart({ planned_date: null, days: 1 }, null, '2026-12-22')).toBe('2026-12-22')
  })

  it('puts overlapping blocks side by side', () => {
    const blocks = layoutBlocks([item('08:00', '12:00'), item('10:00', '11:00'), item('13:00', '14:00')])
    expect(blocks.map((block) => [block.lane, block.lanes])).toEqual([[0, 2], [1, 2], [0, 1]])
  })

  it('draws a work order without an end time as long as the work on site with the travel', () => {
    const end = (hours: number, days: number, dayHours: number, start = '08:00') => layoutBlocks([{ ...item(start, null, hours), days, day_hours: dayHours }])[0]?.end
    expect(end(0.5, 1, 2)).toBe(toMinutes('10:00'))
    // Travel on top of a full day: longer than 8 hours, not split over a second day that is not planned.
    expect(end(8, 1, 9.5)).toBe(toMinutes('17:30'))
    expect(end(48, 3, 10)).toBe(toMinutes('18:00'))
    expect(end(8, 1, 9.5, '20:00')).toBe(toMinutes('23:59'))
    expect(end(0, 1, 0)).toBe(toMinutes('10:00'))
  })

  it('snaps a dropped time to quarters', () => {
    expect(minuteAt(0, 420)).toBe(420)
    expect(minuteAt(60, 420)).toBe(480)
    expect(minuteAt(13, 420)).toBe(435)
  })

  it('numbers the ISO week', () => {
    expect(weekNumber('2026-12-07')).toBe(50)
    expect(weekNumber('2026-01-01')).toBe(1)
  })
})
