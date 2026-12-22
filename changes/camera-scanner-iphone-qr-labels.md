---
titel: Scanner werkt op iPhone, etiketten met QR-code
---

## Nieuws
- [pwa, orderpick] De camera-scanner werkt nu ook op een iPhone: tik op Scannen, de camera opent in de app en het veld wordt gevuld. Dit leest ook gewone streepjescodes (EAN) en QR-codes.
- [beheer] Etiketten en schapkaartjes krijgen standaard een QR-code in plaats van een streepjescode. Die blijft leesbaar als het stickertje verkreukeld is. In Beheer > Etiketten kun je per etiket nog steeds een streepjescode kiezen.

## Changelog
- Frontend: `useBarcodeCamera` gebruikt het native `BarcodeDetector` waar dat bestaat en anders de ponyfill `barcode-detector` (zxing-wasm, eigen `.wasm`-bestand, lazy geladen). Formaten: EAN-13/8, UPC, Code 128/39 en QR. Nieuwe dependency: `barcode-detector` (iOS Safari heeft geen BarcodeDetector; een eigen decoder voor 1D + QR is niet te onderhouden).
- ops: CSP van de SPA (`spa-headers.conf`, `smoke-test.sh`) krijgt `'wasm-unsafe-eval'` voor het compileren van de WebAssembly-decoder.
- Backend: `Barcode::forArticle` geeft bij `auto` een QR-code (EAN, anders artikelcode, max. 60 tekens) met foutcorrectie H; `ean` en `code128` blijven 1D. `LabelPdf` tekent de QR als vierkantjes en weigert een etiket dat te laag is voor leesbare vierkantjes (0,25 mm).
