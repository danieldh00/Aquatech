# Meldingen
Customers report a fault or maintenance request with photos in the portal; staff turn it into a work order, and an optional yearly season reminder mail invites customers to ask for maintenance.
Where: frontend/src/views/meldingen/, frontend/src/views/meldingen/SeizoensherinneringenView.vue, backend/app/Domains/ServiceRequests/, backend/app/Domains/ServiceRequests/Season/
ADR: 0100, 0102
Saving sends only the text that changed in this window. "Werkorder maken" first asks to save a typed answer or note, because a changed answer is mailed to the customer (Melding: TAK-0394).
