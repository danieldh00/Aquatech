<?php

namespace App\Support\Pdf;

use RuntimeException;

/** A PDF that PdfReader cannot read (broken, hostile or beyond its bounds). */
final class PdfUnreadable extends RuntimeException {}
