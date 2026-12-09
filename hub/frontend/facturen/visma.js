// Facturen: de koppeling met Visma eAccounting (Facturen > Visma): status, wachtende facturen doorsturen en logboek.
// De instellingen (verbinden, app-gegevens, bediening, artikelen per omzetcategorie) staan in Beheer > Visma eAccounting (beheer/visma.js).
// Het bestand zet een fabriek op window.Facturen; facturen.js geeft de gedeelde hulpfuncties en de stand (context) mee
// en gebruikt de twee functies die de fabriek teruggeeft.
(function () {
  window.Facturen = window.Facturen || {};

  /**
   * Bouwt de functies van het Visma-scherm.
   * @param {object} context gedeelde hulpfuncties en stand uit facturen.js: state, api, toast, esc, day, when, load, $
   * @returns {object} de functies die facturen.js zelf nodig heeft: loadVisma, setupVisma
   */
  window.Facturen.createVisma = function (context) {
    const { state, api, toast, esc, day, when, load, $ } = context;

    const ENVS = { sandbox: 'sandbox', production: 'productie' };

    /**
     * Laadt de stand van de Visma-koppeling.
     * @returns {Promise<void>}
     */
    async function loadVisma() {
      state.visma = await api('visma');
      renderVisma();
      loadVismaLog(true).catch((error) => toast(error.message, true));
    }

    /**
     * Haalt een pagina van het Visma-logboek op: de eerste (nieuwste) of de volgende.
     * @param {boolean} reset true om opnieuw te beginnen, false voor de volgende pagina
     * @returns {Promise<void>}
     */
    async function loadVismaLog(reset) {
      const log = state.vismaLog;
      if (log.loading && !reset) return;
      const query = new URLSearchParams({ limit: '50' });
      if (log.onlyErrors) query.set('errors', '1');
      if (!reset && log.next) query.set('before', log.next);
      // Elk verzoek krijgt een volgnummer: een verouderd antwoord (bijv. van Meer laden na het aanzetten van het filter) wordt weggegooid.
      const requestId = (log.requestId || 0) + 1;
      log.requestId = requestId;
      log.loading = true;
      try {
        const page = await api(`visma/log?${query}`);
        if (requestId !== log.requestId) return;
        log.items = reset ? page.items : log.items.concat(page.items);
        log.next = page.next;
        renderVismaLog();
      } finally {
        if (requestId === log.requestId) log.loading = false;
      }
    }

    const LOG_KINDS = { verbonden: 'Verbonden', verbroken: 'Verbroken', klant: 'Klant', factuur: 'Factuur', opties: 'Artikelen en termijnen', aanmelding: 'Aanmelding', instelling: 'Bediening' };
    const LOG_DIRECTIONS = { naar: 'Aquatech → Visma', van: 'Visma → Aquatech' };
    /** Toont de geladen regels van het Visma-logboek. */
    function renderVismaLog() {
      const log = state.vismaLog;
      $('#vi-logcard').hidden = !(state.visma && state.visma.configured);
      $('#vi-log-empty').hidden = log.items.length > 0;
      $('#vi-log-empty').textContent = log.onlyErrors ? 'Geen fouten in het logboek.' : 'Nog niets in het logboek.';
      $('#vi-log').innerHTML = log.items.length ? `<thead><tr><th>Wanneer</th><th>Wat</th><th>Uitkomst</th></tr></thead><tbody>${log.items.map((entry) => `<tr>
        <td class="nowrap">${esc(when(entry.at))}${entry.count > 1 ? `<span class="sub">laatst ${esc(when(entry.lastAt))}</span>` : ''}</td>
        <td><b>${esc(LOG_KINDS[entry.kind] || entry.kind)}</b>${entry.reference ? ` ${esc(entry.reference)}` : ''}<span class="sub">${esc(LOG_DIRECTIONS[entry.direction] || '')}${entry.direction ? ' · ' : ''}${entry.source === 'handmatig' ? `handmatig${entry.actor ? ` door ${esc(entry.actor)}` : ''}` : 'automatisch'}</span></td>
        <td class="wrap">${entry.ok ? '<span class="pill ok">gelukt</span>' : '<span class="pill overdue">fout</span>'} ${esc(entry.message)}${entry.count > 1 ? ` <span class="muted">(${esc(entry.count)}×)</span>` : ''}</td>
      </tr>`).join('')}</tbody>` : '';
      $('#vi-log-more').hidden = !log.next;
    }

    /** Toont de stand van de Visma-koppeling en de knoppen die erbij horen. */
    function renderVisma() {
      const visma = state.visma;
      if (!visma) return;
      const settings = visma.settings;
      let html;
      if (!visma.configured) html = '<p class="notice warn">De koppeling is nog niet ingesteld: vul de app-gegevens in bij <a href="../beheer/#visma">Beheer &gt; Visma eAccounting</a>.</p>';
      else if (!visma.connected) html = `<p>Nog niet verbonden. Verbind bij <a href="../beheer/#visma">Beheer &gt; Visma eAccounting</a> (${esc(ENVS[visma.environment])}).</p>`;
      else {
        html = `<p><span class="pill st-betaald">Verbonden</span>${settings.paused ? ' <span class="pill overdue">Gepauzeerd</span>' : ''} ${esc(settings.companyName || 'Visma-administratie')}${settings.environment === 'sandbox' ? ' <span class="pill">sandbox</span>' : ''}`
          + `${settings.connectedAt ? ` <span class="muted small">sinds ${esc(when(settings.connectedAt))}${settings.connectedBy ? ` door ${esc(settings.connectedBy)}` : ''}</span>` : ''}</p>`
          + `<p class="muted small">${settings.autoSync ? 'Automatisch doorsturen staat aan' : 'Automatisch doorsturen staat uit; gebruik <b>Nu doorsturen</b> of de knop op een factuur'}${settings.since ? `, facturen vanaf ${esc(day(settings.since))}` : ''}. `
          + `${visma.pending ? `<b>${esc(visma.pending)}</b> ${visma.pending === 1 ? 'factuur wacht' : 'facturen wachten'}${visma.failed ? `, waarvan <span class="fail">${esc(visma.failed)} met een fout</span> (zie de factuur)` : ''}.` : (visma.held ? '' : 'Alles is doorgestuurd.')}${visma.held ? ` <b>${esc(visma.held)}</b> ${visma.held === 1 ? 'factuur wacht' : 'facturen wachten'} omdat een onderdeel uit staat (zie Beheer &gt; Visma eAccounting).` : ''}</p>`;
      }
      $('#vi-status').innerHTML = html;
      $('#vi-sync').hidden = !visma.connected;
      $('#vi-sync').disabled = Boolean(settings.paused);
    }

    /** Koppelt de knoppen van Visma: doorsturen en het logboek. */
    function setupVisma() {
      /**
       * Stuurt de wachtende facturen nu naar Visma.
       * @returns {Promise<void>}
       */
      $('#vi-sync').onclick = async () => {
        const syncButton = $('#vi-sync');
        syncButton.disabled = true;
        try {
          const result = await api('visma/sync', { method: 'POST', body: {} });
          state.visma = result.status;
          renderVisma();
          const message = `${result.sent} ${result.sent === 1 ? 'factuur' : 'facturen'} naar Visma${result.failed ? `, ${result.failed} mislukt: ${result.errors[0] || ''}` : ''}`;
          toast(message, Boolean(result.failed));
          load().catch(() => {});
        } catch (error) {
          toast(error.message, true);
        } finally {
          syncButton.disabled = false;
        }
      };
      /**
       * Logboek: alleen fouten tonen of niet.
       * @param {Event} event het wijzigen van het vinkje
       */
      $('#vi-log-errors').onchange = (event) => { state.vismaLog.onlyErrors = event.target.checked; loadVismaLog(true).catch((error) => toast(error.message, true)); };
      /**
       * Logboek vernieuwen.
       * @returns {Promise<void>}
       */
      $('#vi-log-refresh').onclick = () => loadVismaLog(true).catch((error) => toast(error.message, true));
      /**
       * Logboek: de volgende pagina laden.
       * @returns {Promise<void>}
       */
      $('#vi-log-more').onclick = () => loadVismaLog(false).catch((error) => toast(error.message, true));
    }

    return { loadVisma, setupVisma };
  };
})();
