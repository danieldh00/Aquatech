// Beheer > Koppelingen > Visma eAccounting: app-gegevens, verbinden, bediening, toestemmingen en de instellingen voor het
// doorsturen (artikel per omzetcategorie, betalingstermijn, automatisch doorsturen). Het doorsturen zelf, de status per
// factuur en het logboek staan bij Facturen > Visma. API /api/visma, zie backend/src/verkoop/visma.js.
(function () {
  /**
   * Zoekt het eerste element dat bij de selector past.
   * @param {string} selector CSS-selector.
   * @param {ParentNode} [root] Waarbinnen gezocht wordt (standaard de pagina).
   * @returns {Element|null} Het element.
   */
  const $ = (selector, root = document) => root.querySelector(selector);
  /**
   * Maakt tekst veilig voor HTML.
   * @param {*} value De tekst (null/undefined = leeg).
   * @returns {string} De tekst met &, <, >, " en ' als entiteit.
   */
  const esc = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
  /**
   * Datum en tijd in het Nederlands.
   * @param {string|null} iso Tijdstip als ISO-tekst.
   * @returns {string} Bijv. "13 nov 2026 10:15", of – zonder tijdstip.
   */
  const when = (iso) => (iso ? new Date(iso).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' }) : '–');
  /**
   * Datum in het Nederlands.
   * @param {string|null} iso Datum als ISO-tekst.
   * @returns {string} Bijv. "13 nov 2026", of – zonder datum.
   */
  const day = (iso) => (iso ? new Date(`${iso.slice(0, 10)}T12:00:00`).toLocaleDateString('nl-NL', { dateStyle: 'medium' }) : '–');

  const ENVS = { sandbox: 'sandbox', production: 'productie' };
  const DIRECTIONS = { naar: 'Aquatech → Visma', van: 'Visma → Aquatech' };
  const RETURN_REASONS = {
    invalid_state: 'de aanmelding was verlopen; probeer het opnieuw',
    token_failed: 'Visma weigerde de aanmelding (controleer de app-gegevens)',
    not_configured: 'de koppeling is nog niet ingesteld',
    unreachable: 'Visma was niet bereikbaar',
  };

  /** Toont een melding; wordt door init vervangen door die van Beheer. */
  let toast = () => {};
  const state = { visma: null, options: null, invoiceSettings: null };
  let bound = false;
  /** Wachtrij van de bediening: wijzigingen gaan één voor één naar de server. */
  let controlsQueue = Promise.resolve();

  /**
   * Roept de Visma- of facturen-API aan.
   * @param {string} path Pad na '../api/' (bijv. 'visma/app').
   * @param {{ method?: string, body?: object }} [options] Methode en inhoud (wordt JSON).
   * @returns {Promise<object>} Het antwoord; gooit een fout met de melding van de server.
   */
  async function api(path, options = {}) {
    const method = options.method || 'GET';
    const response = await fetch(`../api/${path}`, {
      method, cache: 'no-store',
      headers: options.body === undefined ? {} : { 'Content-Type': 'application/json' },
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(body.message || window.AquatechCommon.statusMessage(response.status));
    return body;
  }

  /**
   * Zegt wanneer een onderdeel van de koppeling gebeurt.
   * @param {string} key sleutel van het onderdeel (customers, invoices, options of company)
   * @param {object} settings de Visma-instellingen (autoSync en since)
   * @returns {string} de uitleg
   */
  function partWhen(key, settings) {
    if (key === 'customers') return 'Bij de eerste factuur van de debiteur.';
    if (key === 'options') return 'Als je dit scherm opent of op Artikelen opnieuw ophalen klikt.';
    if (key === 'company') return 'Bij het verbinden.';
    if (!settings.autoSync) return 'Alleen met de knop Nu doorsturen of de knop op een factuur.';
    return `Vanzelf zodra een factuur definitief is (en elke 10 minuten als vangnet)${settings.since ? `, vanaf factuurdatum ${day(settings.since)}` : ''}; ook met de knop.`;
  }

  /** Toont de bediening: pauzeren of hervatten en welke onderdelen aan staan. */
  function renderControls() {
    const visma = state.visma;
    $('#vi-controls').hidden = !(visma && visma.connected);
    if (!visma || !visma.connected) return;
    const settings = visma.settings;
    $('#vi-controls-state').textContent = settings.paused
      ? 'De koppeling staat op pauze: er gaat niets naar Visma, ook niet met de knop Nu doorsturen.'
      : 'De koppeling is actief.';
    $('#vi-pause').textContent = settings.paused ? 'Hervatten' : 'Pauzeren';
    $('#vi-pause').classList.toggle('primary', Boolean(settings.paused));
    $('#vi-controls').querySelectorAll('[data-part]').forEach((checkbox) => { checkbox.checked = settings.parts[checkbox.dataset.part] !== false; });
  }

  /**
   * Slaat een wijziging van de bediening op en ververst de stand.
   * @param {object|Function} build paused (boolean) en/of parts (object met booleans), of een functie die dat object maakt
   *   op het moment dat het verzoek aan de beurt is (zodat een wisselknop de actuele stand gebruikt)
   * @returns {Promise<void>}
   */
  function saveControls(build) {
    // Na elkaar versturen: een ouder antwoord mag de vinkjes niet terugzetten naar een verouderde stand.
    const run = controlsQueue.then(async () => {
      try {
        const change = typeof build === 'function' ? build() : build;
        state.visma = await api('visma/controls', { method: 'PUT', body: change });
        render();
      } catch (error) {
        toast(error.message, true);
        renderControls();
      }
    });
    controlsQueue = run.catch(() => {});
    return run;
  }

  /** Toont de toestemmingen en de onderdelen van de koppeling in gewone taal. */
  function renderOverview() {
    const visma = state.visma;
    const overview = visma && visma.overview;
    $('#vi-overview').hidden = !overview;
    if (!overview) return;
    $('#vi-scopes-title').textContent = visma.connected ? 'Toestemmingen die Visma gaf' : 'Toestemmingen die bij het verbinden worden gevraagd';
    $('#vi-scopes').innerHTML = overview.scopes.map((scope) => `<li><b>${esc(scope.title)}</b> <span class="code">${esc(scope.key)}</span><span class="sub">${esc(scope.text)}</span></li>`).join('');
    $('#vi-parts').innerHTML = `<thead><tr><th>Onderdeel</th><th>Wat gebeurt er</th></tr></thead><tbody>${
      overview.parts.map((part) => `<tr><td><b>${esc(part.title)}</b><span class="sub">${esc(DIRECTIONS[part.direction])}</span></td><td class="wrap">${esc(part.text)}<span class="sub">${esc(partWhen(part.key, visma.settings))}</span></td></tr>`).join('')}</tbody>`;
    $('#vi-notdone').textContent = overview.notDone;
  }

  /**
   * Vult het formulier met de app-gegevens van Visma (het secret zelf komt nooit terug).
   * @param {{ app: object, secretSet: boolean, defaultRedirect: string }} data Het antwoord van de server.
   */
  function renderApp(data) {
    const formElement = $('#vi-app');
    formElement.clientId.value = data.app.clientId || '';
    formElement.environment.value = data.app.environment || 'sandbox';
    formElement.redirectUri.value = data.app.redirectUri || data.defaultRedirect;
    formElement.clientSecret.value = '';
    formElement.clientSecret.placeholder = data.secretSet ? 'Ingevuld; laat leeg om te behouden' : 'Nog niet ingevuld';
    formElement.clearSecret.checked = false;
    $('#vi-app-clear').hidden = !data.secretSet;
    $('#vi-app-hint').textContent = data.defaultRedirect
      ? `Registreer precies deze redirect URI bij Visma. Laat je het veld leeg, dan geldt ${data.defaultRedirect} (uit het webadres bij Beheer → Webshop → Betalen). Een eigen adres begint met https en eindigt op /app/api/visma/callback.`
      : 'Vul de redirect URI in die je bij Visma registreert: hij begint met https en eindigt op /app/api/visma/callback. Er is nog geen webadres ingevuld bij Beheer → Webshop → Betalen, dus er is geen standaard.';
  }

  /** Vult het formulier met de Visma-instellingen (artikel per omzetcategorie, termijn, automatisch doorsturen). */
  function renderForm() {
    const visma = state.visma;
    const settings = visma.settings;
    const options = state.options || { articles: [], terms: [] };
    const InvoiceCore = window.InvoiceCore;
    const formElement = $('#vi-form');
    const known = new Set(options.articles.map((article) => article.id));
    /**
     * Maakt de keuzelijst met Visma-artikelen.
     * @param {string} current het gekozen artikel
     * @returns {string} HTML met option-elementen
     */
    const articleOptions = (current) => `<option value="">– geen –</option>${options.articles.map((article) => `<option value="${esc(article.id)}"${article.id === current ? ' selected' : ''}>${esc(article.number)} · ${esc(article.name)}</option>`).join('')}`
      + (current && !known.has(current) ? `<option value="${esc(current)}" selected>(gekozen artikel${state.options ? ' bestaat niet meer' : ''})</option>` : '');
    const categories = state.invoiceSettings ? state.invoiceSettings.categories : {};
    $('#vi-arts').innerHTML = `<thead><tr><th>Omzetcategorie</th><th>Grootboek (export)</th><th>Artikel in Visma</th></tr></thead><tbody>${
      Object.keys(InvoiceCore.GROUPS).flatMap((group) => InvoiceCore.VAT_RATES.map((rate) => {
        const key = InvoiceCore.catKey(group, rate);
        const category = categories[key] || {};
        return `<tr><td>${esc(category.name || key)}</td><td>${esc(category.account || '–')}</td><td><select data-k="${esc(key)}" aria-label="Artikel voor ${esc(category.name || key)}">${articleOptions(settings.articles[key])}</select></td></tr>`;
      })).join('')}</tbody>`;
    const knownTerm = options.terms.some((term) => term.id === settings.termsOfPaymentId);
    formElement.terms.innerHTML = `<option value="">– kies –</option>${options.terms.map((term) => `<option value="${esc(term.id)}"${term.id === settings.termsOfPaymentId ? ' selected' : ''}>${esc(term.name)}</option>`).join('')}`
      + (settings.termsOfPaymentId && !knownTerm ? `<option value="${esc(settings.termsOfPaymentId)}" selected>(gekozen termijn)</option>` : '');
    formElement.autoSync.checked = settings.autoSync;
    formElement.since.value = settings.since;
  }

  /** Toont de stand van de Visma-koppeling en de knoppen die erbij horen. */
  function render() {
    const visma = state.visma;
    if (!visma) return;
    const settings = visma.settings;
    let html;
    if (!visma.configured) html = '<p class="notice warn">Vul hieronder de app-gegevens van Visma in. Daarna kun je hier je administratie verbinden.</p>';
    else if (!visma.connected) html = `<p>Nog niet verbonden. Met <b>Verbinden met Visma</b> log je in bij Visma (${esc(ENVS[visma.environment])}) en kies je de administratie.</p>`;
    else {
      html = `<p><span class="pill st-betaald">Verbonden</span>${settings.paused ? ' <span class="pill overdue">Gepauzeerd</span>' : ''} ${esc(settings.companyName || 'Visma-administratie')}${settings.environment === 'sandbox' ? ' <span class="pill">sandbox</span>' : ''}`
        + `${settings.connectedAt ? ` <span class="muted small">sinds ${esc(when(settings.connectedAt))}${settings.connectedBy ? ` door ${esc(settings.connectedBy)}` : ''}</span>` : ''}</p>`
        + `<p class="muted small">${settings.autoSync ? 'Automatisch doorsturen staat aan' : 'Automatisch doorsturen staat uit; gebruik <b>Nu doorsturen</b> bij Facturen of de knop op een factuur'}${settings.since ? `, facturen vanaf ${esc(day(settings.since))}` : ''}. Status, doorsturen en logboek: <a href="../facturen/#visma">Facturen &gt; Visma</a>.</p>`;
    }
    $('#vi-status').innerHTML = html;
    $('#vi-connect').hidden = !visma.configured || visma.connected;
    $('#vi-disconnect').hidden = !visma.connected;
    $('#vi-form').hidden = !visma.connected;
    renderControls();
    renderOverview();
    if (visma.connected) renderForm();
  }

  /**
   * Haalt de artikelen en betalingstermijnen uit Visma op.
   * @returns {Promise<void>}
   */
  async function loadOptions() {
    try {
      state.options = await api('visma/options');
    } catch (error) {
      state.options = null;
      $('.err', $('#vi-form')).textContent = error.message;
      return;
    }
    renderForm();
  }

  /**
   * Laadt de stand van de koppeling, de factuurinstellingen (omzetcategorieën) en de melding na terugkeer van Visma.
   * @returns {Promise<void>}
   */
  async function load() {
    try {
      const [status, appData, invoiceSettings] = await Promise.all([api('visma'), api('visma/app'), api('invoices/settings').catch(() => null)]);
      state.visma = status;
      state.invoiceSettings = invoiceSettings && invoiceSettings.settings;
      renderApp(appData);
      render();
      if (status.connected && !state.options) await loadOptions();
    } catch (error) {
      toast(error.message, true);
      return;
    }
    showReturn();
  }

  /** Toont de melding na het verbinden (?visma=…) en ruimt het adres op. */
  function showReturn() {
    const params = new URLSearchParams(location.search);
    const result = params.get('visma');
    if (!result) return;
    if (result === 'verbonden') toast('Verbonden met Visma');
    else if (result === 'geweigerd') toast('Verbinden met Visma is afgebroken.', true);
    else toast(`Verbinden met Visma mislukt: ${RETURN_REASONS[params.get('reden')] || 'onbekende fout'}.`, true);
    try { history.replaceState(null, '', `${location.pathname}${location.hash}`); } catch { /* file:// */ }
  }

  /** Koppelt de knoppen en formulieren van Visma. */
  function bind() {
    if (bound) return;
    bound = true;
    const formElement = $('#vi-form');
    /**
     * Slaat de app-gegevens op; een andere app of omgeving betekent opnieuw verbinden.
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    $('#vi-app').onsubmit = async (event) => {
      event.preventDefault();
      const appForm = $('#vi-app');
      const errorBox = $('.err', appForm);
      errorBox.textContent = '';
      try {
        const saved = await api('visma/app', { method: 'PUT', body: {
          clientId: appForm.clientId.value.trim(), environment: appForm.environment.value, redirectUri: appForm.redirectUri.value.trim(),
          clientSecret: appForm.clientSecret.value, clearSecret: appForm.clearSecret.checked,
        } });
        renderApp(saved);
        state.visma = await api('visma');
        render();
        toast('App-gegevens opgeslagen');
      } catch (error) { errorBox.textContent = error.message; }
    };
    /**
     * Start het verbinden met Visma (doorsturen naar de aanmelding).
     * @returns {Promise<void>}
     */
    $('#vi-connect').onclick = async () => {
      try {
        const result = await api('visma/connect', { method: 'POST', body: {} });
        location.href = result.url;
      } catch (error) { toast(error.message, true); }
    };
    /**
     * Verbreekt de verbinding na bevestiging.
     * @returns {Promise<void>}
     */
    $('#vi-disconnect').onclick = async () => {
      if (!confirm('De verbinding met Visma verbreken? Aquatech trekt de toegang in bij Visma en wist de tokens. Facturen gaan dan niet meer naar Visma tot je opnieuw verbindt. Wat al in Visma staat, blijft daar.')) return;
      try {
        const result = await api('visma/disconnect', { method: 'POST', body: {} });
        state.visma = result;
        state.options = null;
        render();
        if (result.revoked) toast('Verbinding verbroken en de toegang is bij Visma ingetrokken');
        else toast('Verbroken in Aquatech, maar intrekken bij Visma lukte niet: trek de toegang zo nodig zelf in via Visma.', true);
      } catch (error) { toast(error.message, true); }
    };
    /**
     * Bediening: pauzeren of hervatten.
     * @returns {Promise<void>}
     */
    $('#vi-pause').onclick = () => saveControls(() => ({ paused: !state.visma.settings.paused }));
    /**
     * Bediening: een onderdeel aan of uit.
     * @param {Event} event het wijzigen van een vinkje
     * @returns {Promise<void>|undefined}
     */
    $('#vi-controls').onchange = (event) => {
      const part = event.target.dataset && event.target.dataset.part;
      if (part) return saveControls({ parts: { [part]: event.target.checked } });
      return undefined;
    };
    /** Haalt de artikelen en termijnen opnieuw uit Visma. */
    $('#vi-reload').onclick = () => { state.options = null; $('.err', formElement).textContent = ''; loadOptions(); };
    /**
     * Slaat de Visma-instellingen op.
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    formElement.onsubmit = async (event) => {
      event.preventDefault();
      const errorBox = $('.err', formElement);
      errorBox.textContent = '';
      const articles = {};
      formElement.querySelectorAll('#vi-arts select').forEach((select) => { if (select.value) articles[select.dataset.k] = select.value; });
      try {
        state.visma = await api('visma/settings', { method: 'PUT', body: { articles, termsOfPaymentId: formElement.terms.value, autoSync: formElement.autoSync.checked, since: formElement.since.value } });
        render();
        toast('Visma-instellingen opgeslagen');
      } catch (error) {
        errorBox.textContent = error.message;
      }
    };
  }

  window.BeheerVisma = { init: (options) => { toast = options.toast; bind(); }, load };
})();
