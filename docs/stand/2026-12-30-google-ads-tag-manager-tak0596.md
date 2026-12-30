# Google Ads and Tag Manager in the shop (TAK-0596)

- Built: screen Beheer > Koppelingen > Google en meten with all measuring IDs (moved from Zoekmachines), two modules (off by default), consent category
  Marketing, Google Ads conversion or Tag Manager container, cookie and privacy statement that follow what is on. How it works:
  `docs/features/webshop-measuring.md`, choices: ADR 0188. No migration.
- Checked in a browser with the real scripts of Google and every hit blocked: each combination of consent, orders with the direct tag and with a container
  (one conversion, right amount, nothing after a reload), no request before consent, and no user data over https.
- Not checked: whether a conversion arrives in a real Google Ads account.
- Owner: enter the IDs, switch the modules on, and check one conversion in Google Ads.
