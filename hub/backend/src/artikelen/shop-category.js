// @ts-check
// Webshopcategorie van een artikel: de keuzelijst uit het menu van de webshop, de controle op een gekozen naam en een voorstel op basis
// van de omschrijving. Zuivere functies zonder database, zodat ze los te testen zijn.

/**
 * Splitst een tekst in zoekwoorden: kleine letters zonder accenten, minstens 4 tekens en geen getallen.
 * @param {string} text De tekst (omschrijving of categorienaam).
 * @returns {string[]} De woorden.
 */
function wordsOf(text) {
  return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().split(/[^a-z0-9]+/).filter((word) => word.length >= 4 && !/^\d+$/.test(word));
}

/**
 * Past een woord uit de omschrijving bij een woord uit een categorienaam (ook enkelvoud tegen meervoud: sproeier en sproeiers).
 * @param {string} word Woord uit de omschrijving.
 * @param {string} categoryWord Woord uit de categorienaam.
 * @returns {boolean} true bij een match.
 */
function wordsMatch(word, categoryWord) {
  // Ook samenstellingen (tuinpomp tegen pompen): het ene woord bevat de stam van het andere.
  /**
   * De stam van een woord: het woord zonder de laatste twee letters (minstens vier tekens).
   * @param {string} text Het woord.
   * @returns {string} De stam.
   */
  const stemOf = (text) => text.slice(0, Math.max(4, text.length - 2));
  return word === categoryWord || word.includes(stemOf(categoryWord)) || categoryWord.includes(stemOf(word));
}

/**
 * Stelt een categorie voor bij een omschrijving: de categorie waarvan de meeste woorden in de omschrijving voorkomen (ten minste de helft
 * van haar woorden), bij gelijke stand de diepste. Zonder overeenkomst komt er geen voorstel.
 * @param {string} name De omschrijving van het artikel.
 * @param {{ slug: string, name: string, depth: number }[]} categories De categorieën van het menu (zie flatten in category-discounts.js).
 * @returns {string} De naam van de voorgestelde categorie, of leeg.
 */
function suggestCategory(name, categories) {
  const words = wordsOf(name);
  if (!words.length) return '';
  let best = null;
  for (const category of categories) {
    const categoryWords = wordsOf(category.name);
    if (!categoryWords.length) continue;
    const matched = categoryWords.filter((categoryWord) => words.some((word) => wordsMatch(word, categoryWord))).length;
    if (matched * 2 < categoryWords.length || !matched) continue;
    if (!best || matched > best.matched || (matched === best.matched && category.depth > best.depth)) best = { matched, depth: category.depth, name: category.name };
  }
  return best ? best.name : '';
}

/**
 * Controleert of een gekozen categorie in het menu van de webshop staat.
 * @param {string} categoryName De gekozen categorienaam (leeg = geen categorie, dat mag).
 * @param {{ name: string }[]} categories De categorieën van het menu.
 * @returns {string} Een foutmelding, of leeg als het goed is.
 */
function categoryProblem(categoryName, categories) {
  if (!categoryName || !categories.length) return '';
  return categories.some((category) => category.name === categoryName) ? '' : 'Deze categorie staat niet (meer) in het menu van de webshop.';
}

module.exports = { suggestCategory, categoryProblem };
