// @ts-check
// Leveranciersbestellingen bij een klantorder (TAK-0022): een artikel met "Laten leveren door leverancier" wordt niet uit ons magazijn gehaald maar
// bij de (voorkeurs)leverancier besteld. Dit maakt per klantorder en leverancier één concept-inkooporder met het afleveradres van de klant (of, bij
// ophalen, ons magazijn). Er wordt niets verstuurd: dat gebeurt pas na goedkeuring in het scherm (purchase-order-mail.js).
const { warehouseDelivery } = require('./delivery-address');

/**
 * Het afleveradres van de klantorder: het adres van de klant, of ons magazijn als de klant de bestelling ophaalt.
 * @param {object} order De klantorder (webOrders.get).
 * @param {object} profile Het bedrijfsprofiel (quoteProfile).
 * @returns {{ kind: string, name: string, street: string, postcode: string, city: string, country: string }} Het adres.
 */
function deliveryOfOrder(order, profile) {
  if (order.shipping && order.shipping.method === 'ophalen') return warehouseDelivery(profile);
  const address = order.address || {};
  const customer = order.customer || {};
  return { kind: 'klant', name: customer.company || customer.name || '', street: address.street || '', postcode: address.postcode || '', city: address.city || '', country: address.country || 'NL' };
}

/**
 * Maakt de functies die van een klantorder leveranciersbestellingen klaarzetten.
 * @param {{ stock: object, suppliers: object, purchaseOrders: object, profileOf: Function }} deps De voorraad (supplierDeliversAmong), de leveranciers (preferredByItem), de inkooporders (createForCustomerOrder) en het bedrijfsprofiel per omgeving.
 * @returns {{ generate: Function }} De functies.
 */
function createSupplierFulfilment({ stock, suppliers, purchaseOrders, profileOf }) {
  /**
   * Zet voor de regels van de klantorder met de markering een concept per leverancier klaar. Bestaat er al een bestelling voor die leverancier, dan blijft die staan.
   * @param {string} tenantId Id van de omgeving.
   * @param {object} order De klantorder (met regels, adres en klant).
   * @param {object|null} user Wie het doet (leeg bij automatisch).
   * @returns {{ created: object[], existing: object[], skipped: { code: string, name: string, reason: string }[], error?: string }} De nieuwe en de al bestaande bestellingen, en de regels die geen leverancier hadden.
   */
  function generate(tenantId, order, user = null) {
    const flagged = stock.supplierDeliversAmong(tenantId, order.lines.map((line) => line.itemId));
    const result = { created: [], existing: [], skipped: [] };
    if (!flagged.size) return result;
    const preferred = suppliers.preferredByItem(tenantId);
    const bySupplier = new Map();
    for (const line of order.lines) {
      if (!flagged.has(line.itemId)) continue;
      // Wat al is geleverd, hoeft niet meer besteld; hoeveelheden gaan in de basiseenheid van het artikel (een pallet telt als zijn aantal stuks).
      const open = (Number(line.qty) || 0) - (Number(line.shippedQty) || 0);
      if (open <= 0) continue;
      const supplier = preferred.get(line.itemId);
      if (!supplier) { result.skipped.push({ code: line.code, name: line.name, reason: 'Geen leverancier bij dit artikel.' }); continue; }
      if (!bySupplier.has(supplier.supplierId)) bySupplier.set(supplier.supplierId, []);
      bySupplier.get(supplier.supplierId).push({ itemId: line.itemId, qty: Math.round(open * (Number(line.stockPer) || 1) * 1000) / 1000, unitCost: supplier.costPrice, supplierSku: supplier.supplierSku || '' });
    }
    const delivery = deliveryOfOrder(order, profileOf(tenantId) || {});
    for (const [supplierId, lines] of bySupplier) {
      const out = purchaseOrders.createForCustomerOrder(tenantId, user, { webOrderId: order.id, supplierId, delivery, notes: '', lines });
      if (out.error) { result.skipped.push(...lines.map((line) => ({ code: '', name: '', reason: out.error }))); continue; }
      (out.existing ? result.existing : result.created).push(out.order);
    }
    return result;
  }

  return { generate };
}

module.exports = { createSupplierFulfilment, deliveryOfOrder };
