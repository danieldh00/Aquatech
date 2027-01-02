# Specifications with a range (TAK-0640)

1. **What is there:** attribute type "Bereik": one field with a lowest and a highest number, one row on the product page, a filter on what the customer needs, a text column in Excel and both numbers at once from a PDF or the internet. An admin can join an existing minimum and maximum after a preview.
2. **What is not:** a test with the real AI service on a real data sheet; the sandbox has only a stand-in. No joining of attributes with different units.
3. **Choices of the builder:** a range is stored as one or two numbers in the existing `values`. Joining is for all categories at once, because an attribute is shared between them. A minimum above its maximum blocks the join instead of being swapped. The old two attributes are deleted after the join, because every number is in the range by then. Migration 0697 only widens the check on the type.
4. **Manual work for the owner:** none. Joining the existing minimum and maximum is a click in Beheer > Specificaties.
