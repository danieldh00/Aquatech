<?php

/* Logboek (ADR 0132): from how many milliseconds a request counts as slow. */
return [
    'slow_request_ms' => (int) env('LOG_SLOW_REQUEST_MS', 1000),
];
