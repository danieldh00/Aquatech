# Microsoft 365 (mail)
The app sends all its mail through a Microsoft 365 mailbox that it can set up itself, with a test mail.
Where: frontend/src/views/koppelingen/MicrosoftMailView.vue, backend/app/Domains/Mail/GraphSetup.php, backend/app/Domains/Mail/GraphTransport.php
ADR: 0019, 0047
Attachments go inside the request, which Microsoft documents up to 3 MB (`GraphTransport::MAX_ATTACHMENT_BYTES`). The mail of a transport order refuses chosen documents above that before sending; a mail Microsoft finds too large fails with a clear message. Larger files need an upload session with the extra permission Mail.ReadWrite: not built (Melding: TAK-0394).
