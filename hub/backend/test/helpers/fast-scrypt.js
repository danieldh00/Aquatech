// Wordt vóór elke testrun geladen (`node --import`, zie package.json): zet goedkope scrypt-kosten voor testaccounts (zie scryptParams in store.js).
process.env.AQUATECH_TEST_SCRYPT_N = process.env.AQUATECH_TEST_SCRYPT_N || '1024';
// Tweestapsverificatie verplicht voor beheerders staat in de tests uit; test/admin-totp-required.test.js zet hem expres aan.
process.env.ADMIN_TOTP_REQUIRED = process.env.ADMIN_TOTP_REQUIRED || '0';
// E-mailbevestiging van webshopaccounts staat in de tests uit; test/shop-email-verification.test.js zet hem expres aan.
process.env.SHOP_EMAIL_VERIFICATION = process.env.SHOP_EMAIL_VERIFICATION || '0';
// Een categorie bij een artikel verplicht staat in de tests uit; test/item-category-required.test.js zet hem expres aan.
process.env.ITEM_CATEGORY_REQUIRED = process.env.ITEM_CATEGORY_REQUIRED || '0';
