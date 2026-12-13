# Deellevering toestaan (TAK-0023)

- Migratie 0523: `web_orders.allow_partial` boolean, standaard waar.
- Beheer: vinkje op de bestelling zolang de status nieuw is; audit `webshop.order_partial_changed`.
- Orderpick: bij uit moet elke regel volledig worden gepickt, anders 409 `partial_not_allowed`.
- Open: melding in het pickscherm als deellevering uit staat.
