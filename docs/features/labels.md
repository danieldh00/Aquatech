# Etiketten en codes
Print article labels (shelf cards) from editable label templates. Default is a QR code of the EAN (else the article code), readable by a phone camera even when the sticker is creased; a template can still choose a 1D barcode (EAN, Code 128). The QR holds the same text as the 1D code, so every scanner field finds the same article.
Where: frontend/src/views/EtikettenView.vue, frontend/src/components/articles/ArticleLabels.vue, backend/app/Domains/Articles/Labels/
ADR: 0111
