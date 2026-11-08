<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Company;
use App\Entity\User;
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
     */
    public function resolve(array $data, User $user): CompanyResolution
    {
        if (array_key_exists('companyId', $data) && null !== $data['companyId'] && '' !== $data['companyId']) {
            $company = $this->companyRepository->find((int) $data['companyId']);
            if (null === $company || $company->getUser()?->getId() !== $user->getId()) {
                return new CompanyResolution(null, 'Company not found.');
            }

            return new CompanyResolution($company);
        }

        if (array_key_exists('companyName', $data) && null !== $data['companyName'] && '' !== trim((string) $data['companyName'])) {
            return new CompanyResolution($this->findOrCreate($user, trim((string) $data['companyName'])));
        }

        return new CompanyResolution(null);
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
