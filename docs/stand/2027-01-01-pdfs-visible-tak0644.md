# PDFs of articles visible in the webshop by default (Melding: TAK-0644)

- New PDF: visible at once through the existing rebuild (`ArticleMedia::addDocument` with `$public`), hidden with the reason (`public_problem`) when the rebuild fails. The upload can say no (`public` = 0).
- Existing PDFs: migration 0701 marks the hidden ones (`publish_pending`); `PendingDocuments` handles them every minute, at most 40 seconds of new work per round. A PDF is taken off the list before the work starts, so a file that breaks the process does not block the rest.
- The list of what became public is the audit log (`articles.document_published`, article and file name). No separate screen.
- The same file twice is recognised by the hash of the original and of the rebuilt file.
- Not touched: who sees a PDF in the shop (`publicDocument`, only articles of the catalogue).
