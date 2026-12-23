# Shipment, checkout and GO! status (TAK-0437, TAK-0438, TAK-0440)

**Done**
- TAK-0440: no new shipment for a cancelled order, on the screen and in the API; existing shipments stay visible.
- TAK-0438: the status of a transport order follows registering and cancelling at GO! at once, for sales and purchase shipments.
- TAK-0437: the first click on "Ik bestel zakelijk, zonder bedenktijd" works; the room for the result of the VAT check is reserved.

**Choices**
- The result of the VAT check is now small text under the field, like the address lookup, instead of a green block: the reserved room stays small.
- The room is only reserved while a VAT number is filled in; without a number the form looks as before.

**Not in this PR**
- What happens to shipments that already existed when the order is cancelled.

**Work for the owner**
- None.
