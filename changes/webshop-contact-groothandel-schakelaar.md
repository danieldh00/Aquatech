---
titel: Contact en groothandel van de webshop via de nieuwe techniek (schakelaars)
---

## Nieuws
- [beheer] Webshop: in Beheer > Instellingen > Webshop: nieuwe techniek kun je de contactpagina en het groothandelsvenster apart aanzetten via de nieuwe app. Ze zien er precies hetzelfde uit en werken hetzelfde. Uit (standaard) is het de oude pagina. Proberen kan op /test/contact/ en /test/groothandel/.

## Changelog
- Contact and wholesale pages behind settings `shopVueContact` and `shopVueWholesale` (default off, ADR 0154 addendum, Melding: TAK-0171): nginx exact locations to Laravel, `Live*PageController` draws `Shop/ContactPage`/`Shop/WholesalePage` with SSR when on, otherwise (and on failure, POST, other paths) `X-Accel-Redirect: @old_shop`. View models on `/__shop-vm/contact/` and `/__shop-vm/groothandel/`; the old GET routes became `contactHandler`/`wholesaleHandler`.
- Rights in the new shop (Melding: TAK-0171): the view model layout carries a server-computed `can` map (`beheer`, `stock`, `businessPrices`, `wholesale`); Vue pages hide by it (Beheer button, article edit link, wholesale menu item). Business price fields (`priceBusiness`, `priceBusinessIncl`) are left out of every item for visitors who are not business customers. Test `shop-vm-rechten.test.js` proves per role (visitor, private, business, staff) the model content and that personal answers are `private, no-store`.
