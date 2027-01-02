# Pump curve of a new sub-article (TAK-0668)
- Every new sub-article of a main product with a PDF gets its pump curve by itself, when the category has "Pompcurve" on. Details: `docs/features/pompcurve.md`.
- One AI request per series: the reading of the missing variants returns the curves too. An older reading has none, so the first new sub-article starts one reading in the background.
- Points that are not sure stay out of the webshop until somebody clicked "Klopt" or saved them.
- The PDF is not copied to the sub-article: the shop and the AI readings already use the PDFs of the main product at every variant, a copy would show twice. The article screen now shows them there (`group_documents`).
- Migration 0709 only adds two columns with a default.
- Not tested with the real AI service and a real PDF: the sandbox has a stand-in.
- Also in this PR, from the review of the field for new codes (TAK-0643): a PDF that is read because of codes pasted there proposes nothing at the existing rows, and the buttons below the field keep the focus, so a click is not lost when the typed code becomes a row.
