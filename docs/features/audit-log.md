# Auditlog en Logboek
Admins see who logged in or changed security-relevant things, and search server errors and slow requests by error code; both clean up after the retention period.
In the menu: Beheer > Systeem > Logboeken, tabs Logboek and Auditlog (Melding: TAK-0471).
Where: frontend/src/views/AuditView.vue, frontend/src/views/LogboekView.vue, backend/app/Domains/Audit/, backend/app/Domains/Logboek/
ADR: 0117, 0132, 0144
Amounts in the audit log are only for who sees purchase prices and job amounts (ADR 0171, TAK-0350).
