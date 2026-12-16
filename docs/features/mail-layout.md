# Mail-opmaak en mailsjablonen
Admins edit the look and texts of every mail the app sends and send a test mail; Reusable: a new mail only adds a template inside the shared mail frame.
Mailteksten: each webshop mail text (account, order confirmation, payment reminder, shipment, return, stock alert) is editable per template, collapsed by default, with a preview in the layout. A new editable text = a line in `MailTemplateCatalog` and `MailTexts::resolve` in its text class.
Where: frontend/src/views/MailOpmaakView.vue, frontend/src/components/mail/MailTemplatesPanel.vue, backend/app/Domains/Mail/MailTemplate.php, backend/app/Domains/Mail/MailTexts.php, backend/app/Domains/Mail/MailTemplateCatalog.php, backend/app/Domains/Mail/MailLayout.php, backend/app/Domains/Mail/MailFrame.php, backend/app/Domains/Mail/RenderedMail.php
ADR: 0113
