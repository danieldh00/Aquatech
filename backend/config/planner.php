<?php

/*
 * The planner core (ADR 0075): the same JavaScript the planner screen runs, executed by Node for the AI-koppeling.
 * In the image the core is copied to resources/planner/kern; in a checkout it lives in frontend/src/planner/kern.
 */
return [
    'node' => env('PLANNER_NODE', 'node'),
    'kern' => env('PLANNER_KERN_DIR', is_dir(resource_path('planner/kern')) ? resource_path('planner/kern') : base_path('../frontend/src/planner/kern')),
    'cli' => resource_path('planner/plan-cli.mjs'),
    // How long one calculation may take, and how many run at the same time (each is a Node process of up to 256 MB).
    // Placing the heads of a lawn of 2500 m2 takes up to about 10 seconds; nginx cuts the request off at 60.
    'timeout' => (int) env('PLANNER_TIMEOUT', 50),
    'concurrent' => (int) env('PLANNER_CONCURRENT', 2),
];
