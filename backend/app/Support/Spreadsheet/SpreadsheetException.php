<?php

namespace App\Support\Spreadsheet;

use RuntimeException;

/**
 * A spreadsheet that cannot be read (not an .xlsx file, damaged, or too big). The message is Dutch and meant for the
 * person who uploaded the file.
 */
final class SpreadsheetException extends RuntimeException {}
