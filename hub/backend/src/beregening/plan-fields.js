// Controle op de vrije-tekstvelden van een plan die de planner in de pagina zet (id's en zonekleuren): BV-01.

// @ts-check
const SAFE_ID = /^[A-Za-z0-9_-]{1,64}$/;
const SAFE_COLOR = /^#[0-9a-fA-F]{3,8}$/;
const LISTS = ['areas', 'elements', 'sprinklers', 'zones'];

/**
 * Controleert of alle id's en zonekleuren in een plan veilige tekens bevatten (zodat de planner ze nooit als HTML uitvoert).
 * @param {object} data De plangegevens.
 * @returns {boolean} true als er een id of kleur met andere tekens in staat.
 */
function hasUnsafePlanFields(data) {
  for (const key of LISTS) {
    if (!Array.isArray(data[key])) continue;
    for (const item of data[key]) {
      if (!item || typeof item !== 'object') continue;
      if (item.id !== undefined && !SAFE_ID.test(String(item.id))) return true;
      if (item.color !== undefined && !SAFE_COLOR.test(String(item.color))) return true;
    }
  }
  return false;
}

module.exports = { hasUnsafePlanFields };
