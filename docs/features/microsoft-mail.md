# Microsoft 365 (mail)
The app sends all its mail through a Microsoft 365 mailbox that it can set up itself, with a test mail.
Where: frontend/src/views/koppelingen/MicrosoftMailView.vue, backend/app/Domains/Mail/GraphSetup.php, backend/app/Domains/Mail/GraphTransport.php
ADR: 0019, 0047
Attachments go inside the request, which Microsoft documents up to 3 MB (`GraphTransport::MAX_ATTACHMENT_BYTES`). The mail of a transport order refuses chosen documents above that before sending; a mail Microsoft finds too large fails with a clear message. Larger files need an upload session with the extra permission Mail.ReadWrite: not built (Melding: TAK-0394).
End of the secret (Melding: TAK-0527): the setup stores the day the client secret ends (`mailGraphSecretUntil`); the screen shows it and it can be typed for a secret made by hand. A new secret without a date clears it. Migration 0672 fills it from the log of an earlier setup.
Mail that fails for good (Melding: TAK-0527): quote, invoice, purchase order, transport order and tracking mails have a `failed()` that puts the error on the document, unless it was mailed again later (`KnowsWhenQueued`). Purchase and transport orders keep it in `mail_error`, emptied at the next mail.
