# Bank transfer in advance in the webshop (TAK-0660)

- Done: the checkout offers "Vooraf overmaken per bank" to everybody, guests too; order page with QR code, mail, legal text, screens Betalen and Verkooporders, dashboard task and reminder follow.
- Choice: a boolean on the online order instead of a third payment method, so picking, invoice and refunds stay the same code (ADR 0173, addendum).
- Choice: concept purchase orders for these orders are made at the payment. Orders of the office keep theirs at placing (unchanged).
- Not done: matching bank statements, a setting per customer, other payment methods (out of scope of the report).
- Owner: fill in the IBAN and the name of the company of the shop before go-live, otherwise the choice is not shown.
