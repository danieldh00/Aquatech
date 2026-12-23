import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick } from 'vue'
import { mount } from '@vue/test-utils'

const prepare = vi.fn().mockResolvedValue(undefined)
const detectFn = vi.fn()
class PonyfillDetector {
  constructor(public readonly options?: { formats?: string[] }) {}
  detect = detectFn
}
vi.mock('barcode-detector/ponyfill', () => ({ BarcodeDetector: PonyfillDetector, prepareZXingModule: prepare }))
vi.mock('zxing-wasm/reader/zxing_reader.wasm?url', () => ({ default: '/app/spa-assets/zxing_reader.wasm' }))

import { signalScan, useBarcodeCamera, type BarcodeCamera } from '../useBarcodeCamera'

const stop = vi.fn()

function mountCamera(onCode: (code: string) => void): { camera: BarcodeCamera, unmount: () => void } {
  let camera!: BarcodeCamera
  const wrapper = mount(defineComponent({
    setup() {
      camera = useBarcodeCamera(onCode)
      return () => h('video', { ref: camera.video as never, muted: true, playsinline: true })
    },
  }))
  return { camera, unmount: () => { wrapper.unmount() } }
}

beforeEach(() => {
  vi.useFakeTimers()
  detectFn.mockReset()
  prepare.mockClear()
  stop.mockClear()
  Object.defineProperty(navigator, 'mediaDevices', {
    configurable: true,
    value: { getUserMedia: vi.fn().mockResolvedValue({ getTracks: () => [{ stop }] }) },
  })
  HTMLMediaElement.prototype.play = vi.fn().mockResolvedValue(undefined)
  Object.defineProperty(HTMLMediaElement.prototype, 'readyState', { configurable: true, get: () => 4 })
})

afterEach(() => {
  vi.useRealTimers()
  Reflect.deleteProperty(window, 'BarcodeDetector')
})

describe('useBarcodeCamera', () => {
  it('uses the WebAssembly decoder where the browser has no BarcodeDetector (iPhone) and reads QR and 1D codes once', async () => {
    detectFn.mockResolvedValueOnce([{ rawValue: '4006381333931' }]).mockResolvedValueOnce([{ rawValue: '4006381333931' }]).mockResolvedValueOnce([{ rawValue: 'KBI.20' }])
    const onCode = vi.fn()
    const { camera, unmount } = mountCamera(onCode)
    expect(camera.supported).toBe(true)

    await camera.start()
    await vi.advanceTimersByTimeAsync(800)

    expect(prepare).toHaveBeenCalledOnce()
    const overrides = (prepare.mock.calls[0]?.[0] as { overrides: { locateFile: (path: string, prefix: string) => string } }).overrides
    expect(overrides.locateFile('zxing_reader.wasm', 'https://cdn/')).toBe('/app/spa-assets/zxing_reader.wasm')
    expect(overrides.locateFile('other.js', '/x/')).toBe('/x/other.js')
    expect(onCode.mock.calls).toEqual([['4006381333931'], ['KBI.20']])
    expect(camera.on.value).toBe(true)
    unmount()
    expect(stop).toHaveBeenCalled()
  })

  it('does not count a code again after one missed frame, only after it was really gone', async () => {
    const box = [{ rawValue: '4006381333931' }]
    detectFn.mockResolvedValueOnce(box).mockResolvedValueOnce([]).mockResolvedValueOnce(box).mockResolvedValue([])
    const onCode = vi.fn()
    const { camera, unmount } = mountCamera(onCode)
    await camera.start()
    await vi.advanceTimersByTimeAsync(800)
    expect(onCode).toHaveBeenCalledOnce()

    await vi.advanceTimersByTimeAsync(2000)
    detectFn.mockResolvedValue(box)
    await vi.advanceTimersByTimeAsync(300)
    expect(onCode).toHaveBeenCalledTimes(2)
    unmount()
  })

  it('uses the native BarcodeDetector when there is one', async () => {
    const native = vi.fn().mockResolvedValue([{ rawValue: '96385074' }])
    class Native { detect = native }
    Object.defineProperty(window, 'BarcodeDetector', { configurable: true, value: Native })
    const onCode = vi.fn()
    const { camera, unmount } = mountCamera(onCode)

    await camera.start()
    await vi.advanceTimersByTimeAsync(300)

    expect(prepare).not.toHaveBeenCalled()
    expect(onCode).toHaveBeenCalledWith('96385074')
    unmount()
  })

  it('shows a message and stops the camera when the decoder cannot load', async () => {
    prepare.mockRejectedValueOnce(new Error('offline'))
    const { camera, unmount } = mountCamera(vi.fn())

    await camera.start()
    await nextTick()

    expect(camera.on.value).toBe(false)
    expect(camera.error.value).toContain('scanner kon niet worden geladen')
    expect(stop).toHaveBeenCalled()
    unmount()
  })

  it('shows a message when the camera is refused', async () => {
    Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn().mockRejectedValue(new Error('denied')) } })
    const { camera, unmount } = mountCamera(vi.fn())

    await camera.start()

    expect(camera.on.value).toBe(false)
    expect(camera.error.value).toContain('camera kon niet worden geopend')
    unmount()
  })

  it('vibrates short for a good scan and twice for a wrong one', () => {
    const vibrate = vi.fn()
    Object.defineProperty(navigator, 'vibrate', { configurable: true, value: vibrate })
    signalScan(true)
    signalScan(false)
    expect(vibrate.mock.calls).toEqual([[60], [[120, 60, 120]]])
  })
})
