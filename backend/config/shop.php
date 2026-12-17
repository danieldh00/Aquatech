<?php

return [
    // How long (seconds) the on/off answer of a shop page switch is kept in the file cache (ShopSwitch); 0 = always read the database.
    'switch_cache_seconds' => (int) env('SHOP_SWITCH_CACHE_SECONDS', 5),
];
