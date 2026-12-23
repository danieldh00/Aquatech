import { describe, expect, it } from 'vitest'

import { asksMuchUpFront, freeEvents, newRow, planForm, planProblem, planToSend, rowForm, trimEvents } from '../payment-rows'

const row = (pct_bp: number, moment = 'oplevering', extra = {}) => rowForm({ pct_bp, moment, due_on: null, description: null, events: [], ...extra })

describe('payment-rows', () => {
  it('adds up to exactly 100%, also with hundredths', () => {
    expect(planProblem([row(3333), row(3333), row(3334)])).toBeNull()
    expect(planProblem([row(3333), row(3333), row(3333)])).toContain('99,99%')
    expect(planProblem([row(10000), row(0)])).toContain('boven 0')
    expect(planProblem([row(10000, 'start', { events: [{ type: 'reminder', days: 0 }] })])).toContain('1 tot en met 90')
  })

  it('gives a new row what is left', () => {
    expect(newRow([row(4000), row(2500)]).percentage).toBe('35')
    expect(newRow([row(10000)]).percentage).toBe('0')
  })

  it('warns above half at the acceptance, not at half', () => {
    expect(asksMuchUpFront([row(5000, 'akkoord'), row(5000)])).toBe(false)
    expect(asksMuchUpFront([row(5001, 'akkoord'), row(4999)])).toBe(true)
  })

  it('offers and keeps only the events a moment has', () => {
    const accepted = row(10000, 'akkoord', { events: [{ type: 'mail', days: 0 }] })
    expect(freeEvents(accepted, false)).toEqual(['reminder'])
    accepted.moment = 'oplevering'
    trimEvents(accepted, false)
    expect(accepted.events).toEqual([])
    expect(freeEvents(row(10000, 'pomp'), true)).toEqual(['mail', 'reminder'])
  })

  it('sends the date only for a date moment, and ids only for an accepted quote', () => {
    const id = '0193a1c2-7d4e-7f00-8a00-0000000b0101'
    const plan = planForm({ schedule: 'A', method: 'online', rows: [{ id, pct_bp: 10000, moment: 'start', due_on: '2027-01-01', description: ' ', events: [{ type: 'notice', days: 3 }] }] })
    const sent = { pct_bp: 10000, moment: 'start', due_on: null, description: null, events: [{ type: 'notice', days: 3 }] }
    expect(planToSend(plan)).toEqual({ schedule: 'A', method: 'online', rows: [sent] })
    expect(planToSend(plan, true)?.rows).toEqual([{ id, ...sent }])
    expect(planToSend(null)).toBeNull()
  })
})
