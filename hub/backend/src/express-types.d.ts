// Velden die server.js (identify() en de poortwachters) op het Express-verzoek zet; zo kennen de routebestanden ze
// bij de typecontrole (zie CLAUDE.md, "Typecontrole"). Alleen typen, geen code.
export {};

declare global {
  namespace Express {
    interface Request {
      /** Id van de actieve omgeving (tenant) van dit verzoek. */
      tenantId: string;
      /** Het ingelogde account (rij uit users met tenant_id, home_tenant_id en rights), of niets. */
      user?: any;
      /** Of het verzoek binnen /app/ valt (het voorvoegsel is eraf gehaald). */
      inApp?: boolean;
      requestId?: string;
      shopBaseUrl?: string;
      mcpScopes?: string[];
      mcpGrant?: any;
      drawingTenant?: string;
      pendingCart?: any;
      verificationUserId?: string;
      recoveryAddress?: string;
      vatShiftChecked?: boolean;
      foreignVatChecked?: boolean;
      catalogStaleOk?: boolean;
    }
  }
}
