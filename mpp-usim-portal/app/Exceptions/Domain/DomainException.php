<?php

namespace App\Exceptions\Domain;

use RuntimeException;

/**
 * Base class for expected business-rule outcomes (not bugs). Controllers turn
 * these into clear user messages; the message is safe to show.
 */
abstract class DomainException extends RuntimeException
{
}
