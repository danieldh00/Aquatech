import type { OrderLine, OrderStatus } from '@/api/purchasing'
import { formatCents } from '@/utils/money'

/** Small display helpers shared by the Inkoop screens. */

/** Pill tone per status of a purchase order; the text always says the status too. */
export function statusTone(status: OrderStatus): 'neutral' | 'success' | 'warning' | 'danger' | 'info' {
  switch (status) {
    case 'concept':
      return 'neutral'
    case 'besteld':
      return 'info'
    case 'deels_ontvangen':
      return 'warning'
    case 'ontvangen':
      return 'success'
    case 'geannuleerd':
      return 'danger'
  }
}

/** The note under a line ordered at a backup supplier: who is preferred and what it costs extra (from the API). */
export function backupText(backup: OrderLine['backup'], withLineTotal = true): string {
  if (backup === null) return ''
  let text = `Backup-leverancier: voorkeur ${backup.preferred_supplier_name}`
  if (backup.extra_per_unit_cents !== null) text += `, meerprijs ${formatCents(backup.extra_per_unit_cents)} per eenheid`
  if (withLineTotal && backup.extra_cents !== null) text += ` (${formatCents(backup.extra_cents)} op deze regel)`
  return `${text}.`
}

/** What a button of an order does after a second click. */
export type OrderAction = 'delete' | 'cancel' | 'close' | 'delivered'
