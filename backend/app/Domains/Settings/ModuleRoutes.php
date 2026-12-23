<?php

namespace App\Domains\Settings;

/**
 * Which API addresses belong to which module (Beheer > Modules), for the addresses that have no `module:<key>` on their
 * own route. Taken over from the old app (`configuration.routes` and `configuration.blocked` in
 * hub/frontend/dashboard/modules.js):
 * - `write`: while the module is off, writing requests get 409 `module_off`; reading keeps working, so stored data
 *   stays visible (a module with data of its own);
 * - `all`: while the part is off, reading is refused too (a part that only does work, such as AI reading or a public
 *   form).
 * Patterns are request paths as Laravel's `Request::is` reads them (`*` matches any rest). `except` wins over `paths`.
 * The middleware EnforceModuleRoutes applies this list to every API request.
 */
final class ModuleRoutes
{
    /**
     * @var list<array{module: string, scope: 'write'|'all', paths: list<string>, except?: list<string>}>
     */
    public const array RULES = [
        // Magazijn en inkoop: articles, stock, suppliers and purchasing are the module Artikelen en voorraad.
        ['module' => 'voorraad', 'scope' => 'write', 'paths' => ['api/articles', 'api/articles/*', 'api/stock', 'api/stock/*', 'api/suppliers', 'api/suppliers/*', 'api/purchasing/*']],
        ['module' => 'voorraadtelling', 'scope' => 'all', 'paths' => ['api/stock-counts', 'api/stock-counts/*', 'api/stock/count-import', 'api/stock/count-sheet']],
        ['module' => 'inkoop-inlezen', 'scope' => 'all', 'paths' => ['api/purchasing/documents/read', 'api/purchasing/orders/*/invoice/read', 'api/purchasing/orders/*/freight-invoice/read']],
        // Installatie.
        ['module' => 'plan-herkennen-ai', 'scope' => 'all', 'paths' => ['api/plan/analyze']],
        ['module' => 'planning', 'scope' => 'write', 'paths' => ['api/workorders/*/schedule']],
        ['module' => 'afspraaklink', 'scope' => 'all', 'paths' => ['api/public/appointment', 'api/public/appointment/*', 'api/workorders/*/share', 'api/workorders/*/appointment-mail']],
        // Webshop: the management screens and the shop API. The Mollie webhook (api/public/webshop/*) always stays open,
        // so a payment on an existing order is still recorded; the bank payment of an order from a quote too.
        ['module' => 'webshop', 'scope' => 'write', 'paths' => ['api/webshop/*', 'api/shop/*', 'api/articles/*/shipping-class'], 'except' => ['api/shop/events', 'api/shop/search-misses', 'api/webshop/orders/*/payment-received']],
        ['module' => 'webshop-bestellen', 'scope' => 'all', 'paths' => ['api/shop/orders']],
        ['module' => 'webshop-voorraadmelding', 'scope' => 'all', 'paths' => ['api/shop/stock-alerts']],
        // Klantcontact and the dashboard.
        ['module' => 'nieuws', 'scope' => 'write', 'paths' => ['api/news', 'api/news/*'], 'except' => ['api/news/seen']],
        ['module' => 'dashboard-cijfers', 'scope' => 'write', 'paths' => ['api/admin/dashboard-kpis']],
    ];
}
