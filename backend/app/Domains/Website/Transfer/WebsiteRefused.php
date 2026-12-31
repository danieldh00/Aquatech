<?php

namespace App\Domains\Website\Transfer;

use RuntimeException;

/** The website could not be taken over; the message is Dutch, for whoever runs the command. Nothing changed. */
final class WebsiteRefused extends RuntimeException {}
