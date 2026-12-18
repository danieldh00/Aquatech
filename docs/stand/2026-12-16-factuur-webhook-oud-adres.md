# 2026-12-16: old invoice webhook address and Mollie reconcile (TAK-0124)

- Done: the old app's invoice webhook address reaches Laravel (nginx + route alias); unknown Mollie payments of our invoices are adopted after Mollie confirms them; hourly reconcile over the last 7 days; `locale nl_NL` on invoice payments.
- Effect after release: the first hourly round catches up on payments since the cutover (2026-12-14) if the release lands before 2026-12-21; the audit log entry `factuurbetalingen_afgestemd` shows how many were adopted and turned paid.
- Not done: old pay links in mails sent before the cutover still go to the old app (its signature key is not known to Laravel); the payment it starts now reports to Laravel through the webhook, so the invoice still turns paid. Shop order payments (`MollieGateway`) still create without `locale`.
