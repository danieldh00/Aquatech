# Verkoop: offertes, facturen, klanten, Visma (backend/src/verkoop)

Only the rules for this folder; on conflict the root `CLAUDE.md` wins. The full memory is in the root `CLAUDE.md` (search by term).

- Every PDF from the server draws header and footer with `drawHeader`/`drawFooter` and measures text with `pdf.wrap`/`pdf.textWidth` of the document; colors via `paletteOf`. Never own header code.
- A customer-facing channel of a quote or work order never shows `internalNote` (`forCustomer` removes it). Show discount via `discountCaption`, never `discountPct` alone.
- Texts for customer documents live in `shared/doc-text.js` in both languages (nl and en); the test requires the same keys.
- Reverse-charge VAT only with a number confirmed valid by VIES; the proof from the browser is always overwritten. An address is checked against PDOK by `requireVerifiedAddress`.
- Visma: every new action writes a log line (short, never tokens) with `origin`; a new part that writes to Visma gets a key in `CONTROL_PARTS` and respects `paused`.
- Invoices are locked after finalizing; a credit is a new draft with negative lines.
