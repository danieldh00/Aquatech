// Beheer > Koppelingen > DPD verzendlabels: Delis ID, wachtwoord, depot, afzender en testmodus opslaan en de verbinding testen.
// API /api/admin/dpd, zie backend/src/webshop/dpd-routes.js. Het wachtwoord komt nooit terug in het scherm.
(function () {
  /**
   * Zoekt het eerste element dat bij de selector past.
   * @param {string} selector CSS-selector.
   * @param {ParentNode} [root] Waarbinnen gezocht wordt (standaard de pagina).
   * @returns {Element|null} Het element.
   */
  const $ = (selector, root = document) => root.querySelector(selector);

  /** Toont een melding; wordt door init vervangen door die van Beheer. */
  let toast = () => {};
  let bound = false;

  /**
   * Roept de DPD-routes aan.
   * @param {string} [path] Pad achter 'admin/dpd'.
   * @param {{ method?: string, body?: object }} [options] Methode en inhoud (wordt JSON).
   * @returns {Promise<object>} Het antwoord; gooit een fout met de melding van de server.
   */
  async function api(path = '', options = {}) {
    const response = await fetch(`../api/admin/dpd${path}`, {
      method: options.method || 'GET', cache: 'no-store',
      headers: options.body === undefined ? {} : { 'Content-Type': 'application/json' },
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(body.message || window.AquatechCommon.statusMessage(response.status));
    return body;
  }

  /**
   * Vult het formulier en de statusregel met de opgeslagen instelling.
   * @param {object} view De instelling zoals de server hem geeft.
   */
  function render(view) {
    const form = $('#dpd-form');
    form.enabled.checked = Boolean(view.enabled);
    form.test.checked = view.test !== false;
    form.delisId.value = view.delisId || '';
    form.depot.value = view.depot || '';
    const sender = view.sender || {};
    form.senderName.value = sender.name || '';
    form.senderStreet.value = sender.street || '';
    form.senderPostcode.value = sender.postcode || '';
    form.senderCity.value = sender.city || '';
    form.senderPhone.value = sender.phone || '';
    form.senderEmail.value = sender.email || '';
    form.password.value = '';
    $('#dpd-password-state').textContent = view.passwordSet ? 'Ingesteld. Laat leeg om het te behouden.' : 'Nog niet ingesteld.';
    const state = $('#dpd-state');
    if (view.ready) {
      state.textContent = view.test ? 'Actief in testmodus: er komen labels uit de testomgeving van DPD. Zet de testmodus uit voor echte pakketten.' : 'Actief: de orderpick-app maakt echte DPD-labels.';
      state.className = `state ${view.test ? 'off' : 'ok'}`;
    } else if (view.enabled) {
      state.textContent = `Aan, maar nog niet klaar. Vul nog in: ${view.missing.join(', ')}.`;
      state.className = 'state off';
    } else {
      state.textContent = 'Uit: de orderpick-app kan geen DPD-labels maken.';
      state.className = 'state off';
    }
  }

  /**
   * Leest het formulier als inhoud voor de server.
   * @param {HTMLFormElement} form Het formulier.
   * @returns {object} De velden; het wachtwoord alleen als er iets is ingevuld.
   */
  function readForm(form) {
    const body = {
      enabled: form.enabled.checked, test: form.test.checked, delisId: form.delisId.value.trim(), depot: form.depot.value.trim(),
      sender: { name: form.senderName.value, street: form.senderStreet.value, postcode: form.senderPostcode.value, city: form.senderCity.value, phone: form.senderPhone.value, email: form.senderEmail.value },
    };
    if (form.password.value.trim()) body.password = form.password.value.trim();
    return body;
  }

  /** Koppelt het formulier en de knoppen (één keer). */
  function bind() {
    if (bound) return;
    bound = true;
    const form = $('#dpd-form');
    const errorBox = $('.err', form);
    /**
     * Slaat de instelling op.
     * @param {SubmitEvent} event Het verzenden.
     * @returns {Promise<void>}
     */
    form.onsubmit = async (event) => {
      event.preventDefault();
      errorBox.textContent = '';
      try {
        render(await api('', { method: 'PUT', body: readForm(form) }));
        toast('DPD opgeslagen');
      } catch (error) {
        errorBox.textContent = error.message;
      }
    };
    /**
     * Test de verbinding: eerst opslaan (zodat een net ingevuld wachtwoord meetelt), dan inloggen bij DPD.
     * @returns {Promise<void>}
     */
    $('#dpd-test').onclick = async () => {
      errorBox.textContent = '';
      try {
        render(await api('', { method: 'PUT', body: readForm(form) }));
        const result = await api('/test', { method: 'POST', body: {} });
        toast(`Verbinding met DPD werkt${result.test ? ' (testomgeving)' : ''}${result.depot ? `; depot van dit account: ${result.depot}` : ''}`);
      } catch (error) {
        errorBox.textContent = error.message;
      }
    };
  }

  /** Haalt de instelling op en toont hem. */
  async function load() {
    try {
      const view = await api();
      if (view.available === false) {
        const form = $('#dpd-form');
        $('.err', form).textContent = 'DPD-labels zijn alleen beschikbaar voor de hoofdorganisatie.';
        form.querySelectorAll('input, button').forEach((field) => { field.disabled = true; });
        return;
      }
      render(view);
    } catch (error) {
      $('#dpd-form .err').textContent = error.message;
    }
  }

  window.BeheerDpd = { init: (options) => { toast = options.toast; bind(); }, load };
})();
