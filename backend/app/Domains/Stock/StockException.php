<?php

namespace App\Domains\Stock;

use RuntimeException;

/**
 * A booking that is refused (article archived, article group, unknown article). The message is readable Dutch text;
 * the caller's transaction rolls back, so nothing is half written.
 */
final class StockException extends RuntimeException {}
