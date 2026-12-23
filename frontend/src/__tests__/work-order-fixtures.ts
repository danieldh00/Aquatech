import { owner } from './fake-api'

export const WORK_ORDER_ID = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const HOUR_ID = '0193a1c2-7d4e-7f00-8a00-0000000b0101'

/** A line of the list of work orders, as the planning gets it. */
export function workOrderItem(extra: Record<string, unknown> = {}) {
  return {
    id: WORK_ORDER_ID, number: 'WO-2026-0001', status: 'gepland', status_label: 'Gepland', title: 'Aanleg achtertuin', customer_name: 'Jan Tuin', address: 'Dorpsstraat 1, Nunspeet',
    customer_id: null, quote_id: null, quote_number: null, assignee_id: null, assignee_name: null, planned_date: '2026-12-14', start_time: '08:00', end_time: '12:00', days: 1, summary: '',
    progress: { steps: 1, done: 0, pct: 0, hours: 4, actual_hours: 0, materials: 0, picked: 0 }, logged: { minutes: 0, materials: 0 }, revision: 3, updated_at: '2026-12-12T09:00:00Z', deleted_at: null,
    ...extra,
  }
}

/** A whole work order with one step, one planned material and one booked hours line. */
export function workOrderDetail(extra: Record<string, unknown> = {}) {
  return {
    ...workOrderItem(), owner_id: null, plan_id: null, plan_title: null, customer: { name: 'Jan Tuin', address: 'Dorpsstraat 1, Nunspeet', phone: null },
    crew: null, instructions: 'Eerst de sleuven.', site_notes: null, internal_note: null,
    data: {
      steps: [{ id: 's1', phase: 'uitvoering', title: 'Sleuven graven', details: '', hours: 4, actual_hours: null, done: false }],
      materials: [{ id: 'm1', article_id: null, code: 'KBI.20.12', description: 'Koppeling', quantity_hundredths: 400, unit: 'st', picked: false }],
      report: { notes: '', completed_on: null, signed_by: '' },
    },
    locked: false, work_days: ['2026-12-14'],
    hours: [{ id: HOUR_ID, user_id: owner.id, user_name: 'Eigenaar', work_date: '2026-12-12', start_time: '08:00', end_time: '09:30', break_minutes: 0, minutes: 90, kind: 'werk', step_id: '', note: '', editable: true }],
    materials: [], invoices: [], created_at: '2026-12-10T09:00:00Z',
    ...extra,
  }
}
