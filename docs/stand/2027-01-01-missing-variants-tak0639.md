# Missing variants from a PDF (TAK-0639)

1. **What is there:** after reading the files of a main product, a box at "Subartikelen" names the variants of the series that are in the PDF but not under the main product. "Toevoegen" makes the variant and reads its values as proposals, "Niet voeren" is remembered per main product and "Toch voeren" takes it back.
   Also part 2 of TAK-0641: values on the screen pick the right row of a data sheet, the user chooses when several rows fit, and an empty field says why.
2. **What is not:** a test with the real AI service on a real series PDF; the sandbox has only a stand-in. No prices, article codes, internet search or bulk reading, as the report asked.
3. **Choices of the builder:** the code of an article is required, so a new variant gets a temporary one (`NIEUW-…`) and stays out of the webshop as long as it has it. The variant name goes in the first option; other options stay empty. Comparing is a separate AI question (one request of the day), because it looks at the whole series. Our own code decides whether a variant exists; what only looks like one is reported with "Controleer". Migration 0698 only adds a table.
4. **Manual work for the owner:** none.
