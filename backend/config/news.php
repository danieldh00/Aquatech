<?php

/*
 * The version log of the page Nieuws. The old app writes it (hub/frontend/nieuws/releases.js, filled by its release
 * workflow); the image carries a copy in resources/releases (ops/docker/app/Dockerfile) and `nieuws:versies-bijwerken`
 * reads it with Node. In a checkout the old file is read straight from hub/.
 */
return [
    'releases_file' => env('NEWS_RELEASES_FILE', is_file(resource_path('releases/releases.js')) ? resource_path('releases/releases.js') : base_path('../hub/frontend/nieuws/releases.js')),
    'timeout' => (int) env('NEWS_RELEASES_TIMEOUT', 20),
];
