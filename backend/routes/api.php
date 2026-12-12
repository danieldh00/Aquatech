<?php

/*
 * API route registry. Every domain keeps its own routes in app/Domains/<Onderwerp>/<onderwerp>-routes.php
 * (docs/ARCHITECTUUR-NIEUW.md). This file only loads them, so it never grows with new features.
 * Laravel prefixes everything here with /api.
 */

$routeFiles = glob(app_path('Domains/*/*-routes.php')) ?: [];
sort($routeFiles);

foreach ($routeFiles as $routeFile) {
    require $routeFile;
}
