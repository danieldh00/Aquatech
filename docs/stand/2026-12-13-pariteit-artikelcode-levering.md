# Parity of article codes and delivery-method rules (2026-12-13)

Golden cases from the old `hub/frontend/shared/article-code.js` (thread code, build, parse, sub-article order) and
`hub/backend/src/webshop/delivery-rules.js` (`blockedMethods`), checked against `ArticleCode` and
`DeliveryTerms::blockedMethods`. All equal. Deliberate: a bare group code (MERK.SOORT) sorts after sized codes in the
new app. The delivery rules matter because the Node shop runs the old function on the new API's lines and the API
checks the chosen method again with the new one.
