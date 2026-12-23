<?php

namespace App\Domains\Planner;

use RuntimeException;

/**
 * A drawing was saved on an older revision of the plan than the stored one (Melding: TAK-0384).
 */
final class PlanChangedException extends RuntimeException {}
