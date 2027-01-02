<?php

namespace App\Domains\StartData;

use RuntimeException;

/** Ends the transaction of a trial, so everything it did is taken back. */
final class TrialEnded extends RuntimeException {}
