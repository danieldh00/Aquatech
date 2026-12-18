# 2026-12-16: catalogue feed says whether online payment works (TAK-0120)

- Done: `payments.online` in the shop catalogue feed (PaymentOptions::onlineOn + PaymentGateway::available). The Node storefront (api-storefront-data.js `onlinePayment`) already reads it; guest checkout follows it together with the old `shopPayment.guestCheckout` setting.
- No change in hub/.
