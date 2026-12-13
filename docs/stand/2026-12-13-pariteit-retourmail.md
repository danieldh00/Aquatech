# Parity: return mails (2026-12-13)

- Old source: `hub/backend/src/webshop/web-returns-mail.js` (types `retour_*`, notice to the company).
- New: `App\Domains\Webshop\Returns\ReturnText` + `ReturnStatusMail` + `ReturnMails`.
- Golden test: `tests/Unit/Pariteit/RetourmailTest.php`, fixture `tests/Fixtures/Pariteit/retourmail.json` (80 cases, generator `scripts/omzetting/pariteit/retourmail.mjs`, `--check` for stale fixtures).
- Differences fixed: subjects, greeting "Beste", approved/not approved lines with article code, reason + explanation, credit note sentence on completion.
- Deliberate difference: the new mail no longer adds the refunded amount (the old mail did not have it).
- Known gap: the credit note is made by a queued listener (`CreditCompletedWebReturn`). When the mail is built before it, the completion mail says "Je ontvangt de creditnota van ons." (the old fallback text) instead of naming the credit note number.
