<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A school or its term dates could not be looked up. The message is for the
 * admin page.
 */
class LookupFailed extends RuntimeException {}
