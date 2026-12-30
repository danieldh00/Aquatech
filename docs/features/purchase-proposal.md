# Bestelvoorstel
The app proposes what to order per preferred supplier from minimum stock and backorders; nothing is ordered without approval.
Where: frontend/src/views/inkoop/BestelvoorstelView.vue, backend/app/Domains/Purchasing/ReorderProposal.php, backend/app/Domains/Purchasing/AutoProposals.php
ADR: 0035
Composed products (TAK-0373): the parts held for pieces that still have to be made count as open demand, also for a part that never had stock; the composed product itself is never proposed.
The refresh locks the proposals it may change, so an order that is being placed at that moment is left alone (TAK-0388).
An order placed with too little stock counts as demand for the missing part right away, also for an article without minimum stock (TAK-0529).
Phased-out articles ("Uitlopend") are never proposed, whatever their minimum or backorders (TAK-0589); see phase-out-articles.md.
