import { nextTick, onBeforeUnmount, ref, type Ref } from 'vue'

/**
 * Reads barcodes and QR codes with the camera (hand scanners keep working through the text field). Browsers with the
 * Barcode Detection API (Chrome on Android) read natively; iOS Safari has none, so there the same API comes from a
 * WebAssembly decoder that is loaded only when the camera is switched on (Melding: TAK-0342). `onCode` gets every new
 * code once; the same code is only repeated after it was really gone: a single missed frame is no new scan.
 */

interface DetectedBarcode {
  rawValue: string
}
interface BarcodeDetectorLike {
  detect(source: HTMLVideoElement): Promise<DetectedBarcode[]>
}
type BarcodeDetectorConstructor = new (options?: { formats?: string[] }) => BarcodeDetectorLike

/** Every format a label or product can carry: the old 1D stickers and the QR codes of the new labels. */
const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'qr_code']

/** How long a code must be out of view before the same code counts as a new scan. */
const GONE_AFTER_MS = 1500

/** The browser's own detector, or the WebAssembly one (own file, no CDN: the CSP only allows the own origin). */
async function createDetector(): Promise<BarcodeDetectorLike> {
  if ('BarcodeDetector' in window) {
    return new (window as unknown as { BarcodeDetector: BarcodeDetectorConstructor }).BarcodeDetector({ formats: FORMATS })
  }
  const [{ BarcodeDetector, prepareZXingModule }, { default: wasmUrl }] = await Promise.all([
    import('barcode-detector/ponyfill'),
    import('zxing-wasm/reader/zxing_reader.wasm?url'),
  ])
  await prepareZXingModule({ overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) }, fireImmediately: true })
  return new BarcodeDetector({ formats: FORMATS as never })
}

export interface BarcodeCamera {
  supported: boolean
  on: Ref<boolean>
  video: Ref<HTMLVideoElement | null>
  error: Ref<string | null>
  start(): Promise<void>
  stop(): void
}

export function useBarcodeCamera(onCode: (code: string) => void): BarcodeCamera {
  const supported = typeof window !== 'undefined' && typeof navigator !== 'undefined' && 'mediaDevices' in navigator
  const on = ref(false)
  const video = ref<HTMLVideoElement | null>(null)
  const error = ref<string | null>(null)
  let stream: MediaStream | null = null
  let timer: ReturnType<typeof setInterval> | undefined
  let lastCode = ''
  let lastSeen = 0

  /** A function, so a switch-off during an `await` is not narrowed away by the compiler. */
  function cameraIsOn(): boolean {
    return stream !== null
  }

  async function start(): Promise<void> {
    if (!supported) return
    error.value = null
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
    } catch {
      error.value = 'De camera kon niet worden geopend. Geef toestemming of gebruik de scanner.'
      return
    }
    on.value = true
    await nextTick()
    if (video.value === null) return
    video.value.srcObject = stream
    await video.value.play().catch(() => undefined)
    let detector: BarcodeDetectorLike
    try {
      detector = await createDetector()
    } catch {
      stop()
      error.value = 'De scanner kon niet worden geladen. Controleer de verbinding of gebruik de scanner.'
      return
    }
    if (!cameraIsOn()) return // switched off while the decoder was loading
    timer = setInterval(() => {
      const element = video.value
      if (element === null || element.readyState < 2) return
      void detector.detect(element).then((codes) => {
        const code = codes[0]?.rawValue ?? ''
        if (code === '') return
        const now = Date.now()
        const same = code === lastCode && now - lastSeen < GONE_AFTER_MS
        lastCode = code
        lastSeen = now
        if (!same) onCode(code)
      }).catch(() => undefined)
    }, 250)
  }

  function stop(): void {
    clearInterval(timer)
    timer = undefined
    stream?.getTracks().forEach((track) => { track.stop() })
    stream = null
    lastCode = ''
    on.value = false
  }

  onBeforeUnmount(stop)

  return { supported, on, video, error, start, stop }
}

/** A short vibration for a good scan, a double one for a wrong scan (where the device can). */
export function signalScan(ok: boolean): void {
  if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') navigator.vibrate(ok ? 60 : [120, 60, 120])
}
