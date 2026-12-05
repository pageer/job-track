<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Job;
use App\Entity\User;
use App\Enum\JobStatus;
use App\Exception\DomainValidationException;
use App\Service\WebUrl;

/**
 * Updates jobs, sharing the validation used by the HTTP API and the AI/MCP
 * tools. Create stays in JobController until something else needs it.
 */
class JobService
{
    public function __construct(
        private CompanyResolver $companyResolver,
    ) {
    }

    /**
     * Only supplied fields change. Empty-string company changes are rejected,
     * matching the HTTP API.
     *
     * @param array<string, mixed> $data
     *
     * @throws DomainValidationException
     */
    public function update(Job $job, User $user, array $data): Job
    {
        if (array_key_exists('title', $data)) {
            $title = trim((string) $data['title']);
            if ('' === $title) {
                throw new DomainValidationException('A title is required.');
            }
            $job->setTitle($title);
        }

        if (array_key_exists('company', $data)) {
            $company = trim((string) $data['company']);
            if ('' === $company) {
                throw new DomainValidationException('A company is required.');
            }
            $job->setCompany($company);
            $job->setCompanyRef($this->companyResolver->findOrCreate($user, $company));
        }

        if (array_key_exists('status', $data) && null !== $data['status']) {
            $status = is_string($data['status']) ? JobStatus::tryFrom($data['status']) : null;
            if (null === $status) {
                throw new DomainValidationException(
                    \sprintf('Invalid status. Allowed values: %s.', implode(', ', JobStatus::values())),
                );
            }
            $job->setStatus($status);
        }

        if (array_key_exists('descriptionHtml', $data)) {
            $job->setDescriptionHtml(self::nullableString($data['descriptionHtml']));
        }

        if (array_key_exists('descriptionUrl', $data)) {
            $job->setDescriptionUrl(WebUrl::requireValid($data['descriptionUrl']));
        }

        return $job;
    }

    private static function nullableString(mixed $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return (string) $value;
    }
}
