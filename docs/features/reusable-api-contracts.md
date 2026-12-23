# Reusable: Serverantwoorden controleren met de schermen
Recorded real API answers are parsed with the Zod schemas of the screens, so a field that changes on one side fails CI (Melding: TAK-0380).
Where: backend/tests/Support/RecordsApiContract.php (backend tests compare the real answer with the recording), frontend/src/api/__tests__/contracts.spec.ts (parses every recording)
- New endpoint or changed answer: record it in the backend contract test and add its schema to contracts.spec.ts.
