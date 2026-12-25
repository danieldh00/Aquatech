# Plan herkennen
A drawing or photo is turned into areas and scale locally or with the organisation's AI, and the same drawing gives the same result.
- The planner shrinks a drawing to 1568 px on the long side before the AI sees it, so the coordinates that come back are pixels of that image. Do not raise it without checking the image limits of the models (coordinates shift when the service scales the image itself).
- The AI may answer without a scale (nothing to measure); the planner then asks for a known size. A ratio 1:N on the drawing is passed on and used only with a known paper size (PDF).
- A change of the prompt or schema gives a new version (`RecognitionPrompt::version()`): stored answers of the old version are no longer used.
Where: backend/app/Domains/Planner/Recognition/, frontend/src/planner/kern/
ADR: 0078, 0118, 0179
