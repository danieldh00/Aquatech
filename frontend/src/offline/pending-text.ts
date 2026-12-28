import { formatHundredths, formatMinutes, workOrderDate } from '@/api/workorders'

import type { QueuedWork } from './orderpick-offline'
import type { QueuedBooking } from './werkorders-offline'

/** One line describing a booking that is still on this device. */
export function describeBooking(booking: QueuedBooking): string {
  if (booking.kind === 'hours') {
    const time = booking.input.start_time && booking.input.end_time ? `${booking.input.start_time}-${booking.input.end_time}` : formatMinutes(booking.input.minutes ?? 0)
    return `Uren ${workOrderDate(booking.input.work_date)} · ${time}`
  }
  return `Materiaal ${workOrderDate(booking.input.used_on)} · ${formatHundredths(booking.input.quantity_hundredths)} × ${booking.input.code || booking.input.description || ''}`
}

/** One line describing a pick or a count that is still on this device. */
export function describeWork(work: QueuedWork): string {
  return work.kind === 'pick' ? `Gepickt: ${work.orderNumber}` : `Geteld: ${work.lineName} (${work.quantity})`
}
