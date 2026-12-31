import { ApiError } from '@/api/errors'

/** At most this often in a row for one request; the server names the seconds itself. */
const MAX_WAITS = 5

export const rest = (milliseconds: number): Promise<void> => new Promise((resolve) => setTimeout(resolve, milliseconds))

export interface PatientOptions {
  /** True ends the waiting: the refusal is then thrown. */
  stopped?: () => boolean
  /** Tells when the request waits because the server is asked too often. */
  onWaiting?: (waiting: boolean) => void
}

/** Runs a request; when the server says it is asked too often, waits as long as it says and tries again. */
export async function patiently<T>(request: () => Promise<T>, { stopped = () => false, onWaiting }: PatientOptions = {}): Promise<T> {
  for (let attempt = 0; ; attempt++) {
    try {
      return await request()
    } catch (caught) {
      if (!(caught instanceof ApiError) || caught.status !== 429 || attempt >= MAX_WAITS || stopped()) throw caught
      onWaiting?.(true)
      await rest((caught.retryAfter ?? 10) * 1000)
      onWaiting?.(false)
    }
  }
}
