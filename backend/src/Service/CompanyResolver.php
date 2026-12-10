<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Company;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\CompanyRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Resolves or creates the Company linked to a person or job.
 *
 * New companies are persisted but not flushed; the caller owns the
 * transaction boundary.
 */
class CompanyResolver
{
    public function __construct(
        private CompanyRepository $companyRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws DomainValidationException
     */
    public function resolve(array $data, User $user): ?Company
    {
        if (array_key_exists('companyId', $data) && null !== $data['companyId'] && '' !== $data['companyId']) {
            $company = $this->companyRepository->findOneForUser((int) $user->getId(), (int) $data['companyId']);
            if (null === $company) {
                throw new DomainValidationException('Company not found.');
            }

            return $company;
        }

        if (array_key_exists('companyName', $data) && null !== $data['companyName'] && '' !== trim((string) $data['companyName'])) {
            return $this->findOrCreate($user, trim((string) $data['companyName']));
        }

        return null;
    }

    public function findOrCreate(User $user, string $name): Company
    {
        $company = $this->companyRepository->findByNameForUser($name, (int) $user->getId());
        if (null === $company) {
            $company = new Company();
            $company->setUser($user);
            $company->setName($name);
            $this->entityManager->persist($company);
        }

        return $company;
    }
}
