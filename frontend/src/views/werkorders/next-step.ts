import type { WorkOrder } from '@/api/workorders'
import { numberToInput } from '@/utils/money'

/** The part of the screen the button of the next step opens; `gereed` changes the status instead. */
export interface NextStep {
  text: string
  button: string
  target: 'uitvoerder' | 'datum' | 'werkstappen' | 'meerwerk' | 'oplevering' | 'gereed' | 'nacalculatie' | 'facturen'
}

export interface NextStepRights {
  edit: boolean
  plan: boolean
  cost: boolean
  invoice: boolean
}

type Facts = Pick<WorkOrder, 'status' | 'assignee_id' | 'crew' | 'planned_date' | 'quote_id' | 'costing_final' | 'invoices'> & { data: Pick<WorkOrder['data'], 'steps' | 'report'> }

/** What the office has to check on an invoice because of hours, material or Meerwerk booked after it was made. */
export function bookedLater(invoice: NonNullable<WorkOrder['invoices']>[number]): string[] {
  const later = invoice.later ?? null
  if (later === null) return []
  const booked = [
    ...(later.hours_hundredths > 0 ? [`${numberToInput(later.hours_hundredths)} uur`] : []),
    ...(later.materials > 0 ? [`${String(later.materials)} ${later.materials === 1 ? 'materiaalregel' : 'materiaalregels'}`] : []),
  ]
  return [
    ...(booked.length > 0 ? [`Na dit concept is nog geboekt of gewijzigd: ${booked.join(' en ')}. Verwijder het concept en maak de factuur opnieuw om dat mee te nemen.`] : []),
    ...(later.extra_hours_hundredths > 0
      ? [`Na ${invoice.number === null ? 'dit concept' : `factuur ${invoice.number}`} is ${numberToInput(later.extra_hours_hundredths)} uur meerwerk toegevoegd. Controleer of die uren niet al bij de geboekte uren op de factuur staan.`]
      : []),
  ]
}

/**
 * What has to happen next on a work order (Melding: TAK-0472): the first step that is open and that this user may do; null when
 * nothing is left or the work order is cancelled. `extrasWaiting` counts the Meerwerk this user can judge.
 */
export function nextStep(order: Facts, rights: NextStepRights, extrasWaiting: number, today: string): NextStep | null {
  if (order.status === 'geannuleerd') return null
  const done = order.status === 'gereed'
  const steps = order.data.steps
  const ready = steps.filter((step) => step.done).length

  // Planning and doing the work are over once it is Gereed.
  if (!done) {
    if (rights.edit && rights.plan && order.assignee_id === null && (order.crew ?? '').trim() === '') {
      return { text: 'Kies wie dit werk uitvoert', button: 'Uitvoerder kiezen', target: 'uitvoerder' }
    }
    if (rights.edit && rights.plan && order.planned_date === null) return { text: 'Kies wanneer dit werk gebeurt', button: 'Datum kiezen', target: 'datum' }
    if (rights.edit && ready < steps.length) {
      return { text: `Werk de stappen af: ${String(ready)} van ${String(steps.length)} klaar`, button: 'Werkstappen openen', target: 'werkstappen' }
    }
  }
  if (extrasWaiting > 0) return { text: 'Beoordeel het meerwerk van de installateur', button: 'Meerwerk openen', target: 'meerwerk' }
  if (!done) {
    // Without steps nothing says that the work is done, so a job without a date or still to come has no next step.
    if (!rights.edit || (steps.length === 0 && (order.planned_date === null || order.planned_date > today))) return null
    // Older work orders have an empty text instead of null.
    return !order.data.report.completed_on
      ? { text: 'Vul de oplevering in', button: 'Oplevering openen', target: 'oplevering' }
      : { text: 'Het werk is opgeleverd: zet de werkorder op Gereed', button: 'Op Gereed zetten', target: 'gereed' }
  }
  if (rights.cost && !order.costing_final) return { text: 'Maak de nacalculatie definitief', button: 'Nacalculatie openen', target: 'nacalculatie' }
  if (rights.invoice && order.invoices !== null) {
    // A credit note stands in the list next to the invoice it credits; neither counts.
    const invoices = order.invoices.filter((invoice) => !invoice.credited && invoice.kind !== 'credit')
    // An invoice made on the quote is not in this list, so with a quote an empty list does not say that it is missing.
    if (order.quote_id !== null && order.invoices.length === 0) return null
    if (invoices.length === 0) return { text: 'Maak de factuur', button: 'Facturen openen', target: 'facturen' }
    if (invoices.some((invoice) => invoice.number === null && bookedLater(invoice).length > 0)) return { text: 'Na de conceptfactuur is nog geboekt: controleer het concept', button: 'Facturen openen', target: 'facturen' }
    if (invoices.some((invoice) => invoice.number === null)) return { text: 'Controleer en verstuur de conceptfactuur', button: 'Facturen openen', target: 'facturen' }
  }
  return null
}
