# Leveranciers
Staff keep suppliers with contact, VAT check and per-article supplier numbers and prices; suppliers with history are archived.
Where: frontend/src/views/LeveranciersView.vue, backend/app/Domains/Suppliers/
ADR: 0023

VAT lookup for a new or edited supplier: GET /api/suppliers/vat-lookup (name and address fill empty fields, nothing is saved).

Supplier code (TAK-0054): a new supplier gets the next free code L0001, L0002, ... on save (`Suppliers/SupplierCodes.php`, advisory lock per organisation); a code is unique, whatever its capitals (422 on `code`). Only a user with `beheer` may type or change a code; the form asks for a second click on Opslaan before another code is saved. Everyone else keeps the code (disabled field).
A contact with other details but no name is refused with a message; only an empty row is left out (TAK-0388).
A late VIES answer for a form that is closed meanwhile is dropped, and Opslaan also saves typed purchase discounts; wrong discounts keep the dialog open (TAK-0532).
