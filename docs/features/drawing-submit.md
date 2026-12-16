# Tekening indienen zonder account
A visitor draws a garden in the planner and submits it with contact details for review.
Where: backend/app/Domains/Planner/Drawing/, backend/app/Domains/Planner/Http/Drawing/
ADR: 0078
Cleanup (nightly `planner-tekeningen-opruimen`): a drawing still in review 60 days after its review request is removed, unless it was changed after the request or a quote past concept exists for its owner or the plan (same rule as the old app).
