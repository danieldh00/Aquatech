# 0143 Module switches enforced on the server from one list

Status: accepted (2026-12-13)

## Context
Beheer > Modules had switches without effect in the new stack: only some routes carried `module:<key>`. The old app
kept the addresses per module in `configuration.routes` (write only) and `configuration.blocked` (also reading) in
`dashboard/modules.js`.

## Decision
- One list `App\Domains\Settings\ModuleRoutes` (module, scope `write`|`all`, path patterns, exceptions), applied by the
  API middleware `EnforceModuleRoutes` (after auth, 2FA and the right check, before route model binding). 409
  `module_off`, same as `module:<key>`.
- A module with data of its own blocks writing only; a part that only does work (AI reading, a public link, a public
  form) blocks reading too. Same as the old app.
- The existing `module:<key>` on routes stays; the list covers the domains without it, so domain route files need no
  change.
- Background rounds ask `Modules::isOn` (stock alerts, automatic purchase proposals, automatic deposit invoice).
- The webshop and its parts are off by default; the shop API refuses writing while `webshop` is off. The Mollie webhook
  and the shop insight counters stay open.
- Frontend: sidebar items carry `module`; the route guard sends a screen of a module that is off home
  (`moduleOfRoute`).
- `RouteRightsTest`: every signed-in route has `right:<key>` or a reason on its allow-list.

## Not done
Switches still without effect: `gerelateerde-artikelen` (feature not built), `webshop-planner`, `webshop-analytics`,
`webshop-clarity` (read by the shop front end, not proven), `plannen` (screen hidden only).
