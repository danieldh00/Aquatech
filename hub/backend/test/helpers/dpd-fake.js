// Nagebootste DPD Shipper Webservice voor de tests: inloggen (LoginService) en labels maken (ShipmentService storeOrders),
// met de antwoordvormen uit de documentatie van DPD NL. Elke aanroep komt in `calls`; met de schakelaars laat je DPD weigeren.

/**
 * Maakt de nagebootste DPD.
 * @returns {{ fetchImpl: Function, calls: { url: string, body: any }[], state: { delisId: string, password: string, failLogin: boolean, expireTokenOnce: boolean, fault: string, down: boolean, tokenCounter: number } }} De fetch-vervanger, het logboek en de schakelaars.
 */
function createDpdFake() {
  const calls = [];
  const state = { delisId: 'DELIS123', password: 'geheim-wachtwoord', failLogin: false, expireTokenOnce: false, fault: '', down: false, tokenCounter: 0 };
  let validToken = '';
  /**
   * De vervanger van fetch.
   * @param {string} url Het adres.
   * @param {{ body?: string }} [init] Het verzoek.
   * @returns {Promise<{ ok: boolean, status: number, json: () => Promise<any> }>} Het antwoord.
   */
  async function fetchImpl(url, init = {}) {
    if (state.down) throw new Error('ECONNREFUSED');
    const body = init.body ? JSON.parse(init.body) : null;
    calls.push({ url, body });
    /**
     * Maakt een antwoord.
     * @param {number} status De HTTP-status.
     * @param {any} payload De JSON.
     * @returns {{ ok: boolean, status: number, json: () => Promise<any> }} Het antwoord.
     */
    const reply = (status, payload) => ({ ok: status >= 200 && status < 300, status, json: async () => payload });
    if (url.endsWith('/LoginService/V2_1/getAuth')) {
      if (state.failLogin || body.delisId !== state.delisId || body.password !== state.password) {
        return reply(500, { getAuthResponse: null, status: { type: 'FaultCodeType', code: 'DELICOM_ERR_AUTHENTICATION', message: 'Check delisId and password' } });
      }
      state.tokenCounter += 1;
      validToken = `token-${state.tokenCounter}`;
      return reply(200, { getAuthResponse: { return: { delisId: state.delisId, customerUid: state.delisId, authToken: validToken, depot: '0522', authTokenExpires: new Date(Date.now() + 24 * 3600 * 1000).toISOString() } }, status: { type: 'OK', code: '200', message: 'valid' } });
    }
    if (url.endsWith('/ShipmentService/V3_5/storeOrders')) {
      if (state.expireTokenOnce) { state.expireTokenOnce = false; validToken = ''; }
      if (body.authentication.authToken !== validToken) return reply(500, { orderResult: null, status: { type: 'FaultCodeType', code: 'DELICOM_ERR_AUTHENTICATION', message: 'token' } });
      if (state.fault) return reply(200, { orderResult: { parcellabelsPDF: '', shipmentResponses: [{ identificationNumber: '', parcelInformation: [], faults: [{ faultCode: 'ERR', message: state.fault }] }] }, status: { type: 'OK', code: '200', message: 'valid' } });
      return reply(200, { orderResult: { parcellabelsPDF: Buffer.from('%PDF-1.4 dpd-label').toString('base64'), shipmentResponses: [{ identificationNumber: '', mpsId: 'MPS1', parcelInformation: [{ parcelLabelNumber: '05222835034925', dpdReference: null }], faults: [] }] }, status: { type: 'OK', code: '200', message: 'valid' } });
    }
    return reply(404, {});
  }
  return { fetchImpl, calls, state };
}

module.exports = { createDpdFake };
