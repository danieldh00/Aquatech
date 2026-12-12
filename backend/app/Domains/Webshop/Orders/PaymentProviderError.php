<?php

namespace App\Domains\Webshop\Orders;

use RuntimeException;

/**
 * The payment provider could not be reached or refused the request. The message is for the log only.
 */
final class PaymentProviderError extends RuntimeException {}
