<?php

namespace App\Domains\Adres\Route;

use RuntimeException;

/** No distance or time could be looked up; the message is Dutch and meant for the screen, which then offers typing. */
final class RouteUnavailable extends RuntimeException {}
