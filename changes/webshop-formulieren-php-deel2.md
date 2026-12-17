---
titel: Betalen, factuur, pakbon en account na gastbestelling in de nieuwe webshop
---

## Nieuws
- Doorgaan naar betalen, de factuur downloaden, een eigen pakbon uploaden en een account maken na een gastbestelling werken nu volledig in de nieuwe webshop. Voor klanten verandert er niets.

## Changelog
- Melding: TAK-0181 (part 2). Laravel handles GET /bestelling/<id>/betalen/ and factuur.pdf (OrderPaymentFormController), POST /bestelling/<id>/pakbon (PackingSlipFormController) and POST /bestelling/<id>/account (GuestAccountFormController) itself instead of forwarding them to the old storefront; same texts, statuses, redirects, cookies and limits.
- New App\Support\Pdf\PdfRebuild (+ PdfReader): PHP equivalent of the storefront's inspectSlip; rebuilds an uploaded packing slip from its page tree only (no annotations, actions, forms, metadata, embedded files), refuses non-Flate filters, compression bombs and odd page sizes. Verified against the storefront on real and generated PDFs.
- Accounts/GuestAccounts shared by the shop API and the order page form.
