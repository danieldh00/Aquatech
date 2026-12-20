# Artikelinhoud: afbeeldingen, PDF's, kenmerken
Articles have an image, downloadable PDFs and attributes (read from a PDF or looked up by AI with a source) and links to related articles.
Where: frontend/src/components/articles/ArticleMedia.vue, frontend/src/components/articles/ArticleSpecRunCard.vue, frontend/src/components/articles/ArticleRelated.vue, backend/app/Domains/Articles/Media/, backend/app/Domains/Articles/Specs/
ADR: 0041, 0146

Public PDFs (Melding: TAK-0311, audit S-06): an upload is only screened (PdfCheck). When a PDF is set to "in de webshop", it is first rebuilt from its pages only (`ArticleMedia::setPublic`, `App\Support\Pdf\PdfRebuild`, the same as a packing slip): links, actions, forms, attachments and metadata stay behind, and the rebuilt file replaces the stored one (new size and hash). A PDF that cannot be rebuilt stays private with the reason (422 on `public`). PDFs that were already public before this change keep their file until they are switched off and on again.
