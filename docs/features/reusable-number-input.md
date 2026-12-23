# Reusable: Getallen uit een tekstveld lezen
One reader for every number a person types: "1.250" = 1250, "1.250,5" = 1250.5, "12,5" and "12.5" = 12.5 (Melding: TAK-0381). `null` = empty, `undefined` = unreadable; an unreadable text never becomes 0 or empty on saving.
Where: frontend/src/utils/number-input.ts (`readNumber`, `inputToInt`, `inputToHundredths`, `inputToBp`, `inputToScaled`, `UNREADABLE_NUMBER`), used by utils/money.ts (`inputToCents`) and utils/quantity.ts (`inputToQuantity`)
- In a form: `saving.refuse({ field: value === undefined && UNREADABLE_NUMBER })` from `useSubmit` puts the message at the field and tells you to stop. A work order plan uses `WorkOrderNumber.vue`; a quote uses `numberError()` with `hasUnreadable()`.
- Exception: `inputToFactor`. A price factor is never 1000 or more, so "1.850" stays 1.85.
- Excel: `XlsxReader` reports under `numbers` which cells were stored as a number; their dot is a decimal point, in typed text it separates thousands.
