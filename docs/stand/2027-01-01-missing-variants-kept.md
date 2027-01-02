# Missing variants are kept, texts at the pump curve (TAK-0639, TAK-0637)

- The list of missing variants was page state and gone after a refresh. The last answer of the AI is now stored per main product (`series_readings`, migration 0705). The list is worked out from it on each opening, so there is no second truth next to the sub-articles and `series_variants`.
- An added variant counts as present by the name it had in the PDF, also after it gets another name.
- Lists found before this version are not there; one reading of the PDF brings them back.
- Pump curve in the shop: the sentence above the chart is "Dit is de opgave van de fabrikant."; "Gegevens van de fabrikant (50 Hz)." under it is gone.
