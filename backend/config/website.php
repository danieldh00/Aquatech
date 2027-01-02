<?php

return [
    // The addresses on which this Hub shows aquatechservice.nl (ADR 0196), with a space in between (nginx reads the same value). Empty: it does not.
    'hosts' => preg_split('/[\s,]+/', strtolower((string) env('WEBSITE_HOSTS', '')), flags: PREG_SPLIT_NO_EMPTY),

    // The addresses of the real site: only those are for search engines and measure visitors.
    'real_hosts' => ['aquatechservice.nl', 'www.aquatechservice.nl'],
];
