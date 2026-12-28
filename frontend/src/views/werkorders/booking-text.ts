import { formatHundredths, formatMinutes, workOrderDate } from '@/api/workorders'
import type { QueuedBooking } from '@/offline/werkorders-offline'

/** One line describing a booking that is still on this device. */
export function describeBooking(booking: QueuedBooking): string {
  if (booking.kind === 'hours') {
    const time = booking.input.start_time && booking.input.end_time ? `${booking.input.start_time}-${booking.input.end_time}` : formatMinutes(booking.input.minutes ?? 0)
    return `Uren ${workOrderDate(booking.input.work_date)} · ${time}`
  }
  return `Materiaal ${workOrderDate(booking.input.used_on)} · ${formatHundredths(booking.input.quantity_hundredths)} × ${booking.input.code || booking.input.description || ''}`
}
