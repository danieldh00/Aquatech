<?php

/*
 * The version log of the page Nieuws: resources/releases/releases.js, written by the release workflow
 * (scripts/release/release-notes.js) from the files in changes/. `nieuws:versies-bijwerken` reads it with Node.
 */
return [
    'releases_file' => env('NEWS_RELEASES_FILE', resource_path('releases/releases.js')),
    'timeout' => (int) env('NEWS_RELEASES_TIMEOUT', 20),
];
