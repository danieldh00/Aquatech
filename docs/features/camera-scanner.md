# Camera-scanner
Scan EAN/1D barcodes and QR codes with the phone camera in the PWA (Voorraad) and in the Orderpick screens. Chrome on Android uses the browser's BarcodeDetector; iOS Safari has none, so a WebAssembly decoder (barcode-detector/zxing-wasm, own file, loaded only when the camera is switched on) does the same job. The nginx CSP of the SPA allows `wasm-unsafe-eval` for it.
Where: frontend/src/views/orderpick/useBarcodeCamera.ts, frontend/src/pwa/views/PwaStockView.vue, ops/docker/web/spa-headers.conf
