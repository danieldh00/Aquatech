<?php

namespace App\Domains\Adres;

use RuntimeException;

/**
 * PDOK did not answer in time or gave an error. Callers decide: the lookup screen says "try later", saving a
 * customer refuses a changed address (it cannot be checked), a file import reports the row.
 */
final class AddressUnavailable extends RuntimeException {}
