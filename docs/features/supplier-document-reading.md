# Leveranciersdocument inlezen
AI reads a supplier order confirmation or invoice, links lines to articles and compares prices, never applying anything unseen.
Where: backend/app/Domains/Purchasing/Documents/, frontend/src/components/purchasing/OrderInvoiceCard.vue
ADR: 0130
Document in packs (TAK-0532): every read line carries the packs of the supplier with quantity and price converted to pieces (`OrderDocumentMatcher::packs`). When the unit of the document equals one pack name, the receipt form chooses that pack; otherwise it shows what the document said and asks for a check. A supplier chosen before reading goes along (`supplier_id`). A discount of 100% gives € 0. Freight on a document read into a normal order is named in the message: it is entered after the receipt.
