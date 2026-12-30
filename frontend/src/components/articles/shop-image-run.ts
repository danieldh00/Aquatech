import { downloadImage, fetchPendingThumbs, uploadSizes } from '@/api/articleMedia'
import { ApiError } from '@/api/errors'
import { shopImages } from '@/utils/resize-image'

/** How a run stands; `pending` is what is still to do. */
export interface ShopImageProgress { pending: number; made: number; failed: number }

/** `retry`: some requests got no good answer, so trying again later can help. */
export type ShopImageResult = 'stopped' | 'retry' | 'done'

export interface ShopImageRunOptions {
  /** Asked before every step: true ends the run. */
  stopped: () => boolean
  onProgress?: (progress: ShopImageProgress) => void
  /** Tells when the run waits because the server is asked too often. */
  onWaiting?: (waiting: boolean) => void
  /** Rest between two pictures in milliseconds, for a run behind the screens. */
  pause?: number
}

/** At most this often in a row for one request; the server names the seconds itself. */
const MAX_WAITS = 5

const rest = (milliseconds: number): Promise<void> => new Promise((resolve) => setTimeout(resolve, milliseconds))

/**
 * Makes the smaller versions for the webshop (cards and product page) of every picture that misses one, portion by
 * portion in the browser, because the server has no image library (ADR 0041). Running it again does only what is still
 * missing. An error in reading the list is thrown.
 */
export async function makeShopImages({ stopped, onProgress, onWaiting, pause = 0 }: ShopImageRunOptions): Promise<ShopImageResult> {
  let made = 0
  let failed = 0
  let unanswered = 0

  /** Runs a request; when the server says it is asked too often, waits as long as it says and tries again. */
  async function patiently<T>(request: () => Promise<T>): Promise<T> {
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

  async function makeOne(articleId: string): Promise<boolean> {
    try {
      const picture = await patiently(() => downloadImage(articleId))
      const sizes = await shopImages(picture.blob)
      if (sizes === null) return false
      await patiently(() => uploadSizes(articleId, sizes, picture.hash))
      return true
    } catch (caught) {
      // Refused by the server: the same picture gets the same answer. Anything else can go well later.
      if (!(caught instanceof ApiError) || caught.status !== 422) unanswered += 1
      return false
    }
  }

  for (let after: string | null = ''; after !== null;) {
    const from: string = after
    const part = await patiently(() => fetchPendingThumbs(from))
    // The list counts what the server still misses: what was made is gone from it, what failed is still in it.
    let pending = Math.max(0, part.pending - failed)
    onProgress?.({ pending, made, failed })
    for (const id of part.ids) {
      if (stopped()) return 'stopped'
      if (await makeOne(id)) made += 1
      else failed += 1
      pending = Math.max(0, pending - 1)
      onProgress?.({ pending, made, failed })
      if (pause > 0) await rest(pause)
    }
    after = part.next
  }
  return unanswered > 0 ? 'retry' : 'done'
}

/** The day of the last complete run in this browser. */
const DAY_KEY = 'aquatech_shop_images_day'
/** One picture per 3 seconds: well below the upload limit, so the user's own uploads always fit. */
const QUIET_PAUSE = 3000

/**
 * The same run behind the screens (Melding: TAK-0594), so nobody has to press a button after an update: in one tab at a
 * time, and once a day at most when it came to the end. A failure is silent; the next start of the app tries again.
 */
export async function makeShopImagesQuietly(stopped: () => boolean): Promise<void> {
  const today = new Date().toISOString().slice(0, 10)
  try {
    if (localStorage.getItem(DAY_KEY) === today) return
    await navigator.locks.request('aquatech-shop-images', { ifAvailable: true }, async (lock) => {
      if (lock !== null && await makeShopImages({ stopped, pause: QUIET_PAUSE }) === 'done') localStorage.setItem(DAY_KEY, today)
    })
  } catch {
    // No connection, no storage or no answer: nothing the user has to know.
  }
}
