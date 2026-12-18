<?php

namespace App\Domains\Stock;

use RuntimeException;

/**
 * The purchase price of a layer came with a receipt and is fixed: only an unknown price or the opening stock can be
 * filled in by hand.
 */
final class LayerPriceFixed extends RuntimeException {}
