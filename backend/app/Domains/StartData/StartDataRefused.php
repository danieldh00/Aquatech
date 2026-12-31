<?php

namespace App\Domains\StartData;

use RuntimeException;

/** The start data cannot be read in; the message says why, in Dutch, for the person at the server. Nothing was changed. */
final class StartDataRefused extends RuntimeException {}
