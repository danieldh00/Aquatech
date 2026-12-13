import { nextTick, onBeforeUnmount, ref, type Ref } from 'vue'

/**
 * Reads barcodes with the camera where the browser has the Barcode Detection API (hand scanners keep working through the
 * text field). `onCode` gets every new code once; the same code in view is not repeated until another one (or none) is seen.
 */

interface DetectedBarcode {
  rawValue: string
}
interface BarcodeDetectorLike {
  detect(source: HTMLVideoElement): Promise<DetectedBarcode[]>
}
type BarcodeDetectorConstructor = new (options?: { formats?: string[] }) => BarcodeDetectorLike

export interface BarcodeCamera {
  supported: boolean
  on: Ref<boolean>
  video: Ref<HTMLVideoElement | null>
  error: Ref<string | null>
  start(): Promise<void>
  stop(): void
}

export function useBarcodeCamera(onCode: (code: string) => void): BarcodeCamera {
  const supported = typeof window !== 'undefined' && 'BarcodeDetector' in window && typeof navigator !== 'undefined' && 'mediaDevices' in navigator
  const on = ref(false)
  const video = ref<HTMLVideoElement | null>(null)
  const error = ref<string | null>(null)
  let stream: MediaStream | null = null
  let timer: ReturnType<typeof setInterval> | undefined
  let lastCode = ''

  async function start(): Promise<void> {
    if (!supported) return
    const Detector = (window as unknown as { BarcodeDetector: BarcodeDetectorConstructor }).BarcodeDetector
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
    const detector = new Detector({ formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'qr_code'] })
    timer = setInterval(() => {
      const element = video.value
      if (element === null || element.readyState < 2) return
      void detector.detect(element).then((codes) => {
        const code = codes[0]?.rawValue ?? ''
        if (code === lastCode) return
        lastCode = code
        if (code !== '') onCode(code)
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
