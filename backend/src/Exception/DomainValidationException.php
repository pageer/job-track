<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Raised when user-supplied data fails a domain rule.
 *
 * Controllers translate this to a 422 response; AI tools translate it to a
 * tool-result error. The message is safe to show to the end user.
 */
final class DomainValidationException extends \RuntimeException
{
}
