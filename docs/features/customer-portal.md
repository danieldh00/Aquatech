# Klantportaal (Mijn portaal)
Customers see their own quotes, appointments, work orders, invoices, photos and reports, and can accept quotes and pay.
Where: frontend/src/views/portaal/, backend/app/Domains/Portal/
ADR: 0083
A melding is made once: a retry after a failed photo upload sends only the missing photos (TAK-0122).
An appointment asks for an answer only while the work is open or planned for today or later (`CustomerPortal::answerable`). The melding form looks an address up after a complete postcode and never sends the address of an earlier search (Melding: TAK-0395).
