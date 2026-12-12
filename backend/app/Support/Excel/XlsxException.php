<?php

namespace App\Support\Excel;

use RuntimeException;

/**
 * A spreadsheet that cannot be read. The message is in Dutch and meant for the user.
 */
final class XlsxException extends RuntimeException {}
