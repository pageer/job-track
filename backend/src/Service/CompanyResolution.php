<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Company;

/**
 * Result of resolving a company from request/tool input.
 *
 * `company` may be null when no company was supplied (or the caller asked to
 * clear it); `error` is set when the supplied company is invalid.
 */
final readonly class CompanyResolution
{
    public function __construct(
        public ?Company $company,
        public ?string $error = null,
    ) {
    }
}
