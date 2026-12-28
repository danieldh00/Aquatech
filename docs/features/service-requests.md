# Meldingen
Customers report a fault or maintenance request with photos in the portal; staff turn it into a work order, and an optional yearly season reminder mail invites customers to ask for maintenance.
Where: frontend/src/views/meldingen/, frontend/src/views/meldingen/SeizoensherinneringenView.vue, backend/app/Domains/ServiceRequests/, backend/app/Domains/ServiceRequests/Season/
ADR: 0100, 0102
Saving sends only the text that changed in this window. "Werkorder maken" first asks to save a typed answer or note, because a changed answer is mailed to the customer (Melding: TAK-0394).
Season reminder mail (Melding: TAK-0531): the button opens the contact page of the shop, because customers cannot open the portal in /app. The mail has a signed link to `/account/seizoensherinneringen/` (`Season/SeasonUnsubscribe`, `Webshop/Storefront/SeasonUnsubscribePageController`): the page asks for one press on a button (it posts to its own address, so nginx has a location for it), so a mail scanner that opens the link changes nothing. It works without signing in and only turns off these mails.
