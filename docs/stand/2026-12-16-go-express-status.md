# GO! Express status (Melding: TAK-0035, deel 4)

- Done: hourly `GoTracking::poll` (oldest check first, 200 per round, 30 days, stops on refused login), word-based mapping of GO!'s status, sales shipment follows (track link, onderweg, afgeleverd with the existing customer mails).
- Unverified: GO!'s status codes and tracking response shape (no test account); the mapping reads Dutch/English/German words, so an unknown code only shows its text.
- Not done: TAK-0042 label step (orderpick DPD labels for webshop parcels) is a different flow; GO! labels come from the transport order.
