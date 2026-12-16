# Leveranciers
Staff keep suppliers with contact, VAT check and per-article supplier numbers and prices; suppliers with history are archived.
Where: frontend/src/views/LeveranciersView.vue, backend/app/Domains/Suppliers/
ADR: 0023

VAT lookup for a new or edited supplier: GET /api/suppliers/vat-lookup (name and address fill empty fields, nothing is saved).
